<?php
declare(strict_types=1);

// Run separately without a TYPO3 bootstrap: php Tests/Statistics.php /path/to/typo3_src
namespace nkfire\RescueReports\Tests;

use nkfire\RescueReports\Domain\Repository\EventRepository;
use nkfire\RescueReports\Domain\Repository\StationRepository;
use nkfire\RescueReports\Service\StatisticsViewData;

require __DIR__ . '/DatabaseBootstrap.php';

foreach (['event', 'type', 'category'] as $model) {
    $GLOBALS['TCA']['tx_rescuereports_domain_model_' . $model]['ctrl'] = [
        'delete' => 'deleted',
        'enablecolumns' => ['disabled' => 'hidden'],
    ];
}

$events = new class extends EventRepository {
    public function __construct() {}
    public function createQuery() { return $this; }
    public function getQuerySettings() { return $this; }
    public function getStoragePageIds() { return [5]; }
};
$stations = (new \ReflectionClass(StationRepository::class))->newInstanceWithoutConstructor();
$service = new StatisticsViewData($events, $stations);
foreach ([
    'CREATE TABLE tx_rescuereports_domain_model_event(uid INTEGER PRIMARY KEY,pid int,start datetime,end datetime,title text,enable_keyword_escalation int,hidden int,deleted int)',
    'CREATE TABLE tx_rescuereports_domain_model_type(uid INTEGER PRIMARY KEY,title text,category int,deleted int,hidden int)',
    'CREATE TABLE tx_rescuereports_domain_model_category(uid INTEGER PRIMARY KEY,title text,color text,hidden int DEFAULT 0,deleted int DEFAULT 0)',
    "INSERT INTO tx_rescuereports_domain_model_category (uid,title,color) VALUES (1,'TH','#119911'),(2,'Brand','#aa0000')",
    "INSERT INTO tx_rescuereports_domain_model_type VALUES (1,'Hilfe',1,0,0),(2,'Feuer',2,0,0)",
] as $sql) {
    $db->executeStatement($sql);
}
foreach (['type', 'keyword_escalation', 'station'] as $name) {
    $db->executeStatement("CREATE TABLE tx_rescuereports_event_{$name}_mm(uid_local int,uid_foreign int)");
}

$db->executeStatement("INSERT INTO tx_rescuereports_domain_model_event VALUES
    (1,5,'2023-12-31 23:59:59',NULL,'Gap',0,0,0),
    (2,5,'2025-12-31 23:59:59',NULL,'Previous',0,0,0),
    (3,5,'2026-01-01 00:00:00','2026-01-01 01:00:00','First',1,0,0),
    (4,5,'2026-12-31 23:59:59','2027-01-01 00:05:00','Last',0,0,0),
    (5,5,'2027-01-01 00:00:00',NULL,'Next',0,0,0),
    (6,5,'2026-02-01',NULL,'Hidden',0,1,0),
    (7,5,'2026-02-01',NULL,'Deleted',0,0,1),
    (8,6,'2026-02-01',NULL,'Other folder',0,0,0)");
$db->executeStatement('INSERT INTO tx_rescuereports_event_type_mm VALUES (1,1),(2,1),(3,1),(4,1),(5,1),(6,1),(7,1),(8,1)');
$db->executeStatement('INSERT INTO tx_rescuereports_event_keyword_escalation_mm VALUES (3,2)');
$db->executeStatement('INSERT INTO tx_rescuereports_event_station_mm VALUES (2,7),(3,7),(4,8)');
foreach (['type', 'keyword_escalation', 'station'] as $name) {
    $db->executeStatement("ALTER TABLE tx_rescuereports_event_{$name}_mm ADD COLUMN sorting int DEFAULT 0");
}

foreach ([0, 7, 999] as $station) {
    foreach ([[false, false], [true, false], [false, true], [true, true]] as [$longest, $shortest]) {
        $all = $events->getYearlyStatistics($station, 0, $longest, $shortest);
        $settings = ['statisticsYears' => 1, 'showLongestOperation' => $longest, 'showShortestOperation' => $shortest];
        foreach ([2024, 2025, 2026, 2027, 2028] as $year) {
            $result = $service->forList($station, $year, $settings);
            if ($result !== array_intersect_key($all, [$year => true])) {
                throw new \RuntimeException("Statistics differ for year $year and station $station");
            }
        }
    }
}
$year = $service->forList(0, 2026, [])[2026];
if ($year['total'] !== 2 || empty($year['yearCompare']) || $service->forList(7, 2026, [])[2026]['total'] !== 1) {
    throw new \RuntimeException('Unexpected visibility, comparison or station totals');
}

$plugin = $service->forPlugin(0, [], ['showMonthlyChart' => false]);
if ($plugin['statistics'] !== $events->getYearlyStatistics() || $plugin['monthlyStatistics'] !== []) {
    throw new \RuntimeException('Unexpected standalone statistics');
}
$disabled = $service->forPlugin(0, [], ['showMonthlyChart' => false, 'showCategoryStatistics' => false]);
if ($disabled['statistics'] !== [] || $disabled['stationYearOverview'] !== []) {
    throw new \RuntimeException('Disabled statistics must stay empty');
}

// Exercise the database selection before Extbase hydrates the list, cards and feed.
foreach (['number text', 'location text', 'description text', 'disable_detail int DEFAULT 0'] as $column) {
    $db->executeStatement("ALTER TABLE tx_rescuereports_domain_model_event ADD COLUMN $column");
}
$db->executeStatement("UPDATE tx_rescuereports_domain_model_event SET disable_detail = 1, description = 'Berichtstext' WHERE uid = 4");
$selection = new \ReflectionMethod(EventRepository::class, 'matchingIds');
$ids = static fn(string $term, bool $requireDetails = false): array =>
    $selection->invoke($events, 0, '2026-01-01', '2026-12-31', $term, 0, $requireDetails);
if ($ids('') !== [4, 3] || $ids('', true) !== [3] || $ids('Berichtstext') !== [] || $ids('Last') !== [4]) {
    throw new \RuntimeException('List and detail visibility mismatch');
}
if ($ids('Feuer') !== [3] || $ids('Hilfe') !== [4, 3]) {
    throw new \RuntimeException('Visible terms missing from search');
}
foreach (['hidden', 'deleted'] as $flag) {
    $db->executeStatement("UPDATE tx_rescuereports_domain_model_type SET $flag = 1 WHERE uid = 2");
    $stats = $events->getStatisticsForYear(2026)[2026];
    if ($ids('Feuer') !== [] || $ids('First') !== [3] || $stats['total'] !== 2
        || array_column($stats['categories'], 'title') !== ['TH']) {
        throw new \RuntimeException("Unexpected fallback for $flag escalation");
    }
    $db->executeStatement("UPDATE tx_rescuereports_domain_model_type SET $flag = 0 WHERE uid = 2");
    $db->executeStatement("UPDATE tx_rescuereports_domain_model_type SET $flag = 1 WHERE uid = 1");
    $stats = $events->getStatisticsForYear(2026)[2026];
    if ($ids('Hilfe') !== [] || $ids('Feuer') !== [3] || $stats['total'] !== 2
        || !in_array('Brand', array_column($stats['categories'], 'title'), true)) {
        throw new \RuntimeException("Unexpected fallback for $flag base type");
    }
    $db->executeStatement("UPDATE tx_rescuereports_domain_model_type SET $flag = 0 WHERE uid = 1");
    $db->executeStatement("UPDATE tx_rescuereports_domain_model_category SET $flag = 1");
    $stats = $events->getStatisticsForYear(2026)[2026];
    if ($stats['total'] !== 2 || array_column($stats['categories'], 'uid') !== [0]) {
        throw new \RuntimeException("Unexpected fallback for $flag categories");
    }
    $db->executeStatement("UPDATE tx_rescuereports_domain_model_category SET $flag = 0");
}

// Imports can assign several keywords. Count the first visible one in stored order, independent of row order.
$category = static fn(): array =>
    array_column(array_filter($events->getStatisticsForYear(2027)[2027]['categories'], static fn($row) => $row['count'] === 1), 'title');
foreach ([
    'sorting' => ['(5,1,2),(5,2,1)', 'Brand'],
    'reversed' => ['(5,2,1),(5,1,2)', 'Brand'],
    'equal sorting' => ['(5,2,0),(5,1,0)', 'TH'],
    'missing record first' => ['(5,99,0),(5,2,1),(5,1,2)', 'Brand'],
] as $case => [$rows, $expected]) {
    $db->executeStatement('DELETE FROM tx_rescuereports_event_type_mm WHERE uid_local = 5');
    $db->executeStatement("INSERT INTO tx_rescuereports_event_type_mm (uid_local,uid_foreign,sorting) VALUES $rows");
    if ($events->getStatisticsForYear(2027)[2027]['total'] !== 1 || $category() !== [$expected]) {
        throw new \RuntimeException("Unexpected category for several keywords: $case");
    }
}
echo "Annual statistics and visibility passed\n";
