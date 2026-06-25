<?php

namespace MeghdadFadaee\LaravelFtpDeploy;

use Illuminate\Support\ServiceProvider;
use MeghdadFadaee\LaravelFtpDeploy\Console\Commands\CallFtpDeployApiCommand;
use MeghdadFadaee\LaravelFtpDeploy\Console\Commands\DeployFtpChangedFilesCommand;
use MeghdadFadaee\LaravelFtpDeploy\Console\Commands\GenerateFtpSyncStateCommand;
use MeghdadFadaee\LaravelFtpDeploy\Services\ExcludeMatcher;
use MeghdadFadaee\LaravelFtpDeploy\Services\FtpDeployManager;
use MeghdadFadaee\LaravelFtpDeploy\Services\SyncStateGenerator;

class LaravelFtpDeployServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->replaceConfigRecursivelyFrom(__DIR__.'/../config/filesystems.php', 'filesystems');
        $this->replaceConfigRecursivelyFrom(__DIR__.'/../config/services.php', 'services');

        $this->app->singleton(ExcludeMatcher::class);
        $this->app->singleton(SyncStateGenerator::class);
        $this->app->singleton(FtpDeployManager::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                CallFtpDeployApiCommand::class,
                DeployFtpChangedFilesCommand::class,
                GenerateFtpSyncStateCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/filesystems.php' => config_path('ftp-deploy-filesystems.php'),
                __DIR__.'/../config/services.php' => config_path('ftp-deploy-services.php'),
            ], 'ftp-deploy-config');
        }

        if (config('services.ftp_deploy.route.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }
    }
}
