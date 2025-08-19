<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserCeilingRequest;
use App\Services\UserCeilingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CeilingController extends Controller
{
    public function __construct(private UserCeilingService $ceilingService) {}

    // -------- Helpers (cohérents avec CheckJWTFromKeycloak) ------------------

    private function externalId(Request $r): ?string
    {
        return $r->attributes->get('external_id')
            ?? $r->attributes->get('sub')
            ?? data_get($r->attributes->get('token_data'), 'sub');
    }

    private function who(Request $r): ?string
    {
        $t = $r->attributes->get('token_data', []);
        return data_get($t, 'preferred_username') ?? data_get($t, 'sub');
    }

    private function agencyId(Request $r): ?string
    {
        return $r->attributes->get('agency_id')
            ?? data_get($r->attributes->get('token_data'), 'agency_id');
    }

    // -------- Endpoints ------------------------------------------------------

    /**
     * GET /api/ceilings — plafond courant de l'utilisateur authentifié
     */
    public function showSelf(Request $request): JsonResponse
    {
        $ext = $this->externalId($request);
        if (!$ext) {
            return response()->json(['error' => 'Utilisateur non identifié'], 401);
        }

        $c = $this->ceilingService->getCeilingFor($ext);

        return response()->json([
            'success' => true,
            'data' => [
                'external_id'    => $c->external_id,
                'agency_id'      => $c->agency_id,
                'currency'       => $c->currency,
                'daily_limit'    => (float) $c->daily_limit,
                'weekly_limit'   => (float) $c->weekly_limit,
                'monthly_limit'  => (float) $c->monthly_limit,
                'effective_from' => $c->effective_from?->toIso8601String(),
                'updated_at'     => $c->updated_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Compat rétro si ta route appelle encore "show"
     * (Optionnel : tu peux garder/retirer selon tes routes)
     */
    public function show(Request $request): JsonResponse
    {
        return $this->showSelf($request);
    }

    /**
     * PUT /api/ceilings/{external_id} — versionner une mise à jour (admin)
     * Rappel : external_id vient de l'URL (interdit dans le body par la FormRequest)
     */
    public function update(UpdateUserCeilingRequest $request, string $external_id): JsonResponse
    {
        $actor    = $this->who($request);
        $agencyId = $request->input('agency_id') ?? $this->agencyId($request);

        $new = $this->ceilingService->updateCeiling(
            $external_id,
            $request->validated(),
            $actor,
            $agencyId
        );

        return response()->json([
            'success' => true,
            'message' => 'Plafond mis à jour',
            'data' => [
                'id'            => $new->id,
                'external_id'   => $new->external_id,
                'agency_id'     => $new->agency_id,
                'currency'      => $new->currency,
                'daily_limit'   => (float) $new->daily_limit,
                'weekly_limit'  => (float) $new->weekly_limit,
                'monthly_limit' => (float) $new->monthly_limit,
                'effective_from'=> $new->effective_from?->toIso8601String(),
            ],
        ], 200);
    }

    /**
     * POST /api/ceilings/check-limit — vérifie si un montant respecte un plafond (admin)
     */
    public function checkLimit(Request $request): JsonResponse
    {
        $request->validate([
            'external_id' => 'required|uuid',
            'amount'      => 'required|numeric|min:0',
            'period'      => 'required|in:daily,weekly,monthly',
            'currency'    => 'sometimes|alpha|size:3',
        ]);

        $externalId = (string) $request->string('external_id');
        $amount     = (float) $request->input('amount');
        $period     = (string) $request->string('period');

        $allowed = $this->ceilingService->isAllowed($externalId, $amount, $period);
        $c       = $this->ceilingService->getCeilingFor($externalId);

        return response()->json([
            'success' => true,
            'data' => [
                'allowed' => $allowed,
                'period'  => $period,
                'amount'  => $amount,
                'limits'  => [
                    'daily'    => (float) $c->daily_limit,
                    'weekly'   => (float) $c->weekly_limit,
                    'monthly'  => (float) $c->monthly_limit,
                    'currency' => $c->currency,
                ],
            ],
        ]);
    }

    /**
     * GET /api/ceilings/{external_id}/history — historique de versions (admin/GFC)
     */
    public function history(Request $request, string $external_id): JsonResponse
    {
        $items = $this->ceilingService->getCeilingHistory($external_id);

        return response()->json([
            'success' => true,
            'data' => $items->map(function ($c) {
                return [
                    'id'            => $c->id,
                    'external_id'   => $c->external_id,
                    'agency_id'     => $c->agency_id,
                    'currency'      => $c->currency,
                    'daily_limit'   => (float) $c->daily_limit,
                    'weekly_limit'  => (float) $c->weekly_limit,
                    'monthly_limit' => (float) $c->monthly_limit,
                    'effective_from'=> $c->effective_from?->toIso8601String(),
                    'created_by'    => $c->created_by,
                    'created_via'   => $c->created_via,
                    'created_at'    => $c->created_at?->toIso8601String(),
                ];
            }),
            'meta' => ['count' => $items->count()],
        ]);
    }
}
