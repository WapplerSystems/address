<?php
declare(strict_types=1);

namespace WapplerSystems\Address\Service;

/**
 * This file is part of the "address" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\TimeTracker\TimeTracker;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Service for sys_category tree resolution + small helpers (QueryBuilder; backport of the v14 service).
 *
 *  - getChildren()     – recursively collect descendant category ids
 *  - getParents()      – walk the parent chain up to the root
 *  - removeFromList()  – comma-list set-difference
 *  - translateRecord() – BE-only localised label lookup
 *
 * The static methods (getChildrenCategories, getRootline, getRootlineRecursive, removeValuesFromString,
 * translateCategoryRecord) keep their old signatures and delegate to these; $additionalWhere is ignored.
 */
class CategoryService
{
    private const TABLE = 'sys_category';
    private const RECURSION_LIMIT = 10000;
    private const CACHE_NAME = 'address_category';

    private readonly ConnectionPool $connectionPool;
    private readonly CacheManager $cacheManager;

    // optional: the legacy static methods create the service with makeInstance(), also where it is no public service
    public function __construct(?ConnectionPool $connectionPool = null, ?CacheManager $cacheManager = null)
    {
        $this->connectionPool = $connectionPool ?? GeneralUtility::makeInstance(ConnectionPool::class);
        $this->cacheManager = $cacheManager ?? GeneralUtility::makeInstance(CacheManager::class);
    }

    /**
     * Collect the comma-separated descendant ids for a list of starting
     * category uids. Cached by input id list, walked depth-first.
     *
     * @param string $idList comma-separated list of starting uids
     * @param bool $removeStartingIds when true, the input ids are removed
     *        from the result — useful for callers that want strict descendants
     */
    public function getChildren(string $idList, bool $removeStartingIds = false): string
    {
        $cache = $this->getCache();
        $cacheIdentifier = sha1('children-' . $idList);

        $entry = $cache->get($cacheIdentifier);
        if (!is_string($entry)) {
            $entry = $this->getChildrenRecursive($idList, 0);
            $cache->set($cacheIdentifier, $entry);
        }

        return $removeStartingIds ? $this->removeFromList($entry, $idList) : $entry;
    }

    /**
     * Walk the parent chain of $id and return a comma-separated list of all
     * ancestor uids, parent-first, then the parent's parent and so on.
     */
    public function getParents(int $id): string
    {
        $cache = $this->getCache();
        $cacheIdentifier = sha1('rootline-' . $id);

        $entry = $cache->get($cacheIdentifier);
        if (!is_string($entry)) {
            $entry = $this->getRootlineRecursiveInternal($id, 0);
            $cache->set($cacheIdentifier, $entry);
        }
        return $entry;
    }

    /**
     * Comma-list set difference. Returns the elements of $list that are not
     * present in $remove.
     */
    public function removeFromList(string $list, string $remove): string
    {
        $listArr = GeneralUtility::trimExplode(',', $list, true);
        $removeArr = GeneralUtility::trimExplode(',', $remove, true);
        return implode(',', array_diff($listArr, $removeArr));
    }

    /**
     * Translate a category row to the BE user's overlay language. When no
     * overlay exists or we're not in a BE context, returns $default.
     *
     * @param array<string,mixed> $row sys_category row
     */
    public function translateRecord(string $default, array $row = []): string
    {
        $beUser = $GLOBALS['BE_USER'] ?? null;
        if (!is_object($beUser) || !isset($beUser->uc['addressoverlay'])) {
            return $default;
        }
        $overlayLanguage = (int)$beUser->uc['addressoverlay'];
        $uid = (int)($row['uid'] ?? 0);
        $sysLanguageUid = (int)($row['sys_language_uid'] ?? 0);
        if ($uid === 0 || $overlayLanguage === 0 || $sysLanguageUid !== 0) {
            return $default;
        }

        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $qb->getRestrictions()->removeAll();
        $overlay = $qb
            ->select('title')
            ->from(self::TABLE)
            ->where(
                $qb->expr()->eq('deleted', $qb->createNamedParameter(0, Connection::PARAM_INT)),
                $qb->expr()->eq('sys_language_uid', $qb->createNamedParameter($overlayLanguage, Connection::PARAM_INT)),
                $qb->expr()->eq('l10n_parent', $qb->createNamedParameter($uid, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        if (is_array($overlay) && isset($overlay['title']) && $overlay['title'] !== '') {
            return $overlay['title'] . ' (' . ($row['title'] ?? '') . ')';
        }
        return $default;
    }

    private function getChildrenRecursive(string $idList, int $counter): string
    {
        $startingIds = array_filter(array_map('intval', GeneralUtility::trimExplode(',', $idList, true)));
        if ($startingIds === []) {
            return '';
        }

        $result = [];
        if ($counter === 0) {
            $result[] = implode(',', $startingIds);
        }

        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $qb->getRestrictions()->removeAll();
        $rows = $qb
            ->select('uid')
            ->from(self::TABLE)
            ->where(
                $qb->expr()->eq('deleted', $qb->createNamedParameter(0, Connection::PARAM_INT)),
                $qb->expr()->in('parent', $qb->createNamedParameter($startingIds, Connection::PARAM_INT_ARRAY)),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($rows as $row) {
            $counter++;
            if ($counter > self::RECURSION_LIMIT) {
                $this->logRecursionWarning();
                return implode(',', array_filter($result));
            }
            $childUid = (int)$row['uid'];
            $sub = $this->getChildrenRecursive((string)$childUid, $counter);
            $result[] = $childUid . ($sub !== '' ? ',' . $sub : '');
        }

        return implode(',', array_filter($result));
    }

    private function getRootlineRecursiveInternal(int $id, int $counter): string
    {
        if ($id === 0 || $counter > self::RECURSION_LIMIT) {
            if ($counter > self::RECURSION_LIMIT) {
                $this->logRecursionWarning();
            }
            return '';
        }

        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $qb->getRestrictions()->removeAll();
        $row = $qb
            ->select('uid', 'parent')
            ->from(self::TABLE)
            ->where(
                $qb->expr()->eq('uid', $qb->createNamedParameter($id, Connection::PARAM_INT)),
                $qb->expr()->eq('deleted', $qb->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        if (!is_array($row)) {
            return '';
        }
        $parent = (int)$row['parent'];
        if ($parent === 0) {
            return '';
        }
        $up = $this->getRootlineRecursiveInternal($parent, $counter + 1);
        return $up === '' ? (string)$parent : $parent . ',' . $up;
    }

    private function getCache(): FrontendInterface
    {
        return $this->cacheManager->getCache(self::CACHE_NAME);
    }

    private function logRecursionWarning(): void
    {
        $tt = $GLOBALS['TT'] ?? null;
        if ($tt instanceof TimeTracker) {
            $tt->setTSlogMessage('EXT:address: one or more recursive categories were found');
        }
    }

    // ----------------------------------------------------------------------
    // Legacy static facade — kept for BC, delegates to instance methods.
    // ----------------------------------------------------------------------

    /**
     * @param string|int $idList comma separated list of category ids to start
     * @param int $counter ignored (kept for the old signature)
     * @param string $additionalWhere ignored – raw SQL is no longer accepted
     * @param bool $removeGivenIdListFromResult remove the given id list from result
     * @return string comma separated list of category ids
     */
    public static function getChildrenCategories($idList, $counter = 0, $additionalWhere = '', $removeGivenIdListFromResult = false): string
    {
        return GeneralUtility::makeInstance(self::class)->getChildren((string)$idList, (bool)$removeGivenIdListFromResult);
    }

    public static function removeValuesFromString($result, $toBeRemoved): string
    {
        return GeneralUtility::makeInstance(self::class)->removeFromList((string)$result, (string)$toBeRemoved);
    }

    /** @return string comma separated list of the parent categories */
    public static function getRootline($id, $additionalWhere = ''): string
    {
        return GeneralUtility::makeInstance(self::class)->getParents((int)$id);
    }

    /** @return string comma separated list of the parent categories */
    public static function getRootlineRecursive($id, $counter = 0, $additionalWhere = ''): string
    {
        return GeneralUtility::makeInstance(self::class)->getParents((int)$id);
    }

    public static function translateCategoryRecord($default, array $row = []): string
    {
        return GeneralUtility::makeInstance(self::class)->translateRecord((string)$default, $row);
    }
}
