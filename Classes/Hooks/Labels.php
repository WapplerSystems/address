<?php

namespace WapplerSystems\Address\Hooks;

/**
 * This file is part of the "address" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */
use WapplerSystems\Address\Service\CategoryService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Userfunc to get alternative label
 *
 */
class Labels
{

    /**
     * Generate additional label for category records
     * including the title of the parent category
     *
     * @param array $params
     */
    public function getUserLabelCategory(array &$params)
    {
        if (!isset($GLOBALS['TYPO3_REQUEST'], $params['row'], $params['row']['title'])) {
            return;
        }

        $showTranslationInformation = false;

        $getVars = $GLOBALS['TYPO3_REQUEST']->getQueryParams();
        if (isset($getVars['route']) && $getVars['route'] === '/record/edit'
            && isset($getVars['edit']) && is_array($getVars['edit'])
            && (isset($getVars['edit']['tt_content']) || isset($getVars['edit']['tx_address_domain_model_address']) || isset($getVars['edit']['sys_category']))
        ) {
            $showTranslationInformation = true;
        }

        if ($showTranslationInformation && is_array($params['row'])) {
            $params['title'] = CategoryService::translateCategoryRecord($params['row']['title'], $params['row']);
        } else {
            $params['title'] = $params['row']['title'];
        }
    }

    /**
     * Get the first filled field of a record
     *
     * @param string $fieldList comma separated list of fields
     * @param array $record record
     * @return string 1st used field
     */
    protected function getTitleFromFields($fieldList, $record = [])
    {
        $title = '';
        $fields = GeneralUtility::trimExplode(',', $fieldList, true);

        if (!is_array($record) || empty($record)) {
            return $title;
        }

        foreach ($fields as $fieldName) {
            if (empty($title) && isset($record[$fieldName]) && !empty($record[$fieldName])) {
                $title = $record[$fieldName];
            }
        }

        $title = $this->splitFileName($title);

        return $title;
    }

    /**
     * Split the filename
     *
     * @param string $title
     * @return string
     */
    protected function splitFileName($title)
    {
        $split = explode('|', $title);
        if (count($split) === 2 && $split[0] === $split[1]) {
            $title = $split[0];
        }

        return $title;
    }
}
