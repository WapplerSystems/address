<?php

declare(strict_types=1);

/*
 * This file is part of the "address" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace WapplerSystems\Address\Extbase\Persistence\Generic\Storage;

use TYPO3\CMS\Extbase\Persistence\Generic\Exception\UnsupportedOrderException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\JoinInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\Selector;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\SelectorInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\SourceInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;

class Typo3DbQueryParserForAddress extends \TYPO3\CMS\Extbase\Persistence\Generic\Storage\Typo3DbQueryParser
{


    protected function parseOrderings(array $orderings, SourceInterface $source): void
    {
        if (!($source instanceof Selector)) {
            parent::parseOrderings($orderings, $source);
            return;
        }
        $className = $source->getNodeTypeName();
        $tableName = $this->dataMapper->convertClassNameToTableName($className);
        if ($tableName !== 'tx_address_domain_model_address') {
            parent::parseOrderings($orderings, $source);
            return;
        }

        foreach ($orderings as $propertyName => $order) {
            if ($order !== QueryInterface::ORDER_ASCENDING && $order !== QueryInterface::ORDER_DESCENDING) {
                throw new UnsupportedOrderException('Unsupported order encountered.', 1242816074);
            }
            $className = null;
            $tableName = '';
            if ($source instanceof SelectorInterface) {
                $className = $source->getNodeTypeName();
                $tableName = $this->dataMapper->convertClassNameToTableName($className);
                $fullPropertyPath = '';
                while (str_contains($propertyName, '.')) {
                    $this->addUnionStatement($className, $tableName, $propertyName, $fullPropertyPath);
                }
            } elseif ($source instanceof JoinInterface) {
                $tableName = $source->getLeft()->getSelectorName();
            }
            if (str_contains($propertyName, 'FIELD')) {
                // Only the selection ordering built by AddressRepository is accepted, never raw SQL
                if (preg_match('/^FIELD\(uid\s*((?:,\s*\d+)+)\)$/', $propertyName, $matches) === 1) {
                    $uids = array_map('intval', GeneralUtility::intExplode(',', ltrim($matches[1], ', '), true));
                    if ($uids !== []) {
                        // FIELD(...) must not be quoted, hence the concrete QueryBuilder (DBAL 4 has no add())
                        $this->queryBuilder->getConcreteQueryBuilder()->addOrderBy('FIELD(uid,' . implode(',', $uids) . ')');
                    }
                }
                continue;
            }
            $columnName = $this->dataMapper->convertPropertyNameToColumnName($propertyName, $className);
            if ($tableName !== '') {
                $this->queryBuilder->addOrderBy($tableName . '.' . $columnName, $order);
            } else {
                $this->queryBuilder->addOrderBy($columnName, $order);
            }
        }
    }

}
