<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** POST values are not part of the TYPO3 page cache identifier. Decide before lookup. */
final class ListFilterCache implements MiddlewareInterface
{
    private const PLUGIN = 'tx_rescuereports_eventlist';
    private const FILTERS = ['searchWord', 'dateFrom', 'dateTo', 'year', 'station'];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->hasFilters($request)) {
            $reason = 'rescue_reports: dynamic filter request';
            $instruction = $request->getAttribute('frontend.cache.instruction');
            if ($instruction !== null) {
                $instruction->disableCache($reason);
            } else {
                // TYPO3 11/12. The internal flag also works when public no_cache is disabled.
                $request->getAttribute('frontend.controller')->set_no_cache($reason, true);
            }
        }
        return $handler->handle($request);
    }

    private function hasFilters(ServerRequestInterface $request): bool
    {
        $body = $request->getParsedBody();
        if ($request->getMethod() === 'POST' && is_array($body) && isset($body[self::PLUGIN])) {
            return true;
        }
        $values = $request->getQueryParams()[self::PLUGIN] ?? null;
        if (!is_array($values)) {
            return false;
        }
        // Detail links carry the selected station, mostly 0. It is part of the cache identifier and no list filter.
        $filters = ($values['action'] ?? '') === 'show' ? array_diff(self::FILTERS, ['station']) : self::FILTERS;
        return array_intersect($filters, array_keys($values)) !== [];
    }
}
