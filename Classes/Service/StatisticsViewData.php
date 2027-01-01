<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Service;

use nkfire\RescueReports\Domain\Repository\EventRepository;
use nkfire\RescueReports\Domain\Repository\StationRepository;

/** Assemble view data for the embedded statistics and the standalone statistics plugin. */
final class StatisticsViewData
{
    public function __construct(
        private readonly EventRepository $events,
        private readonly StationRepository $stations,
    ) {}

    public function forList(int $stationUid, int $year, array $settings): array
    {
        $longest = (bool)($settings['showLongestOperation'] ?? false);
        $shortest = (bool)($settings['showShortestOperation'] ?? false);
        if ($year > 0) {
            return $this->events->getStatisticsForYear($year, $stationUid, $longest, $shortest);
        }
        return $this->events->getYearlyStatistics($stationUid, (int)($settings['statisticsYears'] ?? 0), $longest, $shortest);
    }

    public function forPlugin(int $stationUid, iterable $stations, array $settings): array
    {
        $monthly = (bool)($settings['showMonthlyChart'] ?? true);
        $categories = (bool)($settings['showCategoryStatistics'] ?? true);
        $overview = (bool)($settings['showStationYearOverview'] ?? false);
        $needsYears = $categories || !empty($settings['showLongestOperation']) || !empty($settings['showShortestOperation']);
        $statistics = $needsYears ? $this->forList($stationUid, 0, $settings) : [];
        $station = $stationUid > 0 ? $this->stations->findByUid($stationUid) : null;

        return [
            'statistics' => $statistics,
            'monthlyStatistics' => $monthly
                ? $this->events->getMonthlyStatistics($stationUid, (int)($settings['statisticsYears'] ?? 0))
                : [],
            'showMonthlyChart' => $monthly,
            'showCategoryStatistics' => $categories,
            'showStationYearOverview' => $overview,
            'stationYearOverview' => $overview ? $this->stationOverview($stations) : [],
            'stationName' => $station?->getName() ?? '',
            'statisticsTitleYear' => count($statistics) === 1 ? (string)array_key_first($statistics) : '',
            'stationUid' => $stationUid,
            'activeStationUid' => $stationUid,
            'stations' => $stations,
            'showStationFilter' => (bool)($settings['showStationFilter'] ?? true),
        ];
    }

    private function stationOverview(iterable $stations): array
    {
        $names = [];
        foreach ($stations as $station) {
            $names[(int)$station->getUid()] = $station->getName();
        }
        $overview = $this->events->getStationYearOverview(array_keys($names), (int)date('Y'));
        $overview['rows'] = [];
        foreach ($names as $uid => $name) {
            $data = $overview['stations'][$uid] ?? [];
            $overview['rows'][] = [
                'name' => $name,
                'count' => $data['count'] ?? 0,
                'duration' => $data['duration'] ?? '—',
            ];
        }
        return $overview;
    }
}
