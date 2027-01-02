<?php
declare(strict_types=1);

// Run in a separate process, without a CMS bootstrap.
namespace nkfire\RescueReports\Tests;

if (PHP_SAPI !== 'cli' || defined('TYPO3')) {
    exit;
}
define('TYPO3', true);
chdir(dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    $prefix = 'nkfire\\RescueReports\\';
    if (str_starts_with($class, $prefix)) {
        require 'Classes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

final class VersionDouble
{
    public static int $major;

    public function getMajorVersion(): int
    {
        return self::$major;
    }
}

class ProviderDouble
{
    protected array $expressionLanguageVariables = [];

    public function getExpressionLanguageVariables(): array
    {
        return $this->expressionLanguageVariables;
    }
}

final class SchemaDouble
{
    public string $sql = '';

    public function addSqlData(string $sql): void
    {
        $this->sql .= $sql;
    }
}

final class RegistrationDouble
{
    public const PLUGIN_TYPE_CONTENT_ELEMENT = 'CType';
    public static array $calls = [];

    public static function __callStatic(string $name, array $args): mixed
    {
        self::$calls[$name][] = $args;
        return match ($name) {
            'registerPlugin' => strtolower($args[0] . '_' . $args[1]),
            'getFileFieldTCAConfig' => ['type' => 'inline'],
            default => null,
        };
    }
}

class_alias(VersionDouble::class, \TYPO3\CMS\Core\Information\Typo3Version::class);
class_alias(ProviderDouble::class, \TYPO3\CMS\Core\ExpressionLanguage\AbstractProvider::class);
class_alias(SchemaDouble::class, \TYPO3\CMS\Core\Database\Event\AlterTableDefinitionStatementsEvent::class);
class_alias(RegistrationDouble::class, \TYPO3\CMS\Extbase\Utility\ExtensionUtility::class);
class_alias(RegistrationDouble::class, \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::class);

function verify(bool $condition, string $test): void
{
    if (!$condition) {
        throw new \RuntimeException('TYPO3 ' . VersionDouble::$major . ' ' . $test);
    }
}

foreach ([11, 12, 13, 14] as $version) {
    VersionDouble::$major = $version;
    $legacy = $version === 11;
    RegistrationDouble::$calls = [];
    $GLOBALS['TYPO3_CONF_VARS'] = ['GFX' => ['imagefile_ext' => 'jpg,png']];
    $GLOBALS['TCA'] = [];
    require 'ext_localconf.php';
    require 'ext_tables.php';
    foreach (glob('Configuration/TCA/*.php') as $path) {
        $GLOBALS['TCA'][basename($path, '.php')] = require $path;
    }
    foreach (glob('Configuration/TCA/Overrides/*.php') as $path) {
        require $path;
    }
    $calls = RegistrationDouble::$calls;
    verify(count($calls['configurePlugin']) === 5 && count($calls['registerPlugin']) === 5, 'plugins');
    foreach ($calls['configurePlugin'] as $args) {
        $actions = array_values($args[2]);
        verify(count($actions) === 1 && is_string($actions[0]), 'controller actions');
        verify(array_values($args[3]) === ($args[1] === 'Statistics' ? ['statistics'] : []), 'plugin caching');
        verify(($args[4] ?? 'list_type') === ($legacy ? 'list_type' : 'CType'), 'plugin type');
    }
    $forms = $version === 14 ? array_column($calls['registerPlugin'], 'flexForm')
        : array_column($calls['addPiFlexFormValue'], 1);
    verify(count(array_unique($forms)) === 5, 'FlexForm count');
    foreach ($forms as $form) {
        verify(str_contains($form, 'Legacy11/') === $legacy, 'FlexForm version');
        verify(is_file(str_replace('FILE:EXT:rescue_reports/', '', $form)), 'FlexForm file');
    }
    $station = \nkfire\RescueReports\Compatibility\Core::selectItem('Zörbig', 7);
    verify($station === ($legacy ? ['Zörbig', 7] : ['label' => 'Zörbig', 'value' => 7]), 'station options');
    $year = \nkfire\RescueReports\Compatibility\Core::selectItem('2026', '2026');
    verify($year === ($legacy ? ['2026', '2026'] : ['label' => '2026', 'value' => '2026']), 'year options');
    $preset = $GLOBALS['TYPO3_CONF_VARS']['RTE']['Presets']['rescue_reports'];
    verify(str_contains($preset, 'Legacy11/') === $legacy, 'RTE');
    verify(isset($GLOBALS['TCA']['tx_rescuereports_domain_model_image']) === $legacy, 'image table');
    verify(isset($GLOBALS['TCA']['sys_file_reference']['columns']['tx_rescuereports_credit']) === !$legacy, 'credit');
    $conditions = require 'Configuration/ExpressionLanguage.php';
    $provider = new $conditions['typoscript'][0]();
    verify($provider->getExpressionLanguageVariables()['rescueReportsV11'] === $legacy, 'TypoScript');
    $event = new SchemaDouble();
    (new \nkfire\RescueReports\Compatibility\Schema())($event);
    verify(str_contains($event->sql, 'tx_rescuereports_domain_model_image') === $legacy, 'schema');
    verify(str_contains($event->sql, 'tx_rescuereports_credit') === !$legacy, 'credit schema');
    echo "Simulated TYPO3 $version configuration OK\n";
}
