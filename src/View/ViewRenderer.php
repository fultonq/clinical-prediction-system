<?php

declare(strict_types=1);

namespace App\View;

use RuntimeException;

final readonly class ViewRenderer
{
    public function __construct(
        private string $viewsDirectory
    ) {}

    /**
     * Renders a PHP template inside an isolated closure scope.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $templatePath = rtrim($this->viewsDirectory, '/') . '/' . ltrim($template, '/');
        if (!str_ends_with($templatePath, '.php')) {
            $templatePath .= '.php';
        }

        if (!is_file($templatePath)) {
            throw new RuntimeException("View template not found: {$templatePath}");
        }

        $renderer = static function (string $__path, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            try {
                require $__path;
                return (string) ob_get_clean();
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        };

        return $renderer($templatePath, $data);
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
