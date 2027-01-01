<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Tests;

use Doctrine\DBAL\DriverManager;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\SchemaCollection;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

if (PHP_SAPI !== 'cli' || defined('TYPO3')) {
    exit;
}
if (!isset($argv[1]) || !is_file($argv[1] . '/vendor/autoload.php')) {
    fwrite(STDERR, "Pass the TYPO3 installation root with vendor/autoload.php\n");
    exit(1);
}
$loader = require $argv[1] . '/vendor/autoload.php';
$loader->setPsr4('nkfire\\RescueReports\\', dirname(__DIR__) . '/Classes/');
$GLOBALS['EXEC_TIME'] = time();
$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default'] = ['driver' => 'pdo_sqlite', 'memory' => true];
$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping'] = [];
$db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => Connection::class]);
(new \ReflectionProperty(ConnectionPool::class, 'connections'))->setValue(null, ['Default' => $db]);

// Stand in for the schema service normally built by the TYPO3 14 container.
if ((new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion() === 14) {
    $factory = (new \ReflectionClass(TcaSchemaFactory::class))->newInstanceWithoutConstructor();
    (new \ReflectionProperty(TcaSchemaFactory::class, 'schemata'))->setValue($factory, new SchemaCollection([]));
    // Query restrictions request fresh instances. Reserve enough for the comparison matrix.
    for ($i = 0; $i < 500; ++$i) {
        GeneralUtility::addInstance(TcaSchemaFactory::class, $factory);
    }
}
