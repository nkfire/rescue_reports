<?php
declare(strict_types=1);

defined('TYPO3') or die();

if (\nkfire\RescueReports\Compatibility\Core::isV11()) {
    $GLOBALS['TCA']['tx_rescuereports_domain_model_image'] = require __DIR__ . '/../../Legacy11/TCA/tx_rescuereports_domain_model_image.php';
    require __DIR__ . '/../../Legacy11/TCA/Overrides/tx_rescuereports_domain_model_event.php';
}
