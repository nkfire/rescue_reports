<?php

declare(strict_types=1);

// TYPO3 lädt diese Datei vor Services.yaml und nur beim Neuaufbau des Containers, also nach dem Leeren der Caches.
(static function (): void {
    // Nach einem Austausch des Ordners kann der OPcache noch Dateien der vorherigen Version liefern.
    if (function_exists('opcache_invalidate')) {
        $files = new \RegexIterator(
            new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(dirname(__DIR__), \FilesystemIterator::SKIP_DOTS)
            ),
            '/\.php$/'
        );
        foreach ($files as $file) {
            @opcache_invalidate($file->getPathname(), true);
        }
        foreach (['psr4', 'classmap', 'classaliasmap'] as $name) {
            @opcache_invalidate(
                \TYPO3\CMS\Core\Core\Environment::getLegacyConfigPath() . '/autoload/autoload_' . $name . '.php',
                true
            );
        }
    }

    // Die Klassen müssen auch bei altem Autoload auffindbar sein.
    require_once dirname(__DIR__) . '/Resources/Private/Php/ClassLoading.php';
})();

return static function (): void {
};
