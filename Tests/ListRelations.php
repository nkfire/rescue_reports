<?php
declare(strict_types=1);

// php Tests/ListRelations.php /path/to/typo3-installation
namespace nkfire\RescueReports\Tests;

use nkfire\RescueReports\Domain\Model\Event;
use nkfire\RescueReports\Domain\Model\Station;
use nkfire\RescueReports\Domain\Model\Type;
use nkfire\RescueReports\Domain\Repository\EventRepository;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Reflection\ClassSchema;

require __DIR__ . '/DatabaseBootstrap.php';

function verifyList(bool $ok, string $test): void
{
    if (!$ok) {
        throw new \RuntimeException($test);
    }
}

// Each TYPO3 version has to recognize the relations as lazy, but never as transient.
foreach ([
    Event::class => ['vehicles', 'stations', 'images', 'types', 'keywordEscalation'],
    Station::class => ['vehicles'],
] as $class => $names) {
    $schema = new ClassSchema($class);
    foreach ($names as $name) {
        $property = $schema->getProperty($name);
        verifyList($property->isLazy() && !$property->isTransient(), "Lazy $class::$name");
    }
}

foreach (['station', 'type', 'keyword_escalation'] as $name) {
    $db->executeStatement("CREATE TABLE tx_rescuereports_event_{$name}_mm (uid_local INTEGER, uid_foreign INTEGER, sorting INTEGER)");
}
$db->executeStatement('INSERT INTO tx_rescuereports_event_station_mm VALUES (1, 11, 2), (1, 12, 1), (2, 11, 1), (2, 99, 2), (3, 12, 1)');
$db->executeStatement('INSERT INTO tx_rescuereports_event_type_mm VALUES (1, 21, 1), (2, 22, 1), (3, 99, 1)');
$db->executeStatement('INSERT INTO tx_rescuereports_event_keyword_escalation_mm VALUES (2, 21, 1)');

$entity = static function (string $class, int $uid, int $language = 0): object {
    $object = new $class();
    $object->_setProperty('uid', $uid);
    $object->_setProperty('_languageUid', $language);
    return $object;
};
$records = [
    Station::class => [11 => $entity(Station::class, 11), 12 => $entity(Station::class, 12)],
    Type::class => [21 => $entity(Type::class, 21), 22 => $entity(Type::class, 22)],
];
$repository = new class ($records) extends EventRepository {
    public array $calls = [];
    public function __construct(private readonly array $records) {}
    protected function findRelated(string $class, array $uids): iterable
    {
        $this->calls[] = $class;
        // UID 99 stands for a hidden record and is not returned.
        return array_reverse(array_intersect_key($this->records[$class], array_flip($uids)));
    }
};
$context = new Context();
$context->setAspect('workspace', new WorkspaceAspect(0));
$context->setAspect('language', new LanguageAspect(0));
GeneralUtility::setSingletonInstance(Context::class, $context);
$uids = static function (iterable $storage): array {
    $result = [];
    foreach ($storage as $object) {
        $result[] = $object->getUid();
    }
    return $result;
};

$events = [$entity(Event::class, 1), $entity(Event::class, 2), $entity(Event::class, 3), $entity(Event::class, 4), $entity(Event::class, 1, 1)];
$repository->preloadRelations($events);
verifyList($repository->calls === [Station::class, Type::class], 'One query per related model');
verifyList($uids($events[0]->getStations()) === [12, 11], 'Backend order');
verifyList($uids($events[1]->getStations()) === [11], 'Hidden station');
verifyList($uids($events[2]->getTypes()) === [], 'Hidden type');
verifyList($uids($events[1]->getKeywordEscalation()) === [21] && $uids($events[1]->getTypes()) === [22], 'Keyword escalation');
verifyList($uids($events[3]->getStations()) === [], 'Event without relations');
verifyList($events[1]->getStations()->contains($records[Station::class][11]), 'Shared object');
verifyList(!$events[0]->_isDirty(), 'Clean event');
verifyList($uids($events[4]->getStations()) === [], 'Translated event keeps regular loading');

foreach ([['language', new LanguageAspect(1)], ['workspace', new WorkspaceAspect(1)]] as [$name, $aspect]) {
    $repository->calls = [];
    $other = clone $context;
    $other->setAspect($name, $aspect);
    GeneralUtility::setSingletonInstance(Context::class, $other);
    $repository->preloadRelations([$entity(Event::class, 1), $entity(Event::class, 2)]);
    verifyList($repository->calls === [], "Regular loading for $name");
}
echo "List relations OK\n";
