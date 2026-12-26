<?php
defined('TYPO3') or die();

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Information\Typo3Version;

// Required for TYPO3 12; TYPO3 13+ can instead load the Site Set.
ExtensionManagementUtility::addStaticFile(
    'rescue_reports',
    'Configuration/TypoScript',
    'Rescue Reports'
);

// TYPO3 13+ loads Configuration/page.tsconfig automatically. TYPO3 12 does
// not, so register the same configuration explicitly there.
if (\nkfire\RescueReports\Compatibility\Core::isV11()) {
    ExtensionManagementUtility::allowTableOnStandardPages('tx_rescuereports_domain_model_event');
    ExtensionManagementUtility::addPageTSConfig(
        "@import 'EXT:rescue_reports/Configuration/Legacy11/TSconfig/NewContentElementWizard.tsconfig'"
    );
} elseif ((new Typo3Version())->getMajorVersion() < 13) {
    ExtensionManagementUtility::addPageTSConfig(
        "@import 'EXT:rescue_reports/Configuration/page.tsconfig'"
    );
}
