<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use JsonException;
use MeghdadFadaee\LaravelFtpDeploy\Support\Path;
use RuntimeException;

class FtpDeployManager
{
    public function __construct(
        private readonly SyncStateGenerator $syncStateGenerator,
        private readonly ExcludeMatcher $excludeMatcher,
    ) {}

    public function diskName(?string $disk = null): string
    {
        $diskName = $disk ?: config('services.ftp_deploy.disk', 'ftp_deploy');

        if (! is_string($diskName) || trim($diskName) === '') {
            throw new RuntimeException('No FTP deploy disk is configured.');
        }

        return trim($diskName);
    }

    public function localRoot(?string $path = null): string
    {
        $path = $path ?: config('services.ftp_deploy.local_root', base_path());
        $root = realpath((string) $path);

        if ($root === false || ! is_dir($root)) {
            throw new RuntimeException("Local deploy path not found: {$path}");
        }

        return rtrim(str_replace('\\', '/', $root), '/');
    }

    public function statePath(?string $statePath = null): string
    {
        $statePath = $statePath ?: config('services.ftp_deploy.state_path', 'storage/app/.ftp-deploy-sync-state.json');

        if (! is_string($statePath) || trim($statePath) === '') {
            throw new RuntimeException('No FTP deploy sync-state path is configured.');
        }

        return Path::normalizeRelative($statePath);
    }

    public function localStateOutputPath(?string $statePath = null): string
    {
        $statePath = $statePath ?: config('services.ftp_deploy.state_path', 'storage/app/.ftp-deploy-sync-state.json');

        if (! is_string($statePath) || trim($statePath) === '') {
            throw new RuntimeException('No FTP deploy sync-state path is configured.');
        }

        return Path::absoluteFromBase($statePath);
    }

    /**
     * @return array<int, string>
     */
    public function excludedPatterns(mixed $extraExcludes = [], ?string $statePath = null): array
    {
        return $this->excludeMatcher->patterns([
            ...Arr::wrap(config('services.ftp_deploy.exclude', [])),
            ...Arr::wrap($extraExcludes),
            $statePath ?: config('services.ftp_deploy.state_path', 'storage/app/.ftp-deploy-sync-state.json'),
            '.ftp-deploy-sync-state.json',
        ]);
    }

    /**
     * @param  array<int, string>  $excludedPatterns
     * @return array{description: string, version: string, generatedTime: int, data: array<int, array<string, mixed>>}
     */
    public function buildCurrentState(string $localRoot, array $excludedPatterns, ?string $outputPath = null): array
    {
        return $this->syncStateGenerator->generate($localRoot, $excludedPatterns, $outputPath);
    }

    /**
     * @return array{description: string, version: string, generatedTime: int, data: array<int, array<string, mixed>>}|null
     */
    public function readRemoteState(Filesystem $remoteDisk, string $statePath): ?array
    {
        if (! $remoteDisk->exists($statePath)) {
            return null;
        }

        $contents = $remoteDisk->get($statePath);

        if (! is_string($contents) || trim($contents) === '') {
            throw new RuntimeException("Remote sync-state file [{$statePath}] is empty.");
        }

        return $this->decodeSyncState($contents, $statePath);
    }

    /**
     * @return array{description: string, version: string, generatedTime: int, data: array<int, array<string, mixed>>}
     */
    public function emptySyncState(): array
    {
        return [
            'description' => SyncStateGenerator::DESCRIPTION,
            'version' => '1.0.0',
            'generatedTime' => 0,
            'data' => [],
        ];
    }

    /**
     * @param  array{data: array<int, array<string, mixed>>}  $currentState
     * @param  array{data: array<int, array<string, mixed>>}  $remoteState
     * @return array<int, array{type: string, name: string, size: int, hash: string}>
     */
    public function changedFiles(array $currentState, array $remoteState, bool $force = false): array
    {
        $remoteFiles = collect($remoteState['data'])
            ->filter(fn (mixed $entry): bool => is_array($entry) && ($entry['type'] ?? null) === 'file' && isset($entry['name']))
            ->keyBy(fn (array $entry): string => (string) $entry['name']);

        return collect($currentState['data'])
            ->filter(fn (mixed $entry): bool => is_array($entry) && ($entry['type'] ?? null) === 'file')
            ->filter(function (array $entry) use ($remoteFiles, $force): bool {
                if ($force) {
                    return true;
                }

                $remoteEntry = $remoteFiles->get($entry['name']);

                if (! is_array($remoteEntry)) {
                    return true;
                }

                return (int) ($remoteEntry['size'] ?? -1) !== (int) $entry['size']
                    || (string) ($remoteEntry['hash'] ?? '') !== (string) $entry['hash'];
            })
            ->values()
            ->all();
    }

    public function uploadFile(Filesystem $remoteDisk, string $localRoot, string $relativePath): void
    {
        $this->ensureRemoteDirectoryExists($remoteDisk, dirname($relativePath));

        $localPath = "{$localRoot}/{$relativePath}";
        $stream = fopen($localPath, 'rb');

        if ($stream === false) {
            throw new RuntimeException("Unable to open local file for upload: {$relativePath}");
        }

        try {
            if (! $remoteDisk->put($relativePath, $stream)) {
                throw new RuntimeException("Unable to upload file: {$relativePath}");
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  array{description: string, version: string, generatedTime: int, data: array<int, array<string, mixed>>}  $currentState
     */
    public function writeRemoteState(Filesystem $remoteDisk, string $statePath, array $currentState): void
    {
        try {
            $encoded = json_encode($currentState, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("Unable to encode updated sync-state JSON: {$exception->getMessage()}", previous: $exception);
        }

        $this->ensureRemoteDirectoryExists($remoteDisk, dirname($statePath));

        if (! $remoteDisk->put($statePath, $encoded)) {
            throw new RuntimeException("Unable to write remote sync-state file: {$statePath}");
        }
    }

    private function ensureRemoteDirectoryExists(Filesystem $remoteDisk, string $directory): void
    {
        if ($directory === '.' || $directory === '/' || $directory === '') {
            return;
        }

        $segments = explode('/', Path::normalizeRelative($directory));
        $path = '';

        foreach ($segments as $segment) {
            $path = $path === '' ? $segment : "{$path}/{$segment}";

            if (method_exists($remoteDisk, 'directoryExists') && $remoteDisk->directoryExists($path)) {
                continue;
            }

            $remoteDisk->makeDirectory($path);
        }
    }

    /**
     * @return array{description: string, version: string, generatedTime: int, data: array<int, array<string, mixed>>}
     */
    private function decodeSyncState(string $contents, string $source): array
    {
        try {
            $state = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("Remote sync-state file [{$source}] is not valid JSON: {$exception->getMessage()}", previous: $exception);
        }

        if (! is_array($state) || ! isset($state['data']) || ! is_array($state['data'])) {
            throw new RuntimeException("Remote sync-state file [{$source}] does not contain a valid data array.");
        }

        return [
            'description' => (string) ($state['description'] ?? SyncStateGenerator::DESCRIPTION),
            'version' => (string) ($state['version'] ?? '1.0.0'),
            'generatedTime' => (int) ($state['generatedTime'] ?? 0),
            'data' => $state['data'],
        ];
    }
}
