<?php

return [
    'ftp_deploy' => [
        'disk' => env('FTP_DEPLOY_DISK', 'ftp_deploy'),
        'local_root' => env('FTP_DEPLOY_LOCAL_ROOT', base_path()),
        'state_path' => env('FTP_DEPLOY_STATE_PATH', 'storage/app/.ftp-deploy-sync-state.json'),
        'api_token' => env('FTP_DEPLOY_API_TOKEN'),
        'api_url' => env('FTP_DEPLOY_API_URL'),
        'api_timeout' => (int) env('FTP_DEPLOY_API_TIMEOUT', 30),
        'route' => [
            'enabled' => env('FTP_DEPLOY_ROUTE_ENABLED', true),
            'path' => env('FTP_DEPLOY_ROUTE_PATH', 'ftp/generate-sync-state'),
            'name' => env('FTP_DEPLOY_ROUTE_NAME', 'ftp-deploy.generate-sync-state'),
            'middleware' => ['api'],
        ],
        'exclude' => array_filter(array_map('trim', explode(',', env(
            'FTP_DEPLOY_EXCLUDE',
            '.git,.idea,.vscode,.env,node_modules,storage/logs,storage/framework/cache,storage/framework/sessions,storage/framework/views,storage/app/.ftp-deploy-sync-state.json,.ftp-deploy-sync-state.json',
        )))),
    ],
];
