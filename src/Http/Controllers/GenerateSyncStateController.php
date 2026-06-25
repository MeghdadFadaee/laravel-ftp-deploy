<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Http\Controllers;

use Illuminate\Http\JsonResponse;
use MeghdadFadaee\LaravelFtpDeploy\Services\FtpDeployManager;
use MeghdadFadaee\LaravelFtpDeploy\Services\SyncStateGenerator;

class GenerateSyncStateController
{
    public function __construct(
        private readonly FtpDeployManager $ftpDeployManager,
        private readonly SyncStateGenerator $syncStateGenerator,
    ) {}

    public function __invoke(): JsonResponse
    {
        $localRoot = $this->ftpDeployManager->localRoot();
        $statePath = $this->ftpDeployManager->statePath();
        $outputPath = $this->ftpDeployManager->localStateOutputPath();
        $excludedPatterns = $this->ftpDeployManager->excludedPatterns([], $statePath);
        $state = $this->syncStateGenerator->generate($localRoot, $excludedPatterns, $outputPath);
        $counts = $this->syncStateGenerator->counts($state);

        $this->syncStateGenerator->writeToPath($outputPath, $state);

        return response()->json([
            'success' => true,
            'path' => $outputPath,
            'files' => $counts['files'],
            'folders' => $counts['folders'],
            'generated_time' => $state['generatedTime'],
            'state' => $state,
        ]);
    }
}
