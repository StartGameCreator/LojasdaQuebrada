<?php

use App\Services\Erp\Providers\BlingProvider;
use App\Services\Erp\Providers\TinyProvider;

return [
    // Para adicionar um ERP novo: crie a classe implementando ErpProvider e registre aqui.
    'providers' => [
        'bling' => BlingProvider::class,
        'tiny' => TinyProvider::class,
    ],

    'bling' => [
        'base_url' => env('BLING_BASE_URL', 'https://api.bling.com.br/Api/v3'),
        // Autorização e token ficam em outro host (www) que a API de recursos (api).
        'oauth_url' => env('BLING_OAUTH_URL', 'https://www.bling.com.br/Api/v3/oauth'),
        'client_id' => env('BLING_CLIENT_ID'),
        'client_secret' => env('BLING_CLIENT_SECRET'),
    ],

    'tiny' => [
        'base_url' => env('TINY_BASE_URL', 'https://api.tiny.com.br/api2'),
    ],

    'sync' => [
        'max_pages' => 200, // trava de segurança
    ],
];
