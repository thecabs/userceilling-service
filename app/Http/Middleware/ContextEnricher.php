<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ContextEnricher
{
    public function handle(Request $request, Closure $next): Response
    {
        // Assure un X-Request-Id pour corrélation de logs
        if (!$request->headers->get('X-Request-Id')) {
            $request->headers->set('X-Request-Id', (string) Str::uuid());
        }

        // token_data peut être un objet OU un array selon la lib de vérification JWT
        $tok = (array) $request->attributes->get('token_data', []);

        $sub      = $request->attributes->get('external_id') ?? data_get($tok, 'sub');
        $agencyId = $request->attributes->get('agency_id') ?? data_get($tok, 'agency_id');
        $tokenAcr = (string) data_get($tok, 'acr', '');
        $amr      = (array)  data_get($tok, 'amr', []);

        // Signaux device/risque provenant du client (Flutter/BO/API GW)
        $deviceHeaders = config('http.device.headers', [
            'id'             => 'X-Device-Id',
            'trust'          => 'X-Device-Trust',
            'client_version' => 'X-Client-Version',
            'geo_country'    => 'X-Geo-Country',
            'geo_city'       => 'X-Geo-City',
        ]);

        $deviceId    = $request->headers->get($deviceHeaders['id']);
        $deviceTrust = $request->headers->get($deviceHeaders['trust']);
        $clientVer   = $request->headers->get($deviceHeaders['client_version']);
        $geoCountry  = $request->headers->get($deviceHeaders['geo_country']);
        $geoCity     = $request->headers->get($deviceHeaders['geo_city']);

        $deviceTrust = is_numeric($deviceTrust) ? max(0, min(100, (int) $deviceTrust)) : null;

        $ctx = [
            'request_id' => $request->headers->get('X-Request-Id'),
            'ip'         => $request->ip(),
            'ua'         => (string) $request->userAgent(),
            'actor'      => [
                'sub'       => $sub,
                'agency_id' => $agencyId,
                'roles'     => (array) $request->attributes->get('token_roles', []), // déjà en minuscules
                'acr'       => $tokenAcr,
                'amr'       => $amr,
            ],
            'device'     => [
                'id'      => $deviceId,
                'trust'   => $deviceTrust,
                'version' => $clientVer,
            ],
            'geo'        => [
                'country' => $geoCountry,
                'city'    => $geoCity,
            ],
        ];

        // met à disposition pour la PDP
        $request->attributes->set('ctx', $ctx);

        return $next($request);
    }
}
