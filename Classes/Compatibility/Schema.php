<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Compatibility;

use TYPO3\CMS\Core\Database\Event\AlterTableDefinitionStatementsEvent;

final class Schema
{
    public function __invoke(AlterTableDefinitionStatementsEvent $event): void
    {
        $file = Core::isV11() ? 'Legacy11/extra.sql' : 'credit.sql';
        $sql = file_get_contents(dirname(__DIR__, 2) . '/Configuration/' . $file);
        if ($sql === false) {
            throw new \RuntimeException('Missing rescue_reports schema ' . $file);
        }
        $event->addSqlData($sql);
    }
}
