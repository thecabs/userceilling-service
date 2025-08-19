<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckKeycloakRole
{
    /**
     * Usage: ->middleware('check.role:admin,gfc')
     * OR logique entre les rôles passés.
     */
    public function handle(Request $request, Closure $next, string $requiredRolesCsv)
    {
        // On attend que CheckJWTFromKeycloak soit passé avant
        $tokenData  = $request->attributes->get('token_data');
        $tokenRoles = (array) $request->attributes->get('token_roles', []); // déjà en minuscules
        if (!$tokenData) {
            return response()->json(['error' => 'Access Denied - Token data missing'], 403);
        }

        // Liste des rôles requis (normalisés en minuscules)
        $required = array_filter(array_map(fn ($r) => strtolower(trim($r)), explode(',', $requiredRolesCsv)));

        // Match OR : au moins un requis présent
        foreach ($required as $role) {
            if (in_array($role, $tokenRoles, true)) {
                return $next($request);
            }
        }

        return response()->json([
            'error'          => 'Access Denied - Missing role',
            'required_roles' => $required,
            'user_roles'     => $tokenRoles,
        ], 403);
    }
}
