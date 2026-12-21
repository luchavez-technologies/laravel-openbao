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

    'token_cache' => [
        // A cache store from config/cache.php. Null: the default store.
        'store' => env('OPENBAO_CACHE_STORE'),
        'prefix' => 'openbao:token',
        // Log in again this many seconds before a token expires.
        'refresh_before' => 60,
    ],

];
