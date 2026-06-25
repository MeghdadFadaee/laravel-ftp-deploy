<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Tests;

use MeghdadFadaee\LaravelFtpDeploy\LaravelFtpDeployServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            LaravelFtpDeployServiceProvider::class,
        ];
    }
}
