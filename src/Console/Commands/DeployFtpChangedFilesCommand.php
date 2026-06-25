<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Laravel\Prompts\Progress;
use MeghdadFadaee\LaravelFtpDeploy\Services\FtpDeployManager;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\intro;
use function Laravel\Prompts\outro;
use function Laravel\Prompts\progress;
use function Laravel\Prompts\table;
use function Laravel\Prompts\warning;

#[Signature('ftp:deploy
                            {path? : Local directory to deploy (defaults to services.ftp_deploy.local_root)}
                            {--disk= : Filesystem disk configured for the FTP server}
                            {--state= : Remote sync-state file path}
                            {--exclude=* : Extra exclude path or wildcard pattern; comma-separated values are supported}
                            {--refresh-remote-state : Call the configured JSON API before comparing the remote sync-state}
                            {--dry-run : Show what would be uploaded without changing the FTP server}
                            {--force : Upload every included local file}
                            {--yes : Skip the confirmation prompt}')]
#[Description('Deploy local changes to the configured FTP server using the remote sync-state file')]
class DeployFtpChangedFilesCommand extends Command
{
    public function __construct(private readonly FtpDeployManager $ftpDeployManager)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $diskName = $this->ftpDeployManager->diskName($this->optionString('disk'));
            $localRoot = $this->ftpDeployManager->localRoot($this->argumentString('path'));
            $statePath = $this->ftpDeployManager->statePath($this->optionString('state'));
            $excludedPatterns = $this->ftpDeployManager->excludedPatterns($this->option('exclude'), $statePath);

            intro('Preparing FTP deployment');
            info("Local root: {$localRoot}");
            info("FTP disk: {$diskName}");
            info("Remote state: {$statePath}");

            if ($excludedPatterns !== []) {
                info('Excluding: '.implode(', ', $excludedPatterns));
            }

            $remoteDisk = Storage::disk($diskName);
            $currentState = $this->ftpDeployManager->buildCurrentState($localRoot, $excludedPatterns);

            if ((bool) $this->option('refresh-remote-state')) {
                $refreshExitCode = $this->refreshRemoteState();

                if ($refreshExitCode !== self::SUCCESS) {
                    return $refreshExitCode;
                }
            }

            $remoteState = $this->ftpDeployManager->readRemoteState($remoteDisk, $statePath);

            if ($remoteState === null) {
                warning("Remote sync-state file was not found at [{$statePath}]. Every included local file will be uploaded.");
                $remoteState = $this->ftpDeployManager->emptySyncState();
            }

            $changedFiles = $this->ftpDeployManager->changedFiles($currentState, $remoteState, (bool) $this->option('force'));

            $this->renderSummary($currentState, $changedFiles, $excludedPatterns);

            if ($changedFiles === []) {
                info('No changed files detected.');

                return self::SUCCESS;
            }

            if ((bool) $this->option('dry-run')) {
                $this->renderChangedFiles($changedFiles);
                outro('Dry run complete. No files were uploaded.');

                return self::SUCCESS;
            }

            if (! $this->shouldContinue(count($changedFiles), $diskName)) {
                warning('FTP deployment cancelled.');

                return self::SUCCESS;
            }

            $this->uploadChangedFiles($remoteDisk, $localRoot, $changedFiles);
            $this->ftpDeployManager->writeRemoteState($remoteDisk, $statePath, $currentState);

            outro('FTP deployment finished. Uploaded '.Number::format(count($changedFiles)).' files.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            error($exception->getMessage());

            if ($this->output->isVerbose()) {
                throw $exception;
            }

            return self::FAILURE;
        }
    }

    private function refreshRemoteState(): int
    {
        info('Refreshing remote sync-state before deployment.');

        return $this->call('ftp:api-summary');
    }

    /**
     * @param  array{data: array<int, array<string, mixed>>}  $currentState
     * @param  array<int, array<string, mixed>>  $changedFiles
     * @param  array<int, string>  $excludedPatterns
     */
    private function renderSummary(array $currentState, array $changedFiles, array $excludedPatterns): void
    {
        table(
            headers: ['Metric', 'Value'],
            rows: [
                ['Included files', Number::format($this->fileCount($currentState))],
                ['Files to upload', Number::format(count($changedFiles))],
                ['Exclude patterns', Number::format(count($excludedPatterns))],
            ],
        );
    }

    /**
     * @param  array{data: array<int, array<string, mixed>>}  $state
     */
    private function fileCount(array $state): int
    {
        return collect($state['data'])
            ->filter(fn (mixed $entry): bool => is_array($entry) && ($entry['type'] ?? null) === 'file')
            ->count();
    }

    /**
     * @param  array<int, array<string, mixed>>  $changedFiles
     */
    private function renderChangedFiles(array $changedFiles): void
    {
        table(
            headers: ['Path', 'Size'],
            rows: collect($changedFiles)
                ->take(20)
                ->map(fn (array $entry): array => [
                    (string) $entry['name'],
                    Number::fileSize((int) $entry['size']),
                ])
                ->values()
                ->all(),
        );

        if (count($changedFiles) > 20) {
            info('...and '.Number::format(count($changedFiles) - 20).' more files.');
        }
    }

    private function shouldContinue(int $changedFileCount, string $diskName): bool
    {
        if ((bool) $this->option('yes') || ! $this->input->isInteractive()) {
            return true;
        }

        return confirm(
            label: 'Upload '.Number::format($changedFileCount)." changed files to [{$diskName}]?",
            default: false,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $changedFiles
     */
    private function uploadChangedFiles(mixed $remoteDisk, string $localRoot, array $changedFiles): void
    {
        progress(
            label: 'Uploading changed files',
            steps: $changedFiles,
            callback: function (array $entry, Progress $progress) use ($remoteDisk, $localRoot): void {
                $path = (string) $entry['name'];

                $progress
                    ->label("Uploading {$path}")
                    ->hint(Number::fileSize((int) $entry['size']));

                $this->ftpDeployManager->uploadFile($remoteDisk, $localRoot, $path);
            },
            hint: Number::format(count($changedFiles)).' files',
        );
    }

    private function argumentString(string $key): ?string
    {
        $value = $this->argument($key);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function optionString(string $key): ?string
    {
        $value = $this->option($key);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
