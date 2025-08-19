<?php

namespace App\Http\Middleware;

use Closure;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Auth\GenericUser;

class CheckJWTFromKeycloak
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        try {
            // -- 1) Récupère la clé publique (PEM) depuis la config .env
            $rawKey = config('keycloak.public_key'); // KEYCLOAK_PUBLIC_KEY (sans header PEM)
            if (empty($rawKey)) {
                return response()->json(['error' => 'Keycloak public key missing'], 500);
            }
            $pem = "-----BEGIN PUBLIC KEY-----\n"
                 . wordwrap(trim($rawKey), 64, "\n", true)
                 . "\n-----END PUBLIC KEY-----";

            // -- 2) Décodage + vérif signature RS256 (+ leeway clock-skew)
            JWT::$leeway = (int) (config('keycloak.leeway', 60)); // 60s par défaut
            $decoded = JWT::decode($token, new Key($pem, 'RS256'));

            // -- 3) Validations de réclamation (claims) optionnelles
            //    a) Issuer
            $expectIss = config('keycloak.expect_iss'); // ex: http://10.10.1.166:30976/realms/sara-realm
            if ($expectIss && (($decoded->iss ?? null) !== $expectIss)) {
                return response()->json(['error' => 'Invalid token issuer'], 401);
            }
            //    b) Audience (optionnelle) : accepte string ou array
            $expectAud = config('keycloak.expect_aud'); // ex: "flutter-client,backoffice"
            if ($expectAud) {
                $allowedAud = array_filter(array_map('trim', explode(',', (string) $expectAud)));
                $tokenAud   = $decoded->aud ?? null;
                $audList    = is_array($tokenAud) ? $tokenAud : [$tokenAud];
                if (!array_intersect($allowedAud, array_filter($audList))) {
                    return response()->json(['error' => 'Invalid token audience'], 401);
                }
            }

            // -- 4) Normalisations & extraction utiles
            $realmAccess = (array) ($decoded->realm_access ?? []);
            $realmRoles  = (array) ($realmAccess['roles'] ?? []);

            // Rôles de clients (resource_access) si tu veux les exploiter :
            $resourceAccess = (array) ($decoded->resource_access ?? []);
            $clientsForRoles = array_filter(array_map('trim', explode(',', (string) config('keycloak.resource_role_clients', ''))));
            $clientRoles = [];
            foreach ($clientsForRoles as $clientId) {
                $clientRoles = array_merge($clientRoles, (array) data_get($resourceAccess, "$clientId.roles", []));
            }

            // Flatten + lowercase
            $allRoles = array_values(array_unique(array_map(
                fn ($r) => strtolower((string) $r),
                array_merge($realmRoles, $clientRoles)
            )));

            $agencyId = $decoded->agency_id ?? null; // claim custom mappé côté Keycloak

            // -- 5) Exposer un GenericUser pour $request->user()
            $genericUser = new GenericUser([
                'sub'                  => $decoded->sub ?? null,
                'preferred_username'   => $decoded->preferred_username ?? null,
                'email'                => $decoded->email ?? null,
                'realm_access'         => ['roles' => $realmRoles], // compat avec anciens codes
                'resource_access'      => $resourceAccess,
                'token'                => $decoded,
            ]);
            $request->setUserResolver(fn () => $genericUser);

            // -- 6) Et ajouter en attributes (pour nos middlewares/contrôleurs)
            $request->attributes->add([
                'external_id' => $decoded->sub ?? null,
                'sub'         => $decoded->sub ?? null,
                'agency_id'   => $agencyId,
                'token_data'  => $decoded,
                'token_roles' => $allRoles, // minuscule
            ]);

            // -- 7) X-Request-Id (utile pour corréler logs)
            if (!$request->headers->get('X-Request-Id')) {
                $request->headers->set('X-Request-Id', (string) \Illuminate\Support\Str::uuid());
            }

            return $next($request);
        } catch (\Throwable $e) {
            return response()->json([
                'error'   => 'Invalid token',
                'message' => $e->getMessage(),
            ], 401);
        }
    }
}
