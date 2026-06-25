<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Number;
use MeghdadFadaee\LaravelFtpDeploy\Services\FtpDeployManager;
use MeghdadFadaee\LaravelFtpDeploy\Services\SyncStateGenerator;
use Throwable;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\intro;
use function Laravel\Prompts\outro;
use function Laravel\Prompts\table;

class GenerateFtpSyncStateCommand extends Command
{
    protected $signature = 'ftp:generate-sync-state
                            {path=. : Directory path to scan}
                            {--output= : Output file path (default: {path}/.ftp-deploy-sync-state.json)}
                            {--exclude= : Comma-separated exclude patterns (relative to path)}';

    protected $description = 'Generate .ftp-deploy-sync-state.json from local files';

    public function __construct(
        private readonly FtpDeployManager $ftpDeployManager,
        private readonly SyncStateGenerator $syncStateGenerator,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $localRoot = $this->ftpDeployManager->localRoot((string) $this->argument('path'));
            $outputPath = $this->outputPath($localRoot);
            $excludedPatterns = $this->ftpDeployManager->excludedPatterns($this->option('exclude'));
            $state = $this->syncStateGenerator->generate($localRoot, $excludedPatterns, $outputPath);
            $counts = $this->syncStateGenerator->counts($state);

            intro('Generating FTP sync-state');
            info("Scanning: {$localRoot}");
            info("Output file: {$outputPath}");

            if ($excludedPatterns !== []) {
                info('Excluding: '.implode(', ', $excludedPatterns));
            }

            $this->syncStateGenerator->writeToPath($outputPath, $state);

            table(
                headers: ['Metric', 'Count'],
                rows: [
                    ['Files', Number::format($counts['files'])],
                    ['Folders', Number::format($counts['folders'])],
                ],
            );

            outro("Sync state saved to: {$outputPath}");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            error($exception->getMessage());

            if ($this->output->isVerbose()) {
                throw $exception;
            }

            return self::FAILURE;
        }
    }

    private function outputPath(string $localRoot): string
    {
        $output = $this->option('output');

        if (is_string($output) && trim($output) !== '') {
            if (str_starts_with($output, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\/\\\\]/', $output) === 1) {
                return str_replace('\\', '/', $output);
            }

            return str_replace('\\', '/', getcwd().DIRECTORY_SEPARATOR.$output);
        }

        return "{$localRoot}/.ftp-deploy-sync-state.json";
    }
}
