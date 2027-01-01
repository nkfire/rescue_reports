<?php
declare(strict_types=1);

// php Tests/FrontendOutput.php /path/to/typo3_src
namespace nkfire\RescueReports\Tests;

use nkfire\RescueReports\Domain\Model\Event;
use nkfire\RescueReports\Controller\EventController;
use nkfire\RescueReports\Domain\Repository\EventRepository;
use nkfire\RescueReports\Domain\Repository\StationRepository;
use nkfire\RescueReports\PageTitle\EventPageTitleProvider;
use nkfire\RescueReports\Service\EventNumberService;
use nkfire\RescueReports\Service\StatisticsViewData;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3Fluid\Fluid\View\TemplateView;

if (PHP_SAPI !== 'cli' || defined('TYPO3')) {
    exit;
}
if (!isset($argv[1]) || !is_file($argv[1] . '/vendor/autoload.php')) {
    fwrite(STDERR, "Pass the TYPO3 installation root with vendor/autoload.php\n");
    exit(1);
}
$loader = require $argv[1] . '/vendor/autoload.php';
$loader->setPsr4('nkfire\\RescueReports\\', dirname(__DIR__) . '/Classes/');

// Keep Fluid escaping and conditions real. Routing and date formatting require a site.
function renderOutput(string $source, array $variables): string
{
    $source = preg_replace('/\{f:uri\.(page|action)\(.*?\)\}/', 'https://example.org/report', $source);
    $source = preg_replace('~<f:format.date .*?</f:format.date>~', 'Fri, 01 Jan 2027 10:00:00 +0100', $source);
    $view = new TemplateView();
    $view->getRenderingContext()->getTemplatePaths()->setTemplateSource($source);
    $view->assignMultiple($variables);
    return (string)$view->render();
}

$base = dirname(__DIR__) . '/Resources/Private/';
$event = new Event();
$event->setTitle('Hilfe & Rettung "Öl" <Test>');
$event->setDescription('<p>Äußere Hilfe &amp; Rettung</p> Text ]]> Ende');
$rss = file_get_contents($base . 'Templates/Event/Rss.html');
foreach ([0, 7] as $page) {
    $output = renderOutput($rss, ['events' => [$event], 'detailPageUid' => $page, 'feedTitle' => 'A & B']);
    $xml = new \DOMDocument();
    if (!$xml->loadXML($output, LIBXML_NONET)
        || $xml->getElementsByTagName('item')->length !== 1
        || $xml->getElementsByTagName('title')->item(1)->textContent !== $event->getTitle()
        || $xml->getElementsByTagName('description')->item(1)->textContent !== $event->getDescription()) {
        throw new \RuntimeException('RSS did not preserve the report');
    }
}

foreach (['', 'Legacy11/'] as $variant) {
    $list = file_get_contents($base . $variant . 'Partials/Map/EventList.html');
    $show = file_get_contents($base . $variant . 'Templates/Event/Show.html');
    if (!preg_match('~<f:if condition="\{event.mapVisible\}">.*?</f:if>~s', $show, $match)) {
        throw new \RuntimeException('Missing detail map condition');
    }
    foreach ([
        [51.6, 12.1, false, true], [51.6, 12.1, true, false],
        [null, 12.1, false, false], [51.6, null, false, false],
        [91, 12, false, false], [51, -181, false, false],
        [0, 0, false, false], [0, -12, false, true], [-51, 0, false, true],
    ] as [$lat, $lon, $disabled, $visible]) {
        $event->setLatitude($lat);
        $event->setLongitude($lon);
        $event->setDisableDetail($disabled);
        $variables = ['events' => [$event], 'event' => $event, 'settings' => ['mapZoom' => 11, 'mapHeight' => 400]];
        foreach ([$list, $match[0]] as $template) {
            $html = renderOutput($template, $variables);
            if (str_contains($html, 'data-lat=') !== $visible || str_contains($html, 'data-lon=') !== $visible
                || str_contains($html, '<Test>') || str_contains($html, 'data-title=') !== $visible) {
                throw new \RuntimeException('Unexpected map output ' . $html);
            }
        }
    }
}
echo "RSS and map output OK\n";

// Simulate the site's 404 handler and the result of a storage-scoped repository lookup.
final class SiteErrorDouble
{
    public function pageNotFoundAction(\Psr\Http\Message\ServerRequestInterface $request, string $message): Response
    {
        return new Response('php://temp', 404);
    }
}
class_alias(SiteErrorDouble::class, \TYPO3\CMS\Frontend\Controller\ErrorController::class);
$repository = new class extends EventRepository {
    public ?Event $result = null;
    public function __construct() {}
    public function findByUid($uid)
    {
        if ($uid !== 42) {
            throw new \RuntimeException('Expected lookup by requested UID');
        }
        return $this->result;
    }
};
// Exercise both the cached four-argument factory and the current DI signature.
$stations = (new \ReflectionClass(StationRepository::class))->newInstanceWithoutConstructor();
$args = [$repository, $stations, new EventNumberService($repository), new EventPageTitleProvider()];
$controller = GeneralUtility::makeInstance(EventController::class, ...$args);
$service = new \ReflectionProperty(EventController::class, 'statisticsViewData');
if (!$service->getValue($controller) instanceof StatisticsViewData) {
    throw new \RuntimeException('Missing statistics service after upgrade');
}
$injected = new StatisticsViewData($repository, $stations);
$current = GeneralUtility::makeInstance(EventController::class, ...[...$args, $injected]);
if ($service->getValue($current) !== $injected) {
    throw new \RuntimeException('Injected statistics service was not used');
}
echo "Controller upgrade and injection OK\n";
$request = new Request((new ServerRequest())->withAttribute('extbase', new ExtbaseRequestParameters()));
(new \ReflectionProperty($controller, 'request'))->setValue($controller, $request);
$requested = new Event();
$requested->_setProperty('uid', 42);
$blocked = new Event();
$blocked->setDisableDetail(true);
foreach ([null, $blocked] as $result) {
    $repository->result = $result;
    try {
        $controller->showAction($requested);
        throw new \RuntimeException('Expected detail request to stop before rendering');
    } catch (PropagateResponseException $exception) {
        if ($exception->getResponse()->getStatusCode() !== 404) {
            throw $exception;
        }
    }
}
echo "Detail visibility OK\n";
