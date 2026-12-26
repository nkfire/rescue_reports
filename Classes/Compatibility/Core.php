<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Compatibility;

use TYPO3\CMS\Core\Information\Typo3Version;

final class Core
{
    public static function isV11(): bool
    {
        return (new Typo3Version())->getMajorVersion() === 11;
    }
}
