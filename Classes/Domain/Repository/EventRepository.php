<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Domain\Repository;

use nkfire\RescueReports\Compatibility\Database;
use nkfire\RescueReports\Domain\Model\Event;
use nkfire\RescueReports\Domain\Model\Station;
use nkfire\RescueReports\Domain\Model\Type;
use nkfire\RescueReports\Service\ChartBuilder;
use nkfire\RescueReports\Service\StatisticsService;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use nkfire\RescueReports\Service\EventDuration;
use nkfire\RescueReports\Service\EventNumberService;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

class EventRepository extends Repository
{
    private function storageIds(): array
    {
        $ids = $this->createQuery()->getQuerySettings()->getStoragePageIds();
        return array_values(array_filter(array_map('intval', $ids), static fn(int $id) => $id > 0));
    }

    private function storageConstraint(QueryBuilder $qb): string
    {
        $ids = $this->storageIds();
        return $ids ? $qb->expr()->in('e.pid', $qb->createNamedParameter($ids, Database::integerArray())) : '1=1';
    }

    /**
     * Holt ein einzelnes Event inkl. Relationen
     */
    public function findByUid($uid)
    {
        $query = $this->createQuery();
        $query->getQuerySettings()->setRespectStoragePage((bool)array_filter($query->getQuerySettings()->getStoragePageIds()));
        $query->matching($query->equals('uid', (int)$uid));
        $query->setLimit(1);

        $event = $query->execute()->getFirst();

        if ($event instanceof \nkfire\RescueReports\Domain\Model\Event) {
            $event->getStations();
            $event->getVehicles();
        }

        return $event;
    }

    /**
     * Liefert alle Events (optional: mit Relationen)
     */
    public function findAllWithRelations(): QueryResultInterface
    {
        $query = $this->createQuery();
        $query->getQuerySettings()->setRespectStoragePage((bool)array_filter($query->getQuerySettings()->getStoragePageIds()));
        $query->setOrderings($this->getDefaultOrderings());

        return $query->execute();
    }

    /**
     * Suche mit optionalen Filtern (Datum & Limit)
     */
    public function search(string $searchWord = '', $dateFrom = null, $dateTo = null, int $limit = 0, bool $excludeDisabledDetail = false): QueryResultInterface
    {
        $uids = $this->matchingIds(0, $dateFrom, $dateTo, $searchWord, $limit, $excludeDisabledDetail);

        return $this->findByUids($uids);
    }

    /**
     * Suche gefiltert nach Station
     */
    public function searchByStation(
        int $stationUid,
        string $searchWord = '',
        $dateFrom = null,
        $dateTo = null,
        int $limit = 0,
        bool $excludeDisabledDetail = false
    ): QueryResultInterface {
        $uids = $this->matchingIds($stationUid, $dateFrom, $dateTo, $searchWord, $limit, $excludeDisabledDetail);

        return $this->findByUids($uids);
    }

    /**
     * Liefert Events gefiltert nach Datum & Limit
     */
    public function findFiltered($dateFrom = null, $dateTo = null, int $limit = 0, bool $excludeDisabledDetail = false): QueryResultInterface
    {
        $query = $this->createQuery();
        $query->getQuerySettings()->setRespectStoragePage((bool)array_filter($query->getQuerySettings()->getStoragePageIds()));

        $constraints = $this->buildDateConstraints($query, $dateFrom, $dateTo);

        if ($excludeDisabledDetail) {
            $constraints[] = $query->equals('disableDetail', false);
        }

        if (!empty($constraints)) {
            $query->matching(count($constraints) === 1 ? $constraints[0] : $query->logicalAnd(...$constraints));
        }

        if ($limit > 0) {
            $query->setLimit($limit);
        }

        $query->setOrderings($this->getDefaultOrderings());

        return $query->execute();
    }

    /**
     * Liefert Events gefiltert nach Station, Datum & Limit
     */
    public function findFilteredByStation(int $stationUid, $dateFrom = null, $dateTo = null, int $limit = 0, bool $excludeDisabledDetail = false): QueryResultInterface
    {
        $uids = $this->matchingIds($stationUid, $dateFrom, $dateTo, '', $limit, $excludeDisabledDetail);

        return $this->findByUids($uids);
    }

    /**
     * Load stations and keywords of all listed events together instead of once per event.
     * Translations and workspace previews keep the regular lazy loading with its overlays.
     *
     * @param iterable<Event> $events
     */
    public function preloadRelations(iterable $events): void
    {
        $context = GeneralUtility::makeInstance(Context::class);
        if ((int)$context->getPropertyFromAspect('workspace', 'id', 0) > 0
            || (int)$context->getPropertyFromAspect('language', 'id', 0) > 0
        ) {
            return;
        }
        $byUid = [];
        foreach ($events as $event) {
            if ($event instanceof Event && (int)$event->_getProperty('_languageUid') <= 0) {
                $byUid[(int)$event->getUid()] = $event;
            }
        }
        if (count($byUid) < 2) {
            return;
        }

        $relations = [
            'stations' => ['tx_rescuereports_event_station_mm', Station::class],
            'types' => ['tx_rescuereports_event_type_mm', Type::class],
            'keywordEscalation' => ['tx_rescuereports_event_keyword_escalation_mm', Type::class],
        ];
        $related = $needed = [];
        foreach ($relations as $property => [$table, $class]) {
            $related[$property] = $this->relatedIds($table, array_keys($byUid));
            foreach ($related[$property] as $ids) {
                $needed[$class] = ($needed[$class] ?? []) + array_flip($ids);
            }
        }
        $objects = [];
        foreach ($needed as $class => $ids) {
            foreach ($this->findRelated($class, array_keys($ids)) as $object) {
                $objects[$class][(int)$object->getUid()] = $object;
            }
        }
        foreach ($byUid as $eventUid => $event) {
            foreach ($relations as $property => [, $class]) {
                $storage = new ObjectStorage();
                foreach ($related[$property][$eventUid] ?? [] as $uid) {
                    // Hidden or deleted records are missing here, as with regular loading.
                    if (isset($objects[$class][$uid])) {
                        $storage->attach($objects[$class][$uid]);
                    }
                }
                $storage->_memorizeCleanState();
                $event->_setProperty($property, $storage);
                $event->_memorizeCleanState($property);
            }
        }
    }

    /** Related records may live in another folder, as with regular loading. */
    protected function findRelated(string $class, array $uids): iterable
    {
        $query = $this->persistenceManager->createQueryForType($class);
        $query->getQuerySettings()->setRespectStoragePage(false);
        $query->getQuerySettings()->setRespectSysLanguage(false);
        $query->matching($query->in('uid', $uids));
        return $query->execute();
    }

    /** @return array<int,int[]> related UIDs by event UID in the order set in the backend */
    private function relatedIds(string $table, array $eventUids): array
    {
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($table);
        $rows = $qb->select('uid_local', 'uid_foreign')
            ->from($table)
            ->where($qb->expr()->in('uid_local', $qb->createNamedParameter($eventUids, Database::integerArray())))
            ->orderBy('sorting', 'ASC')
            ->addOrderBy('uid_foreign', 'ASC')
            ->executeQuery();
        $ids = [];
        foreach (Database::rows($rows) as $row) {
            $ids[(int)$row['uid_local']][] = (int)$row['uid_foreign'];
        }
        return $ids;
    }

    /**
     * Gemeinsame Sortierung
     */
    protected function getDefaultOrderings(): array
    {
        return [
            'start' => QueryInterface::ORDER_DESCENDING,
            'number' => QueryInterface::ORDER_DESCENDING,
            'uid' => QueryInterface::ORDER_DESCENDING,
        ];
    }

    /**
     * Baut Datums-Constraints für den Einsatzbeginn auf
     *
     * dateFrom => start ab 00:00:00 dieses Tages
     * dateTo   => start bis 23:59:59 dieses Tages
     */
    protected function buildDateConstraints($query, $dateFrom = null, $dateTo = null): array
    {
        $constraints = [];

        $fromDate = $this->convertToDateTime($dateFrom);
        if ($fromDate instanceof \DateTimeInterface) {
            $fromDate = (clone $fromDate)->setTime(0, 0, 0)->format('Y-m-d H:i:s');
            $constraints[] = $query->greaterThanOrEqual('start', $fromDate);
        }

        $toDate = $this->convertToDateTime($dateTo);
        if ($toDate instanceof \DateTimeInterface) {
            $toDate = (clone $toDate)->setTime(23, 59, 59)->format('Y-m-d H:i:s');
            $constraints[] = $query->lessThanOrEqual('start', $toDate);
        }

        return $constraints;
    }

    /**
     * Hilfsfunktion: String oder Timestamp -> DateTime
     */
    protected function convertToDateTime($value): ?\DateTime
    {
        return \nkfire\RescueReports\Service\EventFilter::date($value);
    }

    private function matchingIds(
        int $stationUid,
        $dateFrom,
        $dateTo,
        string $searchWord,
        int $limit,
        bool $excludeDisabledDetail = false
    ): array {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_rescuereports_domain_model_event');

        $queryBuilder
            ->select('e.uid', 'e.start', 'e.number')
            ->from('tx_rescuereports_domain_model_event', 'e')
            ->where($this->storageConstraint($queryBuilder), 'e.deleted = 0', 'e.hidden = 0');
        if ($stationUid > 0) {
            $queryBuilder->innerJoin('e', 'tx_rescuereports_event_station_mm', 'mm', 'mm.uid_local = e.uid')
                ->andWhere($queryBuilder->expr()->eq('mm.uid_foreign', $queryBuilder->createNamedParameter($stationUid, ParameterType::INTEGER)));
        }
        if ($excludeDisabledDetail) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq(
                    'e.disable_detail',
                    $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)
                )
            );
        }

        $fromDate = $this->convertToDateTime($dateFrom);
        if ($fromDate instanceof \DateTimeInterface) {
            $fromDate = (clone $fromDate)->setTime(0, 0, 0)->format('Y-m-d H:i:s');
            $queryBuilder->andWhere(
                $queryBuilder->expr()->gte(
                    'e.start',
                    $queryBuilder->createNamedParameter($fromDate)
                )
            );
        }

        $toDate = $this->convertToDateTime($dateTo);
        if ($toDate instanceof \DateTimeInterface) {
            $toDate = (clone $toDate)->setTime(23, 59, 59)->format('Y-m-d H:i:s');
            $queryBuilder->andWhere(
                $queryBuilder->expr()->lte(
                    'e.start',
                    $queryBuilder->createNamedParameter($toDate)
                )
            );
        }

        if (trim($searchWord) !== '') {
            $queryBuilder
                ->leftJoin('e', 'tx_rescuereports_event_type_mm', 'tm', 'tm.uid_local = e.uid')
                ->leftJoin('tm', 'tx_rescuereports_domain_model_type', 't', 'tm.uid_foreign = t.uid AND t.hidden = 0 AND t.deleted = 0')
                ->leftJoin('e', 'tx_rescuereports_event_keyword_escalation_mm', 'km', 'km.uid_local = e.uid AND e.enable_keyword_escalation = 1')
                ->leftJoin('km', 'tx_rescuereports_domain_model_type', 'k', 'km.uid_foreign = k.uid AND k.hidden = 0 AND k.deleted = 0');
            $like = '%' . $queryBuilder->escapeLikeWildcards($searchWord) . '%';
            $terms = [];
            foreach (['e.title', 'e.location', 'e.number', 't.title', 'k.title'] as $field) {
                $terms[] = $queryBuilder->expr()->like($field, $queryBuilder->createNamedParameter($like));
            }
            $terms[] = $queryBuilder->expr()->and(
                'e.disable_detail = 0',
                $queryBuilder->expr()->like('e.description', $queryBuilder->createNamedParameter($like))
            );
            // Match the visible running number as well as the stored report number.
            if (preg_match('/^[0-9]{1,3}$/D', $searchWord) && (int)$searchWord > 0) {
                $years = $this->getAvailableYears($stationUid);
                $matches = [];
                foreach ($this->stationNumbers($stationUid ? [$stationUid] : [], $years) as $uid => $numbers) {
                    if (in_array((int)$searchWord, $numbers, true)) {
                        $matches[] = $uid;
                    }
                }
                if ($matches) {
                    $terms[] = $queryBuilder->expr()->in('e.uid', $queryBuilder->createNamedParameter($matches, Database::integerArray()));
                }
            }
            $queryBuilder->andWhere($queryBuilder->expr()->or(...$terms));
        }

        $queryBuilder
            ->groupBy('e.uid', 'e.start', 'e.number')
            ->orderBy('e.start', 'DESC')
            ->addOrderBy('e.number', 'DESC')
            ->addOrderBy('e.uid', 'DESC');

        if ($limit > 0) {
            $queryBuilder->setMaxResults($limit);
        }

        $uids = $queryBuilder->executeQuery()->fetchFirstColumn();

        return array_map('intval', $uids ?: []);
    }

    /**
     * Baut aus einer UID-Liste ein Extbase-QueryResult.
     */
    protected function findByUids(array $uids): QueryResultInterface
    {
        $query = $this->createQuery();
        $query->getQuerySettings()->setRespectStoragePage((bool)array_filter($query->getQuerySettings()->getStoragePageIds()));

        if ($uids === []) {
            $query->matching($query->equals('uid', 0));
            return $query->execute();
        }

        $query->matching($query->in('uid', $uids));
        $query->setOrderings($this->getDefaultOrderings());

        return $query->execute();
    }

    private static function getYearSql(string $field, AbstractPlatform $platform): string
    {
        if (self::isSqlitePlatform($platform)) {
            return "CAST(strftime('%Y', $field) AS INTEGER)";
        }

        if ($platform instanceof PostgreSQLPlatform) {
            return "CAST(EXTRACT(YEAR FROM $field) AS INTEGER)";
        }

        if ($platform instanceof AbstractMySQLPlatform || $platform instanceof \Doctrine\DBAL\Platforms\MySqlPlatform) {
            return "YEAR($field)";
        }

        throw new \LogicException('Unsupported database platform for rescue report statistics: ' . $platform::class);
    }

    private function getMonthSql(string $field, AbstractPlatform $platform): string
    {
        if (self::isSqlitePlatform($platform)) {
            return "CAST(strftime('%m', $field) AS INTEGER)";
        }

        if ($platform instanceof PostgreSQLPlatform) {
            return "CAST(EXTRACT(MONTH FROM $field) AS INTEGER)";
        }

        if ($platform instanceof AbstractMySQLPlatform || $platform instanceof \Doctrine\DBAL\Platforms\MySqlPlatform) {
            return "MONTH($field)";
        }

        throw new \LogicException('Unsupported database platform for rescue report statistics: ' . $platform::class);
    }

    /**
     * Doctrine DBAL 3 calls this SqlitePlatform, while DBAL 4 and TYPO3 13/14
     * use SQLitePlatform. Comparing the class name keeps this compatible without
     * relying on platform methods that TYPO3's DBAL 4 platform wrappers omit.
     */
    private static function isSqlitePlatform(AbstractPlatform $platform): bool
    {
        return str_ends_with(strtolower($platform::class), '\\sqliteplatform');
    }


    public function stationNumbers(array $stations, array $years): array
    {
        if (!$years) {
            return [];
        }
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_rescuereports_domain_model_event');
        $qb->select('e.uid', 'e.start', 'mm.uid_foreign AS station_uid')
            ->from('tx_rescuereports_domain_model_event', 'e')
            ->innerJoin('e', 'tx_rescuereports_event_station_mm', 'mm', 'mm.uid_local = e.uid')
            ->where(
                $this->storageConstraint($qb),
                'e.deleted = 0',
                'e.hidden = 0',
                $stations ? $qb->expr()->in('mm.uid_foreign', $qb->createNamedParameter($stations, Database::integerArray())) : '1=1',
                $qb->expr()->gte('e.start', $qb->createNamedParameter(min($years) . '-01-01 00:00:00')),
                $qb->expr()->lt('e.start', $qb->createNamedParameter((max($years) + 1) . '-01-01 00:00:00'))
            )
            ->orderBy('e.start', 'ASC')->addOrderBy('e.uid', 'ASC');
        return EventNumberService::index(Database::rows($qb->executeQuery()));
    }

    /**
     * Zählt die Einsätze einer Station innerhalb eines Jahres bis zum aktuellen Einsatzzeitpunkt.
     * Bei gleichem Startzeitpunkt entscheidet die UID.
     */
    public function countByStationAndYearUntil(\DateTime $date, int $stationUid, int $currentEventUid = 0): int
    {
        if ($stationUid <= 0) {
            return 0;
        }

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_rescuereports_domain_model_event');

        $yearStart = new \DateTime($date->format('Y-01-01 00:00:00'));

        $count = $queryBuilder
            ->count('e.uid')
            ->from('tx_rescuereports_domain_model_event', 'e')
            ->innerJoin(
                'e',
                'tx_rescuereports_event_station_mm',
                'mm',
                $queryBuilder->expr()->eq(
                    'mm.uid_local',
                    $queryBuilder->quoteIdentifier('e.uid')
                )
            )
            ->where(
                $this->storageConstraint($queryBuilder),
                $queryBuilder->expr()->eq(
                    'e.deleted',
                    $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)
                ),
                $queryBuilder->expr()->eq(
                    'e.hidden',
                    $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)
                ),
                $queryBuilder->expr()->eq(
                    'mm.uid_foreign',
                    $queryBuilder->createNamedParameter($stationUid, ParameterType::INTEGER)
                ),
                $queryBuilder->expr()->gte(
                    'e.start',
                    $queryBuilder->createNamedParameter($yearStart->format('Y-m-d H:i:s'))
                ),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->lt(
                        'e.start',
                        $queryBuilder->createNamedParameter($date->format('Y-m-d H:i:s'))
                    ),
                    $queryBuilder->expr()->and(
                        $queryBuilder->expr()->eq(
                            'e.start',
                            $queryBuilder->createNamedParameter($date->format('Y-m-d H:i:s'))
                        ),
                        $queryBuilder->expr()->lte(
                            'e.uid',
                            $queryBuilder->createNamedParameter($currentEventUid, ParameterType::INTEGER)
                        )
                    )
                )
            )
            ->executeQuery()
            ->fetchOne();

        return (int)$count;
    }

    /**
     * Liefert Jahresstatistiken nach Kategorie.
     *
     * Optional: Filterung auf eine Ortsfeuerwehr (stationUid > 0).
     *
     * Rückgabe: [
     *   2025 => [
     *     'total' => 150,
     *     'categories' => [
     *       ['uid' => 1, 'title' => 'Brand', 'color' => '#e74c3c', 'count' => 45, 'percent' => 30.0],
     *       ...
     *     ],
     *   ],
     *   ...
     * ]
     */
    public function getYearlyStatistics(int $stationUid = 0, int $maxYears = 0, bool $includeLongestOperation = false, bool $includeShortestOperation = false): array
    {
        $rows = $this->getEffectiveStatisticsRows($stationUid, $maxYears, $includeLongestOperation || $includeShortestOperation);
        return StatisticsService::yearly($rows, $maxYears, $includeLongestOperation, $includeShortestOperation);
    }

    /** Keep the preceding calendar year for comparison, never as a substitute for an empty year. */
    public function getStatisticsForYear(int $year, int $stationUid = 0, bool $longest = false, bool $shortest = false): array
    {
        if ($year < 1000 || $year > 9999) {
            return [];
        }
        $rows = $this->getEffectiveStatisticsRows($stationUid, 0, $longest || $shortest, $year);
        $statistics = StatisticsService::yearly($rows, 0, $longest, $shortest);
        return isset($statistics[$year]) ? [$year => $statistics[$year]] : [];
    }

    /**
     * Monatliche Einsatzzahlen für das Balkendiagramm (Mehrjahresvergleich).
     *
     * @return array{
     *   years:int[],
     *   monthNames:string[],
     *   monthCounts:array<int,array<int,int>>,
     *   maxCount:int,
     *   mobileRows:array<int,array{month:string,values:array<int,array{year:int,count:int,percent:float,color:string}>>>,
     *   svgBarChart:array
     * }
     */
    public function getMonthlyStatistics(int $stationUid = 0, int $maxYears = 0): array
    {
        $monthNames = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
        $yearColors = ['#3498db', '#e67e22', '#2ecc71', '#9b59b6', '#e74c3c', '#1abc9c', '#f39c12', '#34495e'];

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_rescuereports_domain_model_event');

        $platform = $queryBuilder->getConnection()->getDatabasePlatform();
        $yearSql = self::getYearSql('e.start', $platform);
        $monthSql = $this->getMonthSql('e.start', $platform);

        $queryBuilder
            ->addSelectLiteral(
                $yearSql . ' AS year',
                $monthSql . ' AS month',
                'COUNT(DISTINCT e.uid) AS cnt'
            )
            ->from('tx_rescuereports_domain_model_event', 'e')
            ->where(
                $this->storageConstraint($queryBuilder),
                $queryBuilder->expr()->eq('e.deleted', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('e.hidden', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->isNotNull('e.start')
            );

        if ($stationUid > 0) {
            $queryBuilder
                ->innerJoin('e', 'tx_rescuereports_event_station_mm', 'smm', 'e.uid = smm.uid_local')
                ->andWhere(
                    $queryBuilder->expr()->eq('smm.uid_foreign', $queryBuilder->createNamedParameter($stationUid, ParameterType::INTEGER))
                );
        }

        $rows = $queryBuilder
            // QueryBuilder quotes order/group arguments as identifiers. Use the
            // select aliases instead of the SQL functions (YEAR/EXTRACT/etc.).
            ->groupBy('year', 'month')
            ->orderBy('year', 'DESC')
            ->addOrderBy('month', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $raw = [];
        foreach ($rows as $row) {
            $year = (int)$row['year'];
            $month = (int)$row['month'];
            if (!isset($raw[$year])) {
                $raw[$year] = [];
            }
            $raw[$year][$month] = (int)$row['cnt'];
        }

        if ($maxYears > 0) {
            $raw = array_slice($raw, 0, $maxYears, true);
        }

        $years = array_keys($raw);
        $maxCnt = 0;
        foreach ($raw as $months) {
            if ($months) {
                $maxCnt = max($maxCnt, max($months));
            }
        }

        $mobileRows = [];
        for ($m = 1; $m <= 12; $m++) {
            $values = [];
            foreach ($years as $yi => $year) {
                $count = (int)($raw[$year][$m] ?? 0);
                $values[] = [
                    'year' => $year,
                    'count' => $count,
                    'percent' => $maxCnt > 0 ? round($count / $maxCnt * 100, 1) : 0.0,
                    'color' => $yearColors[$yi % count($yearColors)],
                ];
            }
            $mobileRows[] = [
                'month' => $monthNames[$m - 1],
                'values' => $values,
            ];
        }

        return [
            'years' => $years,
            'monthNames' => $monthNames,
            'monthCounts' => $raw,
            'maxCount' => $maxCnt,
            'mobileRows' => $mobileRows,
            'svgBarChart' => ChartBuilder::monthly($raw, $years, $maxCnt),
        ];
    }


    /**
     * Liefert alle Jahre (absteigend), in denen Einsätze vorhanden sind.
     * Optional gefiltert nach Ortsfeuerwehr.
     *
     * @return int[]
     */
    public function getAvailableYears(int $stationUid = 0): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_rescuereports_domain_model_event');

        return self::queryYears($queryBuilder, $this->storageConstraint($queryBuilder), $stationUid);
    }

    /** FlexForms have no frontend plugin context. Offer years across report folders. */
    public static function getPresetYears(): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_rescuereports_domain_model_event');

        return self::queryYears($queryBuilder, '1=1', 0);
    }

    private static function queryYears(QueryBuilder $queryBuilder, string $storage, int $stationUid): array
    {
        $platform = $queryBuilder->getConnection()->getDatabasePlatform();
        $yearSql = self::getYearSql('e.start', $platform);

        $queryBuilder
            ->addSelectLiteral($yearSql . ' AS year')
            ->from('tx_rescuereports_domain_model_event', 'e')
            ->where(
                $storage,
                $queryBuilder->expr()->eq('e.deleted', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('e.hidden', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->isNotNull('e.start')
            );

        if ($stationUid > 0) {
            $queryBuilder
                ->innerJoin('e', 'tx_rescuereports_event_station_mm', 'smm', 'e.uid = smm.uid_local')
                ->andWhere(
                    $queryBuilder->expr()->eq('smm.uid_foreign', $queryBuilder->createNamedParameter($stationUid, ParameterType::INTEGER))
                );
        }

        $rows = $queryBuilder
            ->groupBy('year')
            ->orderBy('year', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn(array $row): int => (int)$row['year'], $rows);
    }

    /**
     * Lädt die Rohdaten für die Statistik und liefert pro Einsatz genau einen Typ-Zweig:
     * bei aktivierter Stichworterhöhung den Escalation-Typ, sonst den normalen Alarmtyp.
     */
    private function getEffectiveStatisticsRows(
        int $stationUid,
        int $maxYears,
        bool $includeTitle,
        ?int $year = null
    ): iterable
    {
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_rescuereports_domain_model_event');

        $platform = $qb->getConnection()->getDatabasePlatform();
        $yearSql = self::getYearSql('e.start', $platform);

        // Match only visible relations in the JOIN so missing labels never remove a visible event.
        $qb->select(
            'e.uid',
            'e.start',
            'e.end',
            'e.enable_keyword_escalation',
            'type_t.uid AS type_uid',
            'type_t.title AS type_title',
            'type_cat.uid AS type_cat_uid',
            'type_cat.title AS type_cat_title',
            'type_cat.color AS type_cat_color',
            'keyword_t.uid AS keyword_uid',
            'keyword_t.title AS keyword_title',
            'keyword_cat.uid AS keyword_cat_uid',
            'keyword_cat.title AS keyword_cat_title',
            'keyword_cat.color AS keyword_cat_color'
        )
            ->addSelectLiteral(
                $yearSql . ' AS year',
                'CASE WHEN type_t.uid IS NULL THEN 1 ELSE 0 END AS type_missing',
                'CASE WHEN keyword_t.uid IS NULL THEN 1 ELSE 0 END AS keyword_missing'
            )
            ->from('tx_rescuereports_domain_model_event', 'e')
            ->leftJoin('e', 'tx_rescuereports_event_type_mm', 'tmm', 'e.uid = tmm.uid_local')
            ->leftJoin('tmm', 'tx_rescuereports_domain_model_type', 'type_t', 'tmm.uid_foreign = type_t.uid AND type_t.hidden = 0 AND type_t.deleted = 0')
            ->leftJoin('type_t', 'tx_rescuereports_domain_model_category', 'type_cat', 'type_t.category = type_cat.uid AND type_cat.hidden = 0 AND type_cat.deleted = 0')
            ->leftJoin('e', 'tx_rescuereports_event_keyword_escalation_mm', 'kmm', 'e.uid = kmm.uid_local')
            ->leftJoin('kmm', 'tx_rescuereports_domain_model_type', 'keyword_t', 'kmm.uid_foreign = keyword_t.uid AND keyword_t.hidden = 0 AND keyword_t.deleted = 0')
            ->leftJoin('keyword_t', 'tx_rescuereports_domain_model_category', 'keyword_cat', 'keyword_t.category = keyword_cat.uid AND keyword_cat.hidden = 0 AND keyword_cat.deleted = 0')
            ->where(
                $this->storageConstraint($qb),
                $qb->expr()->eq('e.deleted', $qb->createNamedParameter(0, ParameterType::INTEGER)),
                $qb->expr()->eq('e.hidden', $qb->createNamedParameter(0, ParameterType::INTEGER)),
                $qb->expr()->isNotNull('e.start')
            )
            ->orderBy('year', 'DESC')
            ->addOrderBy('e.uid', 'DESC')
            // The statistics count the first row of each event. Imports may assign several keywords,
            // so prefer the first visible one in stored order, as the incident list does.
            ->addOrderBy('type_missing', 'ASC')
            ->addOrderBy('tmm.sorting', 'ASC')
            ->addOrderBy('tmm.uid_foreign', 'ASC')
            ->addOrderBy('keyword_missing', 'ASC')
            ->addOrderBy('kmm.sorting', 'ASC')
            ->addOrderBy('kmm.uid_foreign', 'ASC');

        if ($includeTitle) {
            $qb->addSelect('e.title');
        }

        if ($stationUid > 0) {
            $qb->innerJoin('e', 'tx_rescuereports_event_station_mm', 'smm', 'e.uid = smm.uid_local')
                ->andWhere(
                    $qb->expr()->eq('smm.uid_foreign', $qb->createNamedParameter($stationUid, ParameterType::INTEGER))
                );
        }

        if ($year !== null) {
            // Filter on the datetime column itself so an index on start can be used.
            $from = max(1000, $year - 1) . '-01-01 00:00:00';
            $qb->andWhere($qb->expr()->gte('e.start', $qb->createNamedParameter($from)));
            if ($year < 9999) {
                $until = ($year + 1) . '-01-01 00:00:00';
                $qb->andWhere($qb->expr()->lt('e.start', $qb->createNamedParameter($until)));
            }
        } elseif ($maxYears > 0) {
            // Include the previous year for comparison even if it is not shown.
            $years = array_slice($this->getAvailableYears($stationUid), 0, $maxYears + 1);
            if ($years) {
                $qb->andWhere($qb->expr()->gte('e.start', $qb->createNamedParameter(min($years) . '-01-01 00:00:00')));
            }
        }
        return Database::rows($qb->executeQuery());
    }

    /**
     * @param int[] $stationUids
     * @return array{year:int,stations:array<int,array{count:int,durationSeconds:int,duration:string}>,totalDurationSeconds:int,totalDuration:string}
     */
    public function getStationYearOverview(array $stationUids, int $year): array
    {
        $stationUids = array_values(array_filter(
            array_map('intval', $stationUids),
            static function (int $stationUid): bool {
                return $stationUid > 0;
            }
        ));

        $stations = [];
        foreach ($stationUids as $stationUid) {
            $stations[$stationUid] = ['count' => 0, 'durationSeconds' => 0, 'duration' => '—'];
        }

        if ($stations === [] || $year <= 0) {
            return [
                'year' => $year,
                'stations' => $stations,
                'totalDurationSeconds' => 0,
                'totalDuration' => '—',
            ];
        }

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_rescuereports_domain_model_event');
        $yearStart = sprintf('%d-01-01 00:00:00', $year);
        $nextYearStart = sprintf('%d-01-01 00:00:00', $year + 1);

        $queryBuilder
            ->select('e.uid AS event_uid', 'e.start', 'e.end', 'smm.uid_foreign AS station_uid')
            ->from('tx_rescuereports_domain_model_event', 'e')
            ->innerJoin('e', 'tx_rescuereports_event_station_mm', 'smm', 'e.uid = smm.uid_local')
            ->where(
                $this->storageConstraint($queryBuilder),
                $queryBuilder->expr()->eq('e.deleted', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('e.hidden', $queryBuilder->createNamedParameter(0, ParameterType::INTEGER)),
                $queryBuilder->expr()->gte('e.start', $queryBuilder->createNamedParameter($yearStart)),
                $queryBuilder->expr()->lt('e.start', $queryBuilder->createNamedParameter($nextYearStart))
            );

        $stationConstraints = [];
        foreach ($stationUids as $stationUid) {
            $stationConstraints[] = $queryBuilder->expr()->eq(
                'smm.uid_foreign',
                $queryBuilder->createNamedParameter($stationUid, ParameterType::INTEGER)
            );
        }
        $queryBuilder->andWhere($queryBuilder->expr()->or(...$stationConstraints));

        $seenEvents = [];
        foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $row) {
            $stationUid = (int)($row['station_uid'] ?? 0);
            $eventUid = (int)($row['event_uid'] ?? 0);
            if ($stationUid <= 0 || $eventUid <= 0 || !isset($stations[$stationUid]) || isset($seenEvents[$stationUid][$eventUid])) {
                continue;
            }

            $seenEvents[$stationUid][$eventUid] = true;
            $stations[$stationUid]['count']++;
            $durationSeconds = EventDuration::seconds($row['start'] ?? null, $row['end'] ?? null);
            if ($durationSeconds !== null) {
                $stations[$stationUid]['durationSeconds'] += $durationSeconds;
            }
        }

        $totalDurationSeconds = 0;
        foreach ($stations as &$station) {
            $station['duration'] = EventDuration::format($station['durationSeconds']);
            $totalDurationSeconds += $station['durationSeconds'];
        }
        unset($station);

        return [
            'year' => $year,
            'stations' => $stations,
            'totalDurationSeconds' => $totalDurationSeconds,
            'totalDuration' => EventDuration::format($totalDurationSeconds),
        ];
    }
}
