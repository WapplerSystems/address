<?php
declare(strict_types=1);

namespace WapplerSystems\Address\Controller;

/**
 * This file is part of the "address" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use GeorgRinger\NumberedPagination\NumberedPagination;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerAwareInterface;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Pagination\SimplePagination;
use TYPO3\CMS\Core\Pagination\SlidingWindowPagination;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\TypoScript\TypoScriptService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Http\ForwardResponse;
use TYPO3\CMS\Extbase\Property\TypeConverter\PersistentObjectConverter;
use TYPO3\CMS\Extbase\Reflection\ObjectAccess;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use WapplerSystems\Address\Domain\Model\Address;
use WapplerSystems\Address\Domain\Model\Dto\AddressDemand;
use WapplerSystems\Address\Domain\Model\Dto\Search;
use WapplerSystems\Address\Domain\Repository\AddressRepository;
use WapplerSystems\Address\Domain\Repository\CategoryRepository;
use WapplerSystems\Address\Domain\Repository\TagRepository;
use WapplerSystems\Address\Event\AddressCheckPidOfAddressRecordFailedInDetailActionEvent;
use WapplerSystems\Address\Event\AddressDetailActionEvent;
use WapplerSystems\Address\Event\AddressListActionEvent;
use WapplerSystems\Address\Event\AddressSearchFormActionEvent;
use WapplerSystems\Address\Event\AddressSearchResultActionEvent;
use WapplerSystems\Address\Pagination\QueryResultPaginator;
use WapplerSystems\Address\Seo\AddressTitleProvider;
use WapplerSystems\Address\Utility\Cache;
use WapplerSystems\Address\Utility\ClassCacheManager;
use WapplerSystems\Address\Utility\Page;
use WapplerSystems\Address\Utility\TypoScript;

/**
 * Controller of address records
 *
 */
class AddressController extends AddressBaseController
{

    protected array $ignoredSettingsForOverride = ['demandclass', 'orderbyallowed'];

    /**
     * Original settings without any magic done by stdWrap and skipping empty values
     */
    protected array $originalSettings = [];


    public function __construct(readonly AddressRepository  $addressRepository,
                                readonly CategoryRepository $categoryRepository,
                                readonly TagRepository      $tagRepository)
    {
    }


    /**
     * Initializes the current action
     *
     */
    public function initializeAction(): void
    {
        GeneralUtility::makeInstance(ClassCacheManager::class)->reBuildSimple();
        $this->buildSettings();
        if (isset($this->settings['format'])) {
            $this->request = $this->request->withFormat($this->settings['format']);
        }
        // Set cache tag once per request
        static $cacheTagsSet = false;
        if (!$cacheTagsSet) {
            $cacheCollector = $this->request->getAttribute('frontend.cache.collector');
            if ($cacheCollector !== null) {
                $cacheCollector->addCacheTags(new CacheTag('tx_address'));
                $cacheTagsSet = true;
            }
        }
    }

    /**
     * Create the demand object which define which records will get shown
     *
     * @param array $settings
     * @param string $class optional class which must be an instance of \WapplerSystems\Address\Domain\Model\Dto\AddressDemand
     * @return AddressDemand
     * @throws \UnexpectedValueException
     */
    protected function createDemandObjectFromSettings(
        array $settings,
        string $class = AddressDemand::class
    ): AddressDemand
    {
        $class = isset($settings['demandClass']) && !empty($settings['demandClass']) ? $settings['demandClass'] : $class;

        /* @var $demand AddressDemand */
        $demand = GeneralUtility::makeInstance($class, $settings);
        if (!$demand instanceof AddressDemand) {
            throw new \UnexpectedValueException(
                sprintf('The demand object must be an instance of \\WapplerSystems\\Address\\Domain\\Model\\Dto\\AddressDemand, but %s given!',
                    $class),
                1423157953);
        }

        if (($this->settings['selectedAddresses'] ?? '') !== '') {
            $demand->setIds(explode(',', $this->settings['selectedAddresses']));
        }
        $demand->setCategories(GeneralUtility::trimExplode(',', $settings['categories'] ?? '', true));
        $demand->setCategoryConjunction($settings['categoryConjunction'] ?? '');
        $demand->setIncludeSubCategories((bool)($settings['includeSubCategories'] ?? false));
        if (($settings['tags'] ?? '') !== '') {
            $demand->setTags(GeneralUtility::intExplode(',', $settings['tags']));
        }

        $demand->setTopAddressRestriction((int)($settings['topAddressRestriction'] ?? 0));
        $demand->setArchiveRestriction($settings['archiveRestriction'] ?? '');
        $demand->setExcludeAlreadyDisplayedAddress((bool)($settings['excludeAlreadyDisplayedAddress'] ?? false));
        $demand->setHideIdList(GeneralUtility::intExplode(',',$settings['hideIdList'] ?? '', true));

        if (!empty($settings['orderBy'])) {
            $demand->setOrder($settings['orderBy'] . ' ' . ($settings['orderDirection'] ?? ''));
        }
        $demand->setOrderByAllowed($settings['orderByAllowed'] ?? '');

        $demand->setTopAddressFirst((bool)($settings['topAddressFirst'] ?? false));

        $demand->setLimit((int)($settings['limit'] ?? 0));
        $demand->setOffset((int)($settings['offset'] ?? 0));

        $demand->setSearchFields($settings['search']['fields'] ?? '');

        $demand->setStoragePage(GeneralUtility::intExplode(',', Page::extendPidListByChildren(
            $settings['startingpoint'] ?? '',
            (int)($settings['recursive'] ?? 0)
        ), true));
        return $demand;
    }

    /**
     * Overwrites a given demand object by an propertyName =>  $propertyValue array
     *
     * @param AddressDemand $demand
     * @param array $overwriteDemand
     * @return AddressDemand
     * @throws \InvalidArgumentException
     */
    protected function overwriteDemandObject($demand, $overwriteDemand): AddressDemand
    {
        foreach ($this->ignoredSettingsForOverride as $property) {
            unset($overwriteDemand[$property]);
        }

        foreach ($overwriteDemand as $propertyName => $propertyValue) {
            if (\in_array(strtolower($propertyName), $this->ignoredSettingsForOverride, true)) {
                continue;
            }
            if ($propertyValue !== '' || !empty($this->settings['allowEmptyStringsForOverwriteDemand'])) {
                ObjectAccess::setProperty($demand, $propertyName, $propertyValue);
            }
        }
        return $demand;
    }

    /**
     * Output a list view of address
     *
     * @param array|null $overwriteDemand
     */
    public function listAction(?array $overwriteDemand = null): ResponseInterface
    {
        $possibleRedirect = $this->forwardToDetailActionWhenRequested();
        if ($possibleRedirect) {
            return $possibleRedirect;
        }

        $demand = $this->createDemandObjectFromSettings($this->settings);
        $demand->setActionAndClass(__METHOD__, __CLASS__);

        if ($overwriteDemand !== null && (int)($this->settings['disableOverrideDemand'] ?? 0) !== 1) {
            $demand = $this->overwriteDemandObject($demand, $overwriteDemand);
        }

        $addressRecords = $this->addressRepository->findDemanded($demand);

        $assignedValues = [
            'addresses' => $addressRecords,
            'overwriteDemand' => $overwriteDemand,
            'demand' => $demand,
            'categories' => null,
            'tags' => null,
            'settings' => $this->settings,
        ];

        if (count($demand->getCategories()) > 0) {
            $assignedValues['categories'] = $this->categoryRepository->findByIdList($demand->getCategories());
        }

        if (count($demand->getTags()) > 0) {
            $assignedValues['tags'] = $this->tagRepository->findByIdList($demand->getTags());
        }
        $event = $this->eventDispatcher->dispatch(new AddressListActionEvent($this, $assignedValues, $this->request));
        $this->view->assignMultiple($event->getAssignedValues());

        // pagination
        $paginationConfiguration = $this->settings['list']['paginate'] ?? [];
        $itemsPerPage = (int)(($paginationConfiguration['itemsPerPage'] ?? '') ?: 10);
        $maximumNumberOfLinks = (int)($paginationConfiguration['maximumNumberOfLinks'] ?? 0);

        $currentPage = max(1, $this->request->hasArgument('currentPage') ? (int)$this->request->getArgument('currentPage') : 1);
        $paginator = GeneralUtility::makeInstance(QueryResultPaginator::class, $event->getAssignedValues()['addresses'], $currentPage, $itemsPerPage, (int)($this->settings['limit'] ?? 0), (int)($this->settings['offset'] ?? 0));
        $paginationClass = $paginationConfiguration['class'] ?? SimplePagination::class;
        $pagination = $this->getPagination($paginationClass, $maximumNumberOfLinks, $paginator);

        $this->view->assign('pagination', [
            'currentPage' => $currentPage,
            'paginator' => $paginator,
            'pagination' => $pagination,
        ]);

        Cache::addPageCacheTagsByDemandObject($demand);
        return $this->htmlResponse();
    }

    /**
     * Single view of a address record
     *
     * @param Address $address address item
     * @param int $currentPage current page for optional pagination
     * @return void
     * @throws \TYPO3\CMS\Extbase\Mvc\Exception\NoSuchArgumentException
     */
    public function detailAction(?Address $address = null, int $currentPage = 1): ResponseInterface
    {
        if ($address === null) {
            $previewAddressId = (int)($this->settings['singleAddress'] ?? 0);
            if ($this->request->hasArgument('address_preview')) {
                $previewAddressId = (int)$this->request->getArgument('address_preview');
            }

            if ($previewAddressId > 0) {
                if ($this->isPreviewOfHiddenRecordsEnabled()) {
                    // showHiddenRecords removed in v14 — use Context API
                    $context = GeneralUtility::makeInstance(Context::class);
                    $context->setAspect('visibility', new VisibilityAspect(true));
                    $address = $this->addressRepository->findByUid($previewAddressId, false);
                } else {
                    $address = $this->addressRepository->findByUid($previewAddressId);
                }
            }
        }

        if (is_a($address,
                Address::class) && $this->settings['detail']['checkPidOfAddressRecord']
        ) {
            $address = $this->checkPidOfAddressRecord($address);
        }

        if ($address === null && isset($this->settings['detail']['errorHandling'])) {
            $errorContent = $this->handleNoAddressFoundError($this->settings['detail']['errorHandling']);
            if ($errorContent) {
                return $errorContent;
            }
        }

        $demand = $this->createDemandObjectFromSettings($this->settings);
        $demand->setActionAndClass(__METHOD__, __CLASS__);

        $assignedValues = [
            'address' => $address,
            'currentPage' => (int)$currentPage,
            'demand' => $demand,
        ];

        $event = $this->eventDispatcher->dispatch(new AddressDetailActionEvent($this, $assignedValues, $this->request));
        $assignedValues = $event->getAssignedValues();

        $this->view->assignMultiple($assignedValues);

        if ($address !== null) {
            Page::setRegisterProperties($this->settings['detail']['registerProperties'] ?? false, $address, 'address', $this->request);
            Cache::addCacheTagsByAddressRecords([$address]);
            Cache::addCacheTagsByAddressRecords($address->getRelated()->toArray());

            if ($this->settings['detail']['pageTitle']['_typoScriptNodeValue'] ?? false) {
                $providerConfiguration = $this->settings['detail']['pageTitle'] ?? [];
                $providerClass = $providerConfiguration['provider'] ?? AddressTitleProvider::class;

                /** @var AddressTitleProvider $provider */
                $provider = GeneralUtility::makeInstance($providerClass);
                $provider->setTitleByAddress($address, $providerConfiguration);
            }
        } elseif (isset($this->settings['detail']['errorHandling'])) {
            $errorResponse = $this->handleNoAddressFoundError($this->settings['detail']['errorHandling'] ?? '');
            if ($errorResponse) {
                return $errorResponse;
            }
        }
        return $this->htmlResponse();
    }


    /**
     *
     * @param array|null $overwriteDemand
     */
    public function mapAction(?array $overwriteDemand = null): ResponseInterface
    {
        $possibleRedirect = $this->forwardToDetailActionWhenRequested();
        if ($possibleRedirect) {
            return $possibleRedirect;
        }

        $contentObjectData = $this->request->getAttribute('currentContentObject')->data;
        $identifier = 'map' . $contentObjectData['uid'];

        $demand = $this->createDemandObjectFromSettings($this->settings);
        $demand->setActionAndClass(__METHOD__, __CLASS__);

        if ($overwriteDemand !== null && (int)($this->settings['disableOverrideDemand'] ?? 0) !== 1) {
            $demand = $this->overwriteDemandObject($demand, $overwriteDemand);
        }

        $addressRecords = $this->addressRepository->findDemanded($demand);

        $absolutePath = GeneralUtility::getFileAbsFileName('EXT:address/Resources/Public/Images/leaflet/');
        $assetsUrlPrefix = PathUtility::getAbsoluteWebPath($absolutePath);


        $mapRenderer = $this->settings['mapRenderer'] ?? 'GoogleMaps';
        $initZoomlevel = (int)($this->settings['initZoomlevel'] ?? 6);
        $initJavaScript = '';
        $maxZoom = null;
        if (((int)($this->settings['enableMaxZoom'] ?? 0)) === 1) {
            $maxZoom = (int)$this->settings['maxZoom'];
        }
        $minZoom = null;
        if (((int)($this->settings['enableMinZoom'] ?? 0)) === 1) {
            $minZoom = (int)$this->settings['minZoom'];
        }

        if ($mapRenderer === 'OpenStreetMap') {
            $tileserverUrl = $this->settings['leaflet']['tileserverUrl'] ?? 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';

            // Die ODbL verlangt eine Nennung der Mitwirkenden mit Verweis auf
            // die Lizenz; ein blosses "© OpenStreetMap" erfuellt das nicht.
            // Ueber die Konstante austauschbar, weil ein eigener Kachelserver
            // eine zusaetzliche Nennung tragen kann - und weil die Nennung in
            // der Sprache der Website stehen sollte. Leerer Wert faellt auf den
            // Standard zurueck: Eine nicht gesetzte Konstante kommt als leere
            // Zeichenkette an, nicht als null.
            $attribution = ($this->settings['leaflet']['attribution'] ?? '') !== ''
                ? $this->settings['leaflet']['attribution']
                : '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

            $viewJS = <<<JS
{$identifier}.setView([51.1657, 10.4515], {$initZoomlevel});
JS;
            if ($this->settings['centeredAddress'] ?? false) {

                $centeredAddress = $this->addressRepository->findByUid((int)$this->settings['centeredAddress']);
                $latitude = $centeredAddress?->getLatitude() ?? 51.1657;
                $longitude = $centeredAddress?->getLongitude() ?? 10.4515;
                $viewJS = <<<JS
{$identifier}.setView([{$latitude}, {$longitude}], {$initZoomlevel});
JS;
            }

            $markersJS = '';
            /** @var Address $address */
            foreach ($addressRecords as $address) {
                if ($address->getLatitude() !== null && $address->getLongitude() !== null) {
                    // json_encode statt einfacher Anfuehrungszeichen: Ein
                    // Apostroph im Titel - "O'Brien", "Hotel L'Europe" - hat
                    // sonst die gesamte Karte stillgelegt.
                    $popupJS = json_encode($address->getTitle(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $markersJS .= <<<JS
L.marker([{$address->getLatitude()}, {$address->getLongitude()}])
    .addTo({$identifier})
    .bindPopup({$popupJS});
JS;
                }
            }

            $attributionJS = json_encode($attribution, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            // Steht auf der Website <meta name="referrer" content="same-origin">,
            // dann senden die Kachelbilder gar keinen Referer - der Kachelserver
            // sieht eine Anfrage ohne Herkunft. Ein Proxy mit Referer-Freigabe
            // lehnt die ab, und die Karte besteht aus Hinweisbildern, ohne dass
            // irgendwo ein Fehler auftaucht. Leaflet kann den Bildern eine eigene
            // Richtlinie mitgeben: "origin" sendet nur das Schema samt Hostnamen,
            // ohne Pfad. Leer gelassen bleibt alles, wie die Seite es vorgibt.
            $referrerPolicy = (string)($this->settings['leaflet']['referrerPolicy'] ?? '');
            $referrerJS = $referrerPolicy !== ''
                ? 'referrerPolicy: ' . json_encode($referrerPolicy) . ','
                : '';
            $maxZoomJS = $maxZoom !== null ? 'maxZoom: '.$maxZoom.',' : '';
            $minZoomJS = $minZoom !== null ? 'minZoom: '.$minZoom.',' : '';

            $initJavaScript = <<<JS

L.Marker.prototype.options.icon = L.icon({
    iconUrl: '{$assetsUrlPrefix}marker-icon.png',
    shadowUrl: '{$assetsUrlPrefix}marker-shadow.png',
    iconSize: [25, 41],
    iconAnchor: [12, 41]
});

document.addEventListener('DOMContentLoaded', function() {
    var {$identifier} = L.map('{$identifier}');
    {$viewJS}

    L.tileLayer('{$tileserverUrl}', {
        {$maxZoomJS}{$minZoomJS}{$referrerJS}
        attribution: {$attributionJS}
    }).addTo({$identifier});

    {$markersJS}
});
JS;
        }


        $assignedValues = [
            'addresses' => $addressRecords,
            'overwriteDemand' => $overwriteDemand,
            'demand' => $demand,
            'categories' => null,
            'tags' => null,
            'settings' => $this->settings,
            'assetsUrlPrefix' => $assetsUrlPrefix,
            'initJavaScript' => $initJavaScript,
            'identifier' => $identifier,
        ];

        if (count($demand->getCategories()) > 0) {
            $assignedValues['categories'] = $this->categoryRepository->findByIdList($demand->getCategories());
        }

        if (count($demand->getTags()) > 0) {
            $assignedValues['tags'] = $this->tagRepository->findByIdList($demand->getTags());
        }
        $event = $this->eventDispatcher->dispatch(new AddressListActionEvent($this, $assignedValues, $this->request));
        $this->view->assignMultiple($event->getAssignedValues());


        Cache::addPageCacheTagsByDemandObject($demand);
        return $this->htmlResponse();
    }


    /**
     * Checks if the address pid could be found in the startingpoint settings of the detail plugin and
     * if the pid could not be found it return NULL instead of the address object.
     *
     * @param Address $address
     * @return null|Address
     */
    protected function checkPidOfAddressRecord(Address $address)
    {
        $allowedStoragePages = GeneralUtility::trimExplode(
            ',',
            Page::extendPidListByChildren(
                $this->settings['startingpoint'],
                $this->settings['recursive']
            ),
            true
        );
        if (count($allowedStoragePages) > 0 && !in_array($address->getPid(), $allowedStoragePages)) {
            $this->eventDispatcher->dispatch(new AddressCheckPidOfAddressRecordFailedInDetailActionEvent($this, $address, $this->request));
            $address = null;
        }
        return $address;
    }

    /**
     * Checks if preview is enabled either in TS or FlexForm
     *
     * @return bool
     */
    protected function isPreviewOfHiddenRecordsEnabled()
    {
        if (!empty($this->settings['previewHiddenRecords']) && $this->settings['previewHiddenRecords'] == 2) {
            $previewEnabled = !empty($this->settings['enablePreviewOfHiddenRecords']);
        } else {
            $previewEnabled = !empty($this->settings['previewHiddenRecords']);
        }
        return $previewEnabled;
    }


    /**
     * Display the search form
     *
     * @param Search|null $search
     * @param array $overwriteDemand
     * @return ResponseInterface
     */
    public function searchFormAction(
        ?Search $search = null,
        array   $overwriteDemand = []
    ): ResponseInterface
    {
        $demand = $this->createDemandObjectFromSettings($this->settings);
        $demand->setActionAndClass(__METHOD__, __CLASS__);

        if ((int)$this->settings['disableOverrideDemand'] !== 1 && $overwriteDemand !== null) {
            $demand = $this->overwriteDemandObject($demand, $overwriteDemand);
        }

        if (null === $search) {
            $search = GeneralUtility::makeInstance(Search::class);
        }
        $search->setSettings($this->settings);
        $demand->setSearch($search);

        $assignedValues = [
            'search' => $search,
            'overwriteDemand' => $overwriteDemand,
            'demand' => $demand,
            'settings' => $this->settings,
        ];

        $event = $this->eventDispatcher->dispatch(new AddressSearchFormActionEvent($this, $assignedValues, $this->request));

        $this->view->assignMultiple($event->getAssignedValues());
        return $this->htmlResponse();
    }

    /**
     * Displays the search result
     *
     * @param Search|null $search
     * @param array $overwriteDemand
     * @return ResponseInterface
     */
    public function searchResultAction(
        ?Search $search = null,
        array   $overwriteDemand = []
    ): ResponseInterface
    {
        $demand = $this->createDemandObjectFromSettings($this->settings);
        $demand->setActionAndClass(__METHOD__, __CLASS__);

        if ($overwriteDemand !== null && (int)($this->settings['disableOverrideDemand'] ?? 0) !== 1) {
            $demand = $this->overwriteDemandObject($demand, $overwriteDemand);
        }

        if ($search !== null) {
            $search->setFields($this->settings['search']['fields']);
            $search->setSettings($this->settings);
            $demand->setSearch($search);
        }

        $addressRecords = $this->addressRepository->findDemanded($demand);

        $paginationConfiguration = $this->settings['search']['paginate'] ?? [];
        $itemsPerPage = (int)(($paginationConfiguration['itemsPerPage'] ?? $this->settings['list']['paginate']['itemsPerPage'] ?? '') ?: 10);
        $maximumNumberOfLinks = (int)($paginationConfiguration['maximumNumberOfLinks'] ?? 0);

        $currentPage = max(1, $this->request->hasArgument('currentPage') ? (int)$this->request->getArgument('currentPage') : 1);
        $paginator = GeneralUtility::makeInstance(\GeorgRinger\News\Pagination\QueryResultPaginator::class, $addressRecords, $currentPage, $itemsPerPage, (int)($this->settings['limit'] ?? 0), (int)($this->settings['offset'] ?? 0));
        $paginationClass = $paginationConfiguration['class'] ?? SimplePagination::class;
        $pagination = $this->getPagination($paginationClass, $maximumNumberOfLinks, $paginator);

        $assignedValues = [
            'news' => $addressRecords,
            'overwriteDemand' => $overwriteDemand,
            'search' => $search,
            'demand' => $demand,
            'settings' => $this->settings,
            'pagination' => [
                'currentPage' => $currentPage,
                'paginator' => $paginator,
                'pagination' => $pagination,
            ],
        ];

        $event = $this->eventDispatcher->dispatch(new AddressSearchResultActionEvent($this, $assignedValues, $this->request));

        $this->view->assignMultiple($event->getAssignedValues());
        return $this->htmlResponse();
    }

    /**
     * initialize search result action
     */
    public function initializeSearchResultAction()
    {
        $this->initializeSearchActions();
    }

    /**
     * Initialize search form action
     */
    public function initializeSearchFormAction()
    {
        $this->initializeSearchActions();
    }

    /**
     * Initialize searchForm and searchResult actions
     */
    protected function initializeSearchActions()
    {
        if ($this->arguments->hasArgument('search')) {
            $propertyMappingConfiguration = $this->arguments['search']->getPropertyMappingConfiguration();
            $propertyMappingConfiguration->allowAllProperties();
            $propertyMappingConfiguration->setTypeConverterOption(PersistentObjectConverter::class, PersistentObjectConverter::CONFIGURATION_CREATION_ALLOWED, true);
        }
    }


    /**
     * Injects a view.
     * This function is for testing purposes only.
     */
    public function setView(ViewInterface $view): void
    {
        $this->view = $view;
    }


    public function buildSettings(): void
    {
        $tsSettings = $this->configurationManager->getConfiguration(
            ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK,
            'address',
            'address_pi1'
        );
        $originalSettings = $this->configurationManager->getConfiguration(
            ConfigurationManagerInterface::CONFIGURATION_TYPE_SETTINGS
        );

        $propertiesNotAllowedViaFlexForms = ['orderByAllowed'];
        foreach ($propertiesNotAllowedViaFlexForms as $property) {
            $originalSettings[$property] = ($tsSettings['settings'] ?? [])[$property] ?? ($originalSettings[$property] ?? '');
        }
        $this->originalSettings = $originalSettings;

        // Use stdWrap for given defined settings

        if (isset($originalSettings['useStdWrap']) && !empty($originalSettings['useStdWrap'])) {
            $typoScriptService = GeneralUtility::makeInstance(TypoScriptService::class);
            $typoScriptArray = $typoScriptService->convertPlainArrayToTypoScriptArray($originalSettings);
            $stdWrapProperties = GeneralUtility::trimExplode(',', $originalSettings['useStdWrap'], true);
            foreach ($stdWrapProperties as $key) {
                if (is_array($typoScriptArray[$key . '.'] ?? null)) {
                    $cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
                    $cObj->setRequest($this->request);
                    $originalSettings[$key] = $cObj->stdWrap(
                        $typoScriptArray[$key] ?? '',
                        $typoScriptArray[$key . '.']
                    );
                }
            }
        }

        // start override
        if (isset($tsSettings['settings']['overrideFlexformSettingsIfEmpty'])) {
            $typoScriptUtility = GeneralUtility::makeInstance(TypoScript::class);
            $originalSettings = $typoScriptUtility->override($originalSettings, $tsSettings);
        }

        foreach ($hooks = ($GLOBALS['TYPO3_CONF_VARS']['EXT']['address']['Controller/AddressController.php']['overrideSettings'] ?? []) as $_funcRef) {
            $_params = [
                'originalSettings' => $originalSettings,
                'tsSettings' => $tsSettings,
            ];
            $originalSettings = GeneralUtility::callUserFunction($_funcRef, $_params, $this);
        }

        $this->settings = $originalSettings;
    }

    /**
     * When list action is called along with an address argument, we forward to detail action.
     */
    protected function forwardToDetailActionWhenRequested(): ?ForwardResponse
    {
        if (!$this->isActionAllowed('detail')
            || !$this->request->hasArgument('address')
        ) {
            return null;
        }

        $forwardResponse = new ForwardResponse('detail');
        return $forwardResponse->withArguments(['address' => $this->request->getArgument('address')]);
    }

    /**
     * Checks whether an action is enabled in switchableControllerActions configuration
     *
     * @param string $action
     * @return bool
     */
    protected function isActionAllowed(string $action): bool
    {
        $frameworkConfiguration = $this->configurationManager->getConfiguration($this->configurationManager::CONFIGURATION_TYPE_FRAMEWORK);
        // @extensionScannerIgnoreLine
        $allowedActions = $frameworkConfiguration['controllerConfiguration']['Address']['actions'] ?? [];

        return \in_array($action, $allowedActions, true);
    }


    /**
     * @param $paginationClass
     * @param int $maximumNumberOfLinks
     * @param $paginator
     * @return NumberedPagination|(NumberedPagination&LoggerAwareInterface)|(NumberedPagination&SingletonInterface)|mixed|object|LoggerAwareInterface|string|SimplePagination|(SimplePagination&LoggerAwareInterface)|(SimplePagination&SingletonInterface)|SlidingWindowPagination|(SlidingWindowPagination&LoggerAwareInterface)|(SlidingWindowPagination&SingletonInterface)|SingletonInterface|null
     */
    protected function getPagination($paginationClass, int $maximumNumberOfLinks, $paginator)
    {
        if (class_exists(NumberedPagination::class) && $paginationClass === NumberedPagination::class && $maximumNumberOfLinks) {
            $pagination = GeneralUtility::makeInstance(NumberedPagination::class, $paginator, $maximumNumberOfLinks);
        } elseif (class_exists(SlidingWindowPagination::class) && $paginationClass === SlidingWindowPagination::class && $maximumNumberOfLinks) {
            $pagination = GeneralUtility::makeInstance(SlidingWindowPagination::class, $paginator, $maximumNumberOfLinks);
        } elseif (class_exists($paginationClass)) {
            $pagination = GeneralUtility::makeInstance($paginationClass, $paginator);
        } else {
            $pagination = GeneralUtility::makeInstance(SimplePagination::class, $paginator);
        }
        return $pagination;
    }

}
