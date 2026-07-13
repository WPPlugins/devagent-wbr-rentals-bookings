<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

spl_autoload_register(
    static function (string $class): void {
        $prefix = 'Devawbrentbk\\RentalsBookings\\';

        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }

        $relative_class = substr($class, strlen($prefix));
        if ($relative_class === false || $relative_class === '') {
            return;
        }

        $relative_path = str_replace('\\', '/', $relative_class);
        $segments      = array_map(
            static function (string $segment): string {
                $segment = preg_replace('/(?<!^)[A-Z]/', '_$0', $segment);
                return strtolower((string) $segment);
            },
            explode('/', $relative_path)
        );

        $file = dirname(__DIR__) . '/src/' . implode('/', $segments) . '.php';

        if (file_exists($file)) {
            require_once $file;
        }
    }
);
