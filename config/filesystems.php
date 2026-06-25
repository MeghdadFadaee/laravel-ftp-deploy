<?php

return [
    'disks' => [
        'ftp_deploy' => [
            'driver' => 'ftp',
            'host' => env('FTP_DEPLOY_HOST'),
            'username' => env('FTP_DEPLOY_USERNAME'),
            'password' => env('FTP_DEPLOY_PASSWORD'),
            'port' => (int) env('FTP_DEPLOY_PORT', 21),
            'root' => env('FTP_DEPLOY_ROOT'),
            'passive' => env('FTP_DEPLOY_PASSIVE', true),
            'ssl' => env('FTP_DEPLOY_SSL', false),
            'timeout' => (int) env('FTP_DEPLOY_TIMEOUT', 30),
            'throw' => true,
            'report' => false,
        ],
    ],
];
