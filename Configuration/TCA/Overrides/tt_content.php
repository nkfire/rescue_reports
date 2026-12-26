<?php
declare(strict_types=1);

defined('TYPO3') or die();

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

use TYPO3\CMS\Core\Information\Typo3Version;

(static function (): void {
    $major = (new Typo3Version())->getMajorVersion();
    if ($major === 11) {
        require __DIR__ . '/../../Legacy11/TCA/Overrides/tt_content.php';
        return;
    }
    foreach ([
        'Eventlist' => 'Einsatzübersicht',
        'Statistics' => 'Jahresstatistik',
        'Sidebar' => 'Sidebar',
        'Cards' => 'Cards',
        'Rss' => 'RSS-Feed',
    ] as $plugin => $title) {
        $key = strtolower($plugin);
        $form = 'FILE:EXT:rescue_reports/Configuration/FlexForms/' . $key . '.xml';
        $arguments = ['RescueReports', $plugin, 'Rescue Reports: ' . $title, 'rescue_reports_' . $key];
        if ($major >= 14) {
            ExtensionUtility::registerPlugin(...$arguments, flexForm: $form);
            continue;
        }
        $type = ExtensionUtility::registerPlugin(...$arguments);
        ExtensionManagementUtility::addToAllTCAtypes(
            'tt_content', '--div--;Konfiguration,pi_flexform,', $type, 'after:subheader'
        );
        ExtensionManagementUtility::addPiFlexFormValue('*', $form, $type);
    }
})();
