<?php
declare(strict_types=1);

namespace WapplerSystems\Address\Utility;

/**
 * This file is part of the "address" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;

/**
 * Url Utility class
 *
 */
class Url
{

    /**
     * Prepend current url if url is relative
     *
     * @param string $url given url
     * @param ServerRequestInterface|null $request current request, falls back to $GLOBALS['TYPO3_REQUEST']
     * @return string
     */
    public static function prependDomain($url, ?ServerRequestInterface $request = null)
    {
        $siteUrl = self::getNormalizedParams($request)->getSiteUrl();
        if (!str_starts_with($url, $siteUrl)) {
            $url = $siteUrl . $url;
        }

        return $url;
    }

    /**
     * Replacement for GeneralUtility::getIndpEnv() (deprecated since TYPO3 v14.3):
     * NormalizedParams of the given or current request; outside of a request
     * (CLI) they are built from the server params, like getIndpEnv() did.
     */
    public static function getNormalizedParams(?ServerRequestInterface $request = null): NormalizedParams
    {
        $request ??= $GLOBALS['TYPO3_REQUEST'] ?? null;
        $normalizedParams = $request instanceof ServerRequestInterface ? $request->getAttribute('normalizedParams') : null;
        if ($normalizedParams instanceof NormalizedParams) {
            return $normalizedParams;
        }
        return NormalizedParams::createFromServerParams($_SERVER);
    }
}
