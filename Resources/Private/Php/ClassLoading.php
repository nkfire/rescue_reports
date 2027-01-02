<?php

declare(strict_types=1);

// Ohne Composer kann nach dem Austausch des Extension-Ordners noch eine alte Autoload-Datei gelten,
// auf der Platte oder im OPcache. Beim Umstieg von rescue_reports_v11 fehlt darin der Namespace
// nkfire\RescueReports. TYPO3 bricht dann ab, auch beim Leeren der Caches im Install Tool.
(static function (): void {
    // Ein älterer 1.4.0-Autoloader kennt Core bereits, aber noch nicht alle Dienste.
    if (class_exists(\nkfire\RescueReports\Compatibility\Core::class)
        && class_exists(\nkfire\RescueReports\Service\StatisticsViewData::class)
        && class_exists(\nkfire\RescueReports\Service\PageCache::class)
    ) {
        return;
    }

    $classes = dirname(__DIR__, 3) . '/Classes/';
    spl_autoload_register(static function (string $class) use ($classes): void {
        $prefix = 'nkfire\\RescueReports\\';
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }
        $file = $classes . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
})();
