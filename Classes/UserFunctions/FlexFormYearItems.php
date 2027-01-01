<?php
declare(strict_types=1);

namespace nkfire\RescueReports\UserFunctions;

use nkfire\RescueReports\Compatibility\Core;
use nkfire\RescueReports\Domain\Repository\EventRepository;

final class FlexFormYearItems
{
    /** Keep "all" and "current" from the FlexForm, then offer fixed calendar years. */
    public function addYears(array &$config): void
    {
        $current = (int)date('Y');
        $years = array_unique([$current, $current - 1, ...EventRepository::getPresetYears()]);
        rsort($years, SORT_NUMERIC);
        foreach ($years as $year) {
            if ($year >= 1000 && $year <= 9999) {
                $config['items'][] = Core::selectItem((string)$year, (string)$year);
            }
        }
    }
}
