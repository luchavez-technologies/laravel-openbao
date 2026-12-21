<?php

use LuchTech\OpenBao\Auth\KubernetesAuth;

return [

    /*
    | The connection Bao::kv(), Bao::sys() and the rest use. Pick another with Bao::connection('name').
    */
    'default' => env('OPENBAO_CONNECTION', 'default'),

    'connections' => [

        'default' => [
            'address' => env('OPENBAO_ADDR', 'http://127.0.0.1:8200'),
            'namespace' => env('OPENBAO_NAMESPACE'),

            // The key-value mount Bao::get(), put() and the rest use. Bao::kv('other') reaches another.
            'kv_mount' => env('OPENBAO_KV_MOUNT', 'secret'),

            // true, false (never in production), or the path to the CA bundle that signed the server's certificate.
            'verify' => env('OPENBAO_CACERT', true),

            'connect_timeout' => (float) env('OPENBAO_CONNECT_TIMEOUT', 5),
            'timeout' => (float) env('OPENBAO_TIMEOUT', 15),

            /*
            | How the app gets its token. Drivers: token, approle, kubernetes, jwt, userpass.
            | Each login is cached (encrypted with the app key) until shortly before it expires,
            | and done again by itself when OpenBao stops accepting the token.
            */
            'auth' => [
                'driver' => env('OPENBAO_AUTH', 'token'),
                'mount' => env('OPENBAO_AUTH_MOUNT'),

                // token
                'token' => env('OPENBAO_TOKEN'),

                // approle
                'role_id' => env('OPENBAO_ROLE_ID'),
                'secret_id' => env('OPENBAO_SECRET_ID'),

                // kubernetes and jwt
                'role' => env('OPENBAO_ROLE'),
                'jwt' => env('OPENBAO_JWT'),
                'jwt_path' => env('OPENBAO_JWT_PATH', KubernetesAuth::SERVICE_ACCOUNT_TOKEN),

                // userpass
                'username' => env('OPENBAO_USERNAME'),
                'password' => env('OPENBAO_PASSWORD'),
            ],
        ],

    ],

    /*
    | Login tokens, database credentials and bao:// values are cached here, encrypted with the app key.
    */
    'cache' => [
        // A cache store from config/cache.php. Null: the default store.
        'store' => env('OPENBAO_CACHE_STORE'),
        'prefix' => 'openbao',
        // Log in again, or fetch credentials again, this many seconds before they expire.
        'refresh_before' => 60,
    ],

    /*
    | Replace "bao://<mount>/<path>#<key>" strings anywhere in config with that key-value secret,
    | each time the app boots (cached for 'ttl' seconds). Under config:cache and optimize the
    | references are kept as they are, so secrets are never written to bootstrap/cache.
    */
    'resolve_config' => [
        'enabled' => (bool) env('OPENBAO_RESOLVE_CONFIG', false),
        'ttl' => (int) env('OPENBAO_RESOLVE_CONFIG_TTL', 300),
    ],

];
