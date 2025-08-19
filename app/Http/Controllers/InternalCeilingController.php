<?php

namespace App\Http\Controllers;

use App\Services\UserCeilingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InternalCeilingController extends Controller
{
    public function __construct(private UserCeilingService $service) {}

    /**
     * Crée un plafond par défaut si absent.
     * Body: { "external_id": "uuid", "currency": "XAF" }
     */
    public function ensure(Request $request): JsonResponse
    {
        $request->validate([
            'external_id' => 'required|uuid',
            'currency'    => 'sometimes|string|size:3',
        ]);

        $externalId = (string) $request->string('external_id');
        $currency   = strtoupper((string) $request->string('currency', (string) config('ceiling.currency', 'XAF')));

        try {
            [$ceiling, $created] = $this->service->ensureDefaultCeiling($externalId, $currency);

            Log::channel('audit')->info('ceiling.ensure', [
                'request_id'  => $request->header('X-Request-Id'),
                'external_id' => $externalId,
                'created'     => $created,
                'currency'    => $currency,
            ]);

            return response()->json([
                'success'      => true,
                'created'      => $created,
                'external_id'  => $ceiling->external_id,
                'daily_limit'  => $ceiling->daily_limit,
                'weekly_limit' => $ceiling->weekly_limit,
                'monthly_limit'=> $ceiling->monthly_limit,
                'effective_from'=> $ceiling->effective_from->format('Y-m-d'),
                'currency'     => $currency,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ceiling.ensure.failed', [
                'external_id' => $externalId,
                'error'       => $e->getMessage(),
            ]);
            return response()->json(['success' => false, 'error' => 'ensure_failed'], 500);
        }
    }
}
