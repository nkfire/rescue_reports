<?php
declare(strict_types=1);

use nkfire\RescueReports\Middleware\ListFilterCache;
use TYPO3\CMS\Core\Information\Typo3Version;

return [
    'frontend' => [
        'nkfire/rescue-reports/list-filter-cache' => [
            'target' => ListFilterCache::class,
            'after' => [(new Typo3Version())->getMajorVersion() >= 14
                ? 'typo3/cms-frontend/page-argument-validator'
                : 'typo3/cms-frontend/tsfe'],
            'before' => ['typo3/cms-frontend/prepare-tsfe-rendering'],
        ],
    ],
];
