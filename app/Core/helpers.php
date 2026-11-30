<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\View;

if (!function_exists('e')) {
    /** Escapa para HTML. Use em toda saída de dado nas views. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        return View::url($path);
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return View::url('/assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
    }
}
