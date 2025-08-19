<?php

return [

    'device' => [
        'headers' => [
            'id'             => env('HTTP_DEVICE_ID_HEADER', 'X-Device-Id'),
            'trust'          => env('HTTP_DEVICE_TRUST_HEADER', 'X-Device-Trust'),
            'client_version' => env('HTTP_CLIENT_VERSION_HEADER', 'X-Client-Version'),
            'geo_country'    => env('HTTP_GEO_COUNTRY_HEADER', 'X-Geo-Country'),
            'geo_city'       => env('HTTP_GEO_CITY_HEADER', 'X-Geo-City'),
        ],
    ],

    'pdp' => [
        // Rôles qui bypassent les obligations (ex. admins et comptes de service)
        'admin_bypass_roles' => [
            'admin', 'superadmin', 'bo_admin', 'bo_superadmin', 'svc_ceiling', 'svc_wallet',
        ],

        // Clients (azp) considérés comme tokens de service (client_credentials)
        'service_bypass_azp' => [
            'wallet-service-client',
            'backoffice-service',
            'userceiling-service-client',
        ],

        // Seuil minimal de confiance device pour FINANCIAL (humains)
        'financial_min_device_trust' => env('PDP_FINANCIAL_MIN_DEVICE_TRUST', 60),
    ],
];
