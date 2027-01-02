<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Service;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheTag;

/** DataHandler flushes table tags even when records live outside the plugin page. */
final class PageCache
{
    private const TAGS = [
        'tx_rescuereports_domain_model_event',
        'tx_rescuereports_domain_model_type',
        'tx_rescuereports_domain_model_category',
        'tx_rescuereports_domain_model_station',
        'tx_rescuereports_domain_model_brigade',
        'tx_rescuereports_domain_model_vehicle',
        'tx_rescuereports_domain_model_car',
        'tx_rescuereports_domain_model_organisation',
        'tx_rescuereports_domain_model_image',
    ];

    public static function register(ServerRequestInterface $request): void
    {
        $now = new \DateTimeImmutable();
        $remaining = $now->modify('first day of January next year')->setTime(0, 0)->getTimestamp() - $now->getTimestamp();
        $collector = $request->getAttribute('frontend.cache.collector');
        if ($collector !== null) {
            $collector->addCacheTags(...array_map(static fn(string $tag) => new CacheTag($tag, $remaining), self::TAGS));
            return;
        }

        $controller = $request->getAttribute('frontend.controller');
        if ($controller === null) {
            return;
        }
        $controller->addCacheTags(self::TAGS);
        // TYPO3 11/12 use the page timeout before the TypoScript default.
        $pageTimeout = (int)($controller->page['cache_timeout'] ?? 0);
        $configured = (int)($controller->config['config']['cache_period'] ?? 0);
        if ($pageTimeout > $remaining) {
            $controller->page['cache_timeout'] = $remaining;
        } elseif ($pageTimeout === 0 && $remaining < ($configured > 0 ? $configured : 86400)) {
            $controller->set_cache_timeout_default($remaining);
        }
    }
}
