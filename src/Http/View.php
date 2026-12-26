<?php

declare(strict_types=1);

namespace Conges\Http;

use RuntimeException;
use Throwable;

/**
 * Gabarits PHP (dossier templates/). Toute valeur affichée passe par $e(),
 * qui échappe le HTML ; aucun gabarit n'écrit de donnée brute.
 */
final class View
{
    /** @var array<string, mixed> */
    private array $shared = [];

    public function __construct(
        private readonly string $directory,
        private readonly string $basePath,
        private readonly string $publicDirectory,
    ) {
        $this->shared['e'] = static fn (mixed $value): string => self::escape($value);
        $this->shared['url'] = fn (string $path): string => $this->url($path);
        $this->shared['asset'] = fn (string $path): string => $this->asset($path);
        $this->shared['view'] = $this;
    }

    public static function escape(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            return '';
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = 'layout'): string
    {
        $content = $this->partial($template, $data);
        if ($layout === null) {
            return $content;
        }

        return $this->partial($layout, ['content' => $content] + $data);
    }

    /** @param array<string, mixed> $data */
    public function partial(string $template, array $data = []): string
    {
        $file = $this->directory . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('Gabarit introuvable : ' . $template);
        }
        $level = ob_get_level();
        ob_start();
        try {
            (static function (string $__file, array $__data): void {
                extract($__data, EXTR_SKIP);
                require $__file;
            })($file, $data + $this->shared);
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }

        return (string) ob_get_clean();
    }

    public function url(string $path): string
    {
        return $this->basePath . $path;
    }

    /** Chemin d'un fichier de public/assets, suffixé de sa date de modification (cache). */
    public function asset(string $path): string
    {
        $file = $this->publicDirectory . '/assets/' . $path;
        $version = is_file($file) ? (string) filemtime($file) : '0';

        return $this->basePath . '/assets/' . $path . '?v=' . $version;
    }
}
