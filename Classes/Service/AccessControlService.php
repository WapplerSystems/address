<?php
declare(strict_types=1);

namespace WapplerSystems\Address\Service;

/**
 * This file is part of the "address" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WapplerSystems\Address\Utility\EmConfiguration;

/**
 * Service for access control related stuff
 *
 */
class AccessControlService
{

    /**
     * Check if a user has access to all categories of a address record
     *
     * @param array $addressRecord
     * @return bool
     */
    public static function userHasCategoryPermissionsForRecord(array $addressRecord): bool
    {
        // If there are any categories with denied access, the user has no permission
        return self::getAccessDeniedCategories($addressRecord) === [];
    }

    /**
     * Get an array with the uid and title of all categories the user doesn't have access to
     * (empty when the category restriction of the extension configuration is off)
     *
     * @param array $addressRecord
     * @return list<array{uid: int, title: string}>
     */
    public static function getAccessDeniedCategories(array $addressRecord): array
    {
        if (!EmConfiguration::getSettings()->getCategoryBeGroupTceFormsRestriction() || self::getBackendUser()->isAdmin()) {
            // restriction off, or an admin: may edit all addresses
            return [];
        }

        // no category mounts set means access to all
        $backendUserCategories = array_map('intval', self::getBackendUser()->getCategoryMountPoints());
        if ($backendUserCategories === []) {
            return [];
        }

        $subCategories = GeneralUtility::makeInstance(CategoryService::class)->getChildren(implode(',', $backendUserCategories));
        if (!empty($subCategories)) {
            $backendUserCategories = GeneralUtility::intExplode(',', $subCategories, true);
        }

        // Keep only the categories the user has no access to
        return array_values(array_filter(
            self::getCategoriesForAddressRecord($addressRecord),
            static fn(array $category): bool => !in_array($category['uid'], $backendUserCategories, true)
        ));
    }

    /**
     * Get all categories for a address record respecting l10n_mode
     *
     * @param array $addressRecord
     * @return list<array{uid: int, title: string}>
     */
    public static function getCategoriesForAddressRecord(array $addressRecord): array
    {
        $addressRecordUid = (int)$addressRecord['uid'];
        // a localized record takes the categories of its parent unless its own are used (l10n_mode not "exclude")
        if ((int)($addressRecord['sys_language_uid'] ?? 0) > 0 && (int)($addressRecord['l10n_parent'] ?? 0) > 0
            && ($GLOBALS['TCA']['tx_address_domain_model_address']['columns']['categories']['l10n_mode'] ?? '') === 'exclude') {
            $addressRecordUid = (int)$addressRecord['l10n_parent'];
        }

        // default restrictions on sys_category: deleted, hidden, start/end time (the relation table has none)
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('sys_category');
        $rows = $queryBuilder
            ->select('category.uid', 'category.title')
            ->from('sys_category', 'category')
            ->join(
                'category',
                'sys_category_record_mm',
                'mm',
                $queryBuilder->expr()->eq('mm.uid_local', $queryBuilder->quoteIdentifier('category.uid'))
            )
            ->where(
                $queryBuilder->expr()->eq('mm.tablenames', $queryBuilder->createNamedParameter('tx_address_domain_model_address')),
                $queryBuilder->expr()->eq('mm.fieldname', $queryBuilder->createNamedParameter('categories')),
                $queryBuilder->expr()->eq('mm.uid_foreign', $queryBuilder->createNamedParameter($addressRecordUid, Connection::PARAM_INT))
            )
            ->orderBy('mm.sorting_foreign')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn(array $row): array => ['uid' => (int)$row['uid'], 'title' => (string)$row['title']], $rows);
    }

    /**
     * Returns the current BE user.
     *
     * @return \TYPO3\CMS\Core\Authentication\BackendUserAuthentication
     */
    protected static function getBackendUser()
    {
        return $GLOBALS['BE_USER'];
    }
}
