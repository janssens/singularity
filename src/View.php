<?php
declare(strict_types=1);

final class View
{
    /**
     * Rend un template dans le layout.
     * Variables communes : $viewer (array|null, null = page statique/anonyme), $title, $csrf.
     */
    public static function render(string $tpl, array $vars = [], bool $layout = true): string
    {
        $vars += ['viewer' => null, 'title' => cfg('site_name'), 'csrf' => '', 'static' => false, 'canonical' => null, 'description' => null, 'og_image' => null];
        $content = self::partial($tpl, $vars);
        if (!$layout) return $content;
        return self::partial('layout', $vars + ['content' => $content]);
    }

    public static function partial(string $tpl, array $vars = []): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        include ROOT . '/templates/' . $tpl . '.php';
        return (string)ob_get_clean();
    }

    public static function out(string $tpl, array $vars = [], int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-cache');
        $viewer = Auth::user();
        echo self::render($tpl, $vars + ['viewer' => $viewer, 'csrf' => Auth::csrf()]);
        exit;
    }

    public static function message(string $title, string $message, int $code = 200, ?string $link = null, ?string $linkLabel = null): never
    {
        self::out('message', compact('title', 'message', 'link', 'linkLabel'), $code);
    }
}
