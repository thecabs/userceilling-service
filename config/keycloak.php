<?php

return [

    // Clé publique du realm **sans** headers PEM
    'public_key' => env('KEYCLOAK_PUBLIC_KEY'),

    // Tolérance (secondes) exp/nbf pour la dérive d'horloge
    'leeway' => (int) env('KEYCLOAK_LEEWAY', 60),

    // Valider l'issuer si renseigné (sinon ignoré)
    'expect_iss' => env('KEYCLOAK_EXPECT_ISS', null),

    // Valider l'audience si renseignée ; CSV de clients acceptés (ex: "flutter-client,backoffice")
    'expect_aud' => env('KEYCLOAK_EXPECT_AUD', null),

    // Clients dont on remonte aussi les rôles resource_access (CSV)
    // ex: "backoffice,flutter-client"
    'resource_role_clients' => env('KEYCLOAK_RESOURCE_ROLE_CLIENTS', ''),
];
