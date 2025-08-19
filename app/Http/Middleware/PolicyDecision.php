<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class PolicyDecision
{
    public function handle(Request $request, Closure $next): Response
    {
        $ctx   = (array) $request->attributes->get('ctx', []);
        $tags  = (array) $request->attributes->get('resource_tags', []);

        $roles = array_map('strtolower', (array) data_get($ctx, 'actor.roles', []));
        $acr   = (string) data_get($ctx, 'actor.acr', '');
        $amr   = (array)  data_get($ctx, 'actor.amr', []);
        $devTrust = data_get($ctx, 'device.trust');
        $path  = $request->path();

        // Bypass par rôles "admin" ou rôles de service
        $allowBypassRoles = array_map('strtolower', (array) config('http.pdp.admin_bypass_roles', [
            'admin','superadmin','bo_admin','bo_superadmin','svc_ceiling','svc_wallet',
        ]));
        $isAdminBypass = (bool) array_intersect($roles, $allowBypassRoles);

        // Bypass par client_id (azp) pour tokens de service (client_credentials)
        $tok = (array) $request->attributes->get('token_data', []);
        $clientId = strtolower((string) data_get($tok, 'azp', ''));
        $serviceBypass = array_map('strtolower', (array) config('http.pdp.service_bypass_azp', [
            'wallet-service-client','backoffice-service','userceiling-service-client',
        ]));
        $isServiceToken = $clientId !== '' && in_array($clientId, $serviceBypass, true);

        // Décision par défaut
        $decision  = 'allow';
        $obligation = null;
        $reason    = 'ok';

        // Helper MFA : acr="mfa" OU acr numérique >=2 OU amr contient 'otp'
        $hasMfa = function () use ($acr, $amr): bool {
            if ($acr === 'mfa') return true;
            if (ctype_digit($acr) && (int) $acr >= 2) return true;
            return in_array('otp', $amr, true);
        };

        // Exigences pour FINANCIAL (uniquement humains)
        if (in_array('FINANCIAL', $tags, true) && !$isAdminBypass && !$isServiceToken) {
            $minTrust = (int) config('http.pdp.financial_min_device_trust', 60);

            if (!$hasMfa()) {
                $decision   = 'deny';
                $obligation = ['type' => 'mfa', 'acr_values' => 'mfa'];
                $reason     = 'mfa_required';
            } elseif ($devTrust !== null && $devTrust < $minTrust) {
                $decision   = 'deny';
                $obligation = ['type' => 'device_trust', 'min' => $minTrust];
                $reason     = 'low_device_trust';
            }
        }

        // Log d’audit
        Log::channel('audit')->info('pdp.decision', [
            'request_id' => $request->headers->get('X-Request-Id'),
            'path'       => $path,
            'method'     => $request->method(),
            'tags'       => $tags,
            'actor'      => [
                'sub'   => data_get($ctx, 'actor.sub'),
                'roles' => $roles,
                'acr'   => $acr,
                'amr'   => $amr,
                'azp'   => $clientId,
            ],
            'device'     => ['trust' => $devTrust],
            'decision'   => $decision,
            'reason'     => $reason,
            'obligation' => $obligation,
        ]);

        if ($decision === 'deny') {
            return response()->json([
                'error'      => 'Forbidden',
                'obligation' => $obligation,
                'reason'     => $reason,
            ], 403);
        }

        return $next($request);
    }
}
