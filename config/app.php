<?php
use App\Core\Env;

return [
    'name'          => Env::get('APP_NAME', 'plt solutions WMS'),
    'env'           => Env::get('APP_ENV', 'production'),
    'debug'         => filter_var(Env::get('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOL),
    'url'           => rtrim((string)Env::get('APP_URL', ''), '/'),
    'timezone'      => Env::get('APP_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'storage_tz'    => Env::get('APP_STORAGE_TZ', 'UTC'),
    'version'       => '3.0',
    'brand'         => 'plt solutions',
];
