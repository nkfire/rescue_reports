<?php

defined('TYPO3') or die();

use TYPO3\CMS\Extbase\Utility\ExtensionUtility;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use nkfire\RescueReports\Controller\EventController;

// Kein __DIR__: TYPO3 fasst diese Datei im Cache mit anderen zusammen.
require_once ExtensionManagementUtility::extPath('rescue_reports') . 'Resources/Private/Php/ClassLoading.php';

(static function (): void {
    $legacy = \nkfire\RescueReports\Compatibility\Core::isV11();
    $presets = &$GLOBALS['TYPO3_CONF_VARS']['RTE']['Presets'];
    if ($legacy) {
        $presets['rescue_reports'] = 'EXT:rescue_reports/Configuration/Legacy11/RTE/RteConfig.yaml';
    } else {
        foreach (['rescue_reports', 'rescue_reports_v2', 'rescue_reports_v3'] as $name) {
            $presets[$name] = 'EXT:rescue_reports/Configuration/RTE/RteConfig.yaml';
        }
    }

    ExtensionManagementUtility::addTypoScriptSetup('
        config.pageTitleProviders.rescueReportsEvent {
            provider = nkfire\\RescueReports\\PageTitle\\EventPageTitleProvider
            before = record
        }
    ');

    foreach ([
        'Eventlist' => ['list,show', 'list'],
        'Statistics' => ['statistics', 'statistics'],
        'Sidebar' => ['list', ''],
        'Cards' => ['cards', ''],
        'Rss' => ['rss', ''],
    ] as $plugin => [$actions, $uncached]) {
        $arguments = [
            'RescueReports', $plugin, [EventController::class => $actions],
            $uncached === '' ? [] : [EventController::class => $uncached],
        ];
        if (!$legacy) {
            $arguments[] = ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT;
        }
        ExtensionUtility::configurePlugin(...$arguments);
    }
})();

// Fahrzeugname automatisch setzen
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] =
    \nkfire\RescueReports\Hooks\VehicleNameAutoFill::class;

// Slug-Erzeugung für Events
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] =
    \nkfire\RescueReports\Hooks\DataHandlerHook::class;

// Custom Routing Aspect für Station-Prefix (case-insensitive, nur Primary Brigade)
$GLOBALS['TYPO3_CONF_VARS']['SYS']['routing']['aspects']['StationPrefixAspect'] =
    \nkfire\RescueReports\Routing\StationPrefixAspect::class;


// Suchfeld über den eingesetzten Einheiten
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1798700001] = [
    'nodeName' => 'rescueReportsStationFilter',
    'priority' => 40,
    'class' => \nkfire\RescueReports\Form\FieldInformation\StationFilter::class,
];

if (\nkfire\RescueReports\Compatibility\Core::isV11()) {
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][] = [
        'nodeName' => 'eventVehicleAssignment',
        'priority' => 40,
        'class' => \nkfire\RescueReports\Form\Element\EventVehicleAssignmentElement::class,
    ];

    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/install']['update']['rescueReportsInitialData'] =
        \nkfire\RescueReports\Updates\InitialDataWizard::class;

    // TextSnippets Modal CSS laden
    $GLOBALS['TYPO3_CONF_VARS']['BE']['stylesheets']['rescue_reports_textsnippets'] =
        'EXT:rescue_reports/Resources/Public/Css/textsnippets-modal-1.0.1.css';

    // TextSnippets AJAX Route registrieren
    $GLOBALS['TYPO3_CONF_VARS']['BE']['AJAX']['rescue_reports_snippets'] =
        \nkfire\RescueReports\Controller\Backend\SnippetAjaxController::class . '::listAction';
}
