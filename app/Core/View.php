<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

final class View
{
    private static string $dir = '';
    private static string $basePath = '';

    public static function configure(string $dir, string $basePath = ''): void
    {
        self::$dir = rtrim($dir, '/\\');
        self::$basePath = rtrim($basePath, '/');
    }

    public static function url(string $path = '/'): string
    {
        return self::$basePath . '/' . ltrim($path, '/');
    }

    /** @param array<string,mixed> $data */
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = self::capture($template, $data);

        return $layout === null ? $content : self::capture($layout, ['content' => $content] + $data);
    }

    /** @param array<string,mixed> $data */
    private static function capture(string $template, array $data): string
    {
        $__file = self::$dir . '/' . $template . '.php';
        if (!is_file($__file)) {
            throw new RuntimeException("View não encontrada: {$template}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
