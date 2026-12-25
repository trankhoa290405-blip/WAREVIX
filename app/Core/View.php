<?php
declare(strict_types=1);

namespace App\Core;

class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): void
    {
        $data['__template'] = $template;
        if ($layout === null) {
            self::include($template, $data);
            return;
        }
        $data['__content'] = self::capture($template, $data);
        self::include($layout, $data);
    }

    public static function capture(string $template, array $data): string
    {
        ob_start();
        self::include($template, $data);
        return (string)ob_get_clean();
    }

    protected static function include(string $template, array $data): void
    {
        $path = BASE_PATH . '/app/Views/' . str_replace('.', '/', $template) . '.php';
        if (!is_file($path)) {
            throw new \RuntimeException("View not found: {$template}");
        }
        extract($data, EXTR_SKIP);
        require $path;
    }
}
