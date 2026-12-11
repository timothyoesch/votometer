<?php

namespace App\Support\Translation;

use Illuminate\Contracts\Translation\Loader;

/**
 * Wraps the translation loader and writes «ss» instead of «ß» in every loaded
 * German line, including vendor translations (Filament, Laravel). Swiss
 * Standard German never uses the sharp s (PLAN.md §1).
 */
class SwissOrthographyLoader implements Loader
{
    public function __construct(private readonly Loader $loader) {}

    /**
     * @return array<array-key, mixed>
     */
    public function load($locale, $group, $namespace = null): array
    {
        $lines = $this->loader->load($locale, $group, $namespace);

        if (! str_starts_with($locale, 'de')) {
            return $lines;
        }

        array_walk_recursive($lines, function (mixed &$line): void {
            if (is_string($line)) {
                $line = str_replace("\u{00DF}", 'ss', $line);
            }
        });

        return $lines;
    }

    public function addNamespace($namespace, $hint): void
    {
        $this->loader->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path): void
    {
        $this->loader->addJsonPath($path);
    }

    /**
     * @return array<string, string>
     */
    public function namespaces(): array
    {
        return $this->loader->namespaces();
    }

    /**
     * Forward everything else (e.g. FileLoader::addPath) to the wrapped loader.
     *
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->loader->{$method}(...$arguments);
    }
}
