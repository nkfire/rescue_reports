<?php
declare(strict_types=1);

// php Tests/Snippets.php /path/to/typo3_src
namespace nkfire\RescueReports\Tests;

use nkfire\RescueReports\Controller\Backend\SnippetAjaxController;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

require __DIR__ . '/DatabaseBootstrap.php';

final class FolderDouble
{
    public static array $calls = [];

    public static function getRecord(string $table, int $uid): ?array
    {
        self::$calls[] = $uid;
        return $table === 'pages' && in_array($uid, [5, 6], true) ? ['uid' => $uid] : null;
    }
}
class_alias(FolderDouble::class, \TYPO3\CMS\Backend\Utility\BackendUtility::class);
class EditorDouble extends BackendUserAuthentication
{
    public bool $admin = false;
    public bool $read = false;
    public function __construct() {}
    public function isAdmin(): bool { return $this->admin; }
    public function check($type, $value): bool
    {
        return $this->read && $type === 'tables_select' && $value === 'tx_rescuereports_domain_model_snippet';
    }
    public function doesUserHaveAccess($row, $perms, bool $useDeleteClause = true): bool
    {
        return $perms === Permission::PAGE_SHOW && ($this->admin || $row['uid'] === 5);
    }
}

$db->executeStatement('CREATE TABLE tx_rescuereports_domain_model_snippet (
    uid INTEGER PRIMARY KEY, pid int, sorting int, hidden int, deleted int, title text, category text, content text)');
$db->executeStatement("INSERT INTO tx_rescuereports_domain_model_snippet VALUES
    (1,5,20,0,0,'A','','<strong>Hilfe</strong>'),
    (2,5,10,0,0,'B','','<p unsupportedattribute=example>Feuer</p>'),
    (3,6,30,0,0,'C','','other folder'),
    (4,5,40,1,0,'D','','hidden'),
    (5,5,50,0,1,'E','','deleted'),
    (6,0,60,0,0,'F','','root'),
    (7,9,70,0,0,'G','','missing folder')");

$controller = new SnippetAjaxController();
$request = new ServerRequest();
$load = static function (int $status, array $expected) use ($controller, $request): array {
    $response = $controller->listAction($request);
    $items = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    if ($response->getStatusCode() !== $status || array_column($items, 'title') !== $expected) {
        throw new \RuntimeException('Unexpected snippet selection ' . json_encode($items));
    }
    return $items;
};
unset($GLOBALS['BE_USER']);
$load(403, []);
$user = $GLOBALS['BE_USER'] = new EditorDouble();
$load(403, []);
$user->read = true;
$items = $load(200, ['B', 'A']);
if (count(FolderDouble::$calls) !== 3 || $items[1]['html'] !== '<strong>Hilfe</strong>'
    || !str_contains($items[0]['html'], 'Feuer') || str_contains($items[0]['html'], 'unsupportedattribute')) {
    throw new \RuntimeException('Check page lookup count and sanitized markup ' . json_encode($items));
}
$user->admin = true;
$load(200, ['B', 'A', 'C', 'F']);
echo "Snippet permissions and formatting OK\n";
