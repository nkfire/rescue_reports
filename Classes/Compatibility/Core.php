<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Compatibility;

use TYPO3\CMS\Core\Information\Typo3Version;

final class Core
{
    /** FormEngine in TYPO3 11 reads the label and value at numeric offsets. */
    public static function selectItem(string $label, int|string $value): array
    {
        return self::isV11() ? [$label, $value] : ['label' => $label, 'value' => $value];
    }

    public static function isV11(): bool
    {
        return (new Typo3Version())->getMajorVersion() === 11;
    }
}
