<?php
declare(strict_types=1);

// php Tests/PageCache.php /path/to/typo3_src
namespace nkfire\RescueReports\Tests;

use nkfire\RescueReports\Middleware\ListFilterCache;
use nkfire\RescueReports\Service\PageCache;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Service\DependencyOrderingService;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\CMS\Frontend\Controller\TypoScriptFrontendController;

if (PHP_SAPI !== 'cli' || defined('TYPO3')) {
    exit;
}
if (!isset($argv[1]) || !is_file($argv[1] . '/vendor/autoload.php')) {
    fwrite(STDERR, "Pass the TYPO3 installation root with vendor/autoload.php\n");
    exit(1);
}
$loader = require $argv[1] . '/vendor/autoload.php';
$loader->setPsr4('nkfire\\RescueReports\\', dirname(__DIR__) . '/Classes/');
$major = (new Typo3Version())->getMajorVersion();
$core = require $argv[1] . '/typo3/sysext/frontend/Configuration/RequestMiddlewares.php';
$extension = require dirname(__DIR__) . '/Configuration/RequestMiddlewares.php';
$order = array_keys((new DependencyOrderingService())->orderByDependencies($core['frontend'] + $extension['frontend']));
$before = array_search('typo3/cms-frontend/' . ($major >= 14 ? 'page-argument-validator' : 'tsfe'), $order, true);
$middleware = array_search('nkfire/rescue-reports/list-filter-cache', $order, true);
$lookup = array_search('typo3/cms-frontend/prepare-tsfe-rendering', $order, true);
if (!is_int($before) || !is_int($middleware) || !is_int($lookup) || !($before < $middleware && $middleware < $lookup)) {
    throw new \RuntimeException('Incorrect page cache middleware order');
}

$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $allowed = $request->getAttribute('frontend.cache.instruction')?->isCachingAllowed()
            ?? !$request->getAttribute('frontend.controller')->no_cache;
        PageCache::register($request);
        return new Response('php://temp', $allowed ? 200 : 202);
    }
};
$GLOBALS['TYPO3_CONF_VARS']['FE']['disableNoCacheParameter'] = true;
$key = 'tx_rescuereports_eventlist';
foreach ([
    ['GET', [], true],
    ['GET', [$key => ['action' => 'show', 'event' => 17]], true],
    ['GET', [$key => ['action' => 'show', 'event' => 17, 'station' => '0']], true],
    ['GET', [$key => ['action' => 'show', 'event' => 17, 'station' => '3']], true],
    ['GET', [$key => ['action' => 'show', 'event' => 17, 'year' => '2025']], false],
    ['GET', [$key => ['action' => 'list', 'station' => '3']], false],
    ['POST', [$key => ['action' => 'show', 'station' => '3']], false],
    ['GET', [$key => ['station' => '0']], false],
    ['GET', [$key => ['searchWord' => 'Test']], false],
    ['POST', [$key => ['year' => '2025']], false],
    ['POST', [$key => ['dateFrom' => '2026-01-01']], false],
    ['POST', ['tx_rescuereports_statistics' => ['station' => 3]], true],
    ['POST', ['other_form' => ['year' => '2025']], true],
] as [$method, $parameters, $cacheable]) {
    $request = (new ServerRequest())->withMethod($method);
    $request = $method === 'POST' ? $request->withParsedBody($parameters) : $request->withQueryParams($parameters);
    if ($major >= 13) {
        $collector = new CacheDataCollector();
        $request = $request->withAttribute('frontend.cache.instruction', new CacheInstruction())
            ->withAttribute('frontend.cache.collector', $collector);
    } else {
        $frontend = (new \ReflectionClass(TypoScriptFrontendController::class))->newInstanceWithoutConstructor();
        $frontend->setLogger(new \Psr\Log\NullLogger());
        $frontend->page = ['cache_timeout' => 366 * 86400 + 1];
        $request = $request->withAttribute('frontend.controller', $frontend);
    }
    $response = (new ListFilterCache())->process($request, $handler);
    if (($response->getStatusCode() === 200) !== $cacheable) {
        throw new \RuntimeException('Unexpected caching for ' . json_encode($parameters));
    }
    $tags = $major >= 13 ? array_column($collector->getCacheTags(), 'name') : $frontend->getPageCacheTags();
    foreach (['event', 'station', 'brigade', 'type', 'category'] as $model) {
        if (!in_array('tx_rescuereports_domain_model_' . $model, $tags, true)) {
            throw new \RuntimeException('Missing cache tag for ' . $model);
        }
    }
    $lifetime = $major >= 13 ? $collector->resolveLifetime() : $frontend->page['cache_timeout'];
    if ($lifetime < 1 || $lifetime > 366 * 86400) {
        throw new \RuntimeException('Invalid cache lifetime');
    }
}
echo "TYPO3 $major page cache OK\n";
