<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    /** @param array<string, mixed> $data */
    public static function render(string $view, array $data = [], string $layout = 'public', int $status = 200): never
    {
        $html = self::make($view, $data, $layout);
        Response::html($html, $status);
    }

    /** @param array<string, mixed> $data */
    public static function make(string $view, array $data = [], ?string $layout = null): string
    {
        $viewFile = self::resolve($view);
        $data['view'] = $view;
        $data['settings'] = Settings::all();
        $data['authUser'] = Auth::user();
        $data['authAdmin'] = Auth::admin();
        $flashes = Session::flashes();
        $data['flashes'] = $flashes;
        $data['csrf'] = Csrf::token();
        if (!array_key_exists('old', $data)) {
            $data['old'] = is_array($flashes['old'] ?? null) ? $flashes['old'] : [];
        }
        if (!array_key_exists('errors', $data)) {
            $data['errors'] = is_array($flashes['errors'] ?? null) ? $flashes['errors'] : [];
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        if ($layout === null || $layout === '') {
            return $content;
        }
        $layoutFile = App::path('views/layouts/' . $layout . '.php');
        if (!is_file($layoutFile)) {
            return $content;
        }
        ob_start();
        require $layoutFile;
        return (string) ob_get_clean();
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function resolve(string $view): string
    {
        $relative = str_replace('.', DIRECTORY_SEPARATOR, $view) . '.php';
        $file = App::path('views/' . $relative);
        if (!is_file($file)) {
            throw new \RuntimeException('Vista non trovata: ' . $view);
        }
        return $file;
    }
}
