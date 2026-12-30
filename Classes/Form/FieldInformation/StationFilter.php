<?php

declare(strict_types=1);

namespace nkfire\RescueReports\Form\FieldInformation;

use nkfire\RescueReports\Compatibility\Core;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;

/**
 * Suchfeld über der Auswahl der eingesetzten Einheiten. Filtert nur die Anzeige, die Auswahl bleibt erhalten.
 */
final class StationFilter extends AbstractNode
{
    public function render(): array
    {
        $result = $this->initializeResultArray();
        // TYPO3 erlaubt hier nur wenige HTML-Tags. Das Eingabefeld erzeugt das Skript.
        $result['html'] = '<div class="rescue-reports-station-filter mb-3" data-label="' . $this->label('stationFilter.label')
            . '" data-empty="' . $this->label('stationFilter.empty') . '"></div>';

        if (Core::isV11()) {
            $result['requireJsModules'][] = JavaScriptModuleInstruction::forRequireJS('TYPO3/CMS/RescueReports/Form/StationFilter');
        } else {
            $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@nkfire/rescue-reports/form/StationFilter.js');
        }

        return $result;
    }

    private function label(string $key): string
    {
        return htmlspecialchars($GLOBALS['LANG']->sL('LLL:EXT:rescue_reports/Resources/Private/Language/locallang_db.xlf:' . $key));
    }
}
