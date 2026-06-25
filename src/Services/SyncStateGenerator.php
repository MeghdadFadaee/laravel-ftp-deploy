<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Services;

use FilesystemIterator;
use JsonException;
use MeghdadFadaee\LaravelFtpDeploy\Support\Path;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

class SyncStateGenerator
{
    public const DESCRIPTION = 'DO NOT DELETE THIS FILE. This file is used to keep track of which files have been synced in the most recent deployment. If you delete this file a resync will need to be done (which can take a while) - read more: https://github.com/SamKirkland/FTP-Deploy-Action';

    public function __construct(private readonly ExcludeMatcher $excludeMatcher) {}

    /**
     * @param  array<int, string>  $excludedPatterns
     * @return array{description: string, version: string, generatedTime: int, data: array<int, array<string, mixed>>}
     */
    public function generate(string $root, array $excludedPatterns = [], ?string $outputPath = null): array
    {
        $root = $this->resolveRoot($root);
        $excludedPatterns = $this->excludeMatcher->patterns($excludedPatterns);

        if ($outputPath !== null) {
            $outputRelativePath = $this->relativePathIfInsideRoot($root, $outputPath);

            if ($outputRelativePath !== null) {
                $excludedPatterns = $this->excludeMatcher->patterns([...$excludedPatterns, $outputRelativePath]);
            }
        }

        $files = [];
        $folders = [];
        $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
        $filter = new RecursiveCallbackFilterIterator(
            $directory,
            function (SplFileInfo $item) use ($root, $excludedPatterns): bool {
                if ($item->isLink()) {
                    return false;
                }

                return ! $this->excludeMatcher->isExcluded(
                    Path::relativeToRoot($root, $item->getPathname()),
                    $excludedPatterns,
                );
            },
        );

        $iterator = new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::SELF_FIRST);

        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            $relativePath = Path::relativeToRoot($root, $item->getPathname());

            if ($relativePath === '' || $this->excludeMatcher->isExcluded($relativePath, $excludedPatterns)) {
                continue;
            }

            if ($item->isDir()) {
                $folders[$relativePath] = true;

                continue;
            }

            if (! $item->isFile()) {
                continue;
            }

            $files[] = $this->fileEntry($item, $relativePath);
            $this->rememberParentFolders($folders, $relativePath);
        }

        $folderEntries = collect(array_keys($folders))
            ->sort()
            ->map(fn (string $name): array => [
                'type' => 'folder',
                'name' => $name,
            ])
            ->values()
            ->all();

        usort($files, fn (array $first, array $second): int => strcmp($first['name'], $second['name']));

        return [
            'description' => self::DESCRIPTION,
            'version' => '1.0.0',
            'generatedTime' => $this->currentMillis(),
            'data' => array_merge($files, $folderEntries),
        ];
    }

    /**
     * @param  array{data: array<int, array<string, mixed>>}  $state
     * @return array{files: int, folders: int}
     */
    public function counts(array $state): array
    {
        return [
            'files' => collect($state['data'])
                ->filter(fn (mixed $entry): bool => is_array($entry) && ($entry['type'] ?? null) === 'file')
                ->count(),
            'folders' => collect($state['data'])
                ->filter(fn (mixed $entry): bool => is_array($entry) && ($entry['type'] ?? null) === 'folder')
                ->count(),
        ];
    }

    /**
     * @param  array{description: string, version: string, generatedTime: int, data: array<int, array<string, mixed>>}  $state
     */
    public function writeToPath(string $path, array $state): void
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException(sprintf('Directory "%s" was not created.', $directory));
        }

        try {
            file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw new RuntimeException("Unable to encode sync-state JSON: {$exception->getMessage()}", previous: $exception);
        }
    }

    private function resolveRoot(string $root): string
    {
        $realRoot = realpath($root);

        if ($realRoot === false || ! is_dir($realRoot)) {
            throw new RuntimeException("Local deploy path not found: {$root}");
        }

        return rtrim(str_replace('\\', '/', $realRoot), '/');
    }

    /**
     * @return array{type: string, name: string, size: int, hash: string}
     */
    private function fileEntry(SplFileInfo $file, string $relativePath): array
    {
        $hash = hash_file('sha256', $file->getPathname());

        if ($hash === false) {
            throw new RuntimeException("Unable to hash file: {$relativePath}");
        }

        return [
            'type' => 'file',
            'name' => $relativePath,
            'size' => $file->getSize(),
            'hash' => $hash,
        ];
    }

    /**
     * @param  array<string, bool>  $folders
     */
    private function rememberParentFolders(array &$folders, string $relativePath): void
    {
        $parent = dirname($relativePath);

        while ($parent !== '.' && $parent !== '/' && $parent !== '') {
            $folders[$parent] = true;
            $parent = dirname($parent);
        }
    }

    private function relativePathIfInsideRoot(string $root, string $path): ?string
    {
        $absolutePath = Path::isAbsolute($path) ? str_replace('\\', '/', $path) : str_replace('\\', '/', getcwd().DIRECTORY_SEPARATOR.$path);
        $absoluteDirectory = realpath(dirname($absolutePath));

        if ($absoluteDirectory === false) {
            $absoluteDirectory = dirname($absolutePath);
        }

        $candidate = rtrim(str_replace('\\', '/', $absoluteDirectory), '/').'/'.basename($absolutePath);

        if (! str_starts_with($candidate, "{$root}/") && $candidate !== $root) {
            return null;
        }

        return Path::relativeToRoot($root, $candidate);
    }

    private function currentMillis(): int
    {
        return (int) round(microtime(true) * 1000);
    }
}
