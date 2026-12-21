<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;

// Resolve the database before filesystems, cache and view paths are configured.
return static function (Application $app): void {
    $app->afterBootstrapping(LoadEnvironmentVariables::class, static function (Application $app): void {
        $url = (string) env('DB_URL');
        $database = trim((string) parse_url($url, PHP_URL_PATH), '/') ?: env('DB_DATABASE');
        if ($database !== 'elcomware_freshcheck') {
            return;
        }

        if ($app->configurationIsCached()) {
            throw new RuntimeException('Use uncached configuration for freshcheck to isolate its storage.');
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $options);
        $schema = $options['search_path'] ?? 'public';
        if (! is_string($schema) || ! preg_match('/^[a-zA-Z0-9_]+$/D', $schema)) {
            throw new RuntimeException('Freshcheck requires one named schema.');
        }

        $root = $app->basePath('storage/app/freshcheck/schemas/'.$schema);
        foreach (['app/private', 'app/public', 'logs', 'framework/views', 'framework/sessions', 'framework/cache/data'] as $folder) {
            $path = $root.'/'.$folder;
            if (! is_dir($path) && ! @mkdir($path, 0755, true) && ! is_dir($path)) {
                throw new RuntimeException('Could not create isolated freshcheck storage.');
            }
        }
        $app->useStoragePath($root);
        // A QA config:cache must never replace the development app's cached paths.
        $_ENV['APP_CONFIG_CACHE'] = $_SERVER['APP_CONFIG_CACHE'] = $root.'/framework/cache/config.php';
        $_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
        $_ENV['SESSION_DRIVER'] = $_SERVER['SESSION_DRIVER'] = 'file';
    });
};
