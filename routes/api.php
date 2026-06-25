<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use MeghdadFadaee\LaravelFtpDeploy\Http\Controllers\GenerateSyncStateController;
use MeghdadFadaee\LaravelFtpDeploy\Http\Middleware\EnsureValidFtpDeployToken;

$middleware = Arr::wrap(config('services.ftp_deploy.route.middleware', ['api']));
$middleware[] = EnsureValidFtpDeployToken::class;

Route::middleware($middleware)
    ->get(config('services.ftp_deploy.route.path', 'ftp/generate-sync-state'), GenerateSyncStateController::class)
    ->name(config('services.ftp_deploy.route.name', 'ftp-deploy.generate-sync-state'));
