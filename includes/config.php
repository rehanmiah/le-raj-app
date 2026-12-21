<?php
declare(strict_types=1);
// Environment only: this file and the session store must never be web-accessible.
$local = is_file(__DIR__ . "/config.local.php") ? require __DIR__ . "/config.local.php" : [];
return [
 'api_url' => rtrim(getenv('PALACE_API_URL') ?: 'https://h01mnftike.execute-api.eu-west-2.amazonaws.com', '/'),
 'tenant_id' => getenv('PALACE_TENANT_ID') ?: '129',
 'api_sigv4_service' => getenv('API_SIGV4_SERVICE') ?: 'execute-api',
 'google_key' => getenv('GOOGLE_PLACES_API_KEY') ?: ($local['google_key'] ?? ''),
 'google_place' => getenv('GOOGLE_PLACE_ID') ?: 'ChIJg7c12iSsekgRhK-9nqQDF9U',
 'region' => getenv('AWS_REGION') ?: 'eu-west-2',
 'identity_pool' => getenv('COGNITO_IDENTITY_POOL_ID') ?: 'eu-west-2:57c3dde4-a1f3-49b1-ad58-183bf6202574',
 'user_pool' => getenv('COGNITO_USER_POOL_ID') ?: 'eu-west-2_K6NFq22vD',
 'client_id' => getenv('COGNITO_CLIENT_ID') ?: '7rmf8lgr51dv0p7thauov6kbo9',
 'secure_cookie' => getenv('APP_HTTPS') === '1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
 'store' => getenv('PALACE_STORAGE_PATH') ?: dirname(__DIR__) . '/storage',
];
