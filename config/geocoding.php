<?php

return [
    // nominatim (OpenStreetMap, gratuito, uso moderado) | google (precisa de GOOGLE_MAPS_API_KEY)
    'provider' => env('GEOCODING_PROVIDER', 'nominatim'),

    // A política do Nominatim exige identificar a aplicação. Coloque um contato real no .env.
    'user_agent' => env('GEOCODING_USER_AGENT', 'LojasDaQuebrada/1.0 (marketplace local)'),

    'google_key' => env('GOOGLE_MAPS_API_KEY'),

    // Endereços não mudam: guardar o resultado evita chamadas repetidas ao provedor.
    'cache_days' => 30,
];
