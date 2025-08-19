<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\UserCeiling;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class UserCeilingService
{
    /**
     * Récupère le plafond courant (ou crée un défaut si absent).
     */
    public function getCeilingFor(string $externalId): UserCeiling
    {
        $ceiling = $this->currentFor($externalId);

        if (!$ceiling) {
            $ceiling = $this->createDefaultCeiling($externalId);

            Log::channel('audit')->info('userceiling.default_created', [
                'external_id'    => $externalId,
                'id'             => $ceiling->id,
                'daily'          => (float) $ceiling->daily_limit,
                'weekly'         => (float) $ceiling->weekly_limit,
                'monthly'        => (float) $ceiling->monthly_limit,
                'currency'       => $ceiling->currency,
                'effective_from' => $ceiling->effective_from?->toIso8601String(),
            ]);
        }

        return $ceiling;
    }

    /**
     * Versionne une mise à jour de plafonds.
     * - externalId vient de l'URL (source de vérité)
     * - $data contient daily/weekly/monthly [+ currency/effective_from/agency_id optionnels]
     * - $actor (preferred_username/sub) et $agencyId pour audit/scoping
     */
    public function updateCeiling(string $externalId, array $data, ?string $actor, ?string $agencyId = null): UserCeiling
    {
        return DB::transaction(function () use ($externalId, $data, $actor, $agencyId) {
            $current = $this->currentFor($externalId);

            // Normalisations de base
            [$daily, $weekly, $monthly] = $this->normalizeLimits(
                (float) ($data['daily_limit']   ?? 0),
                (float) ($data['weekly_limit']  ?? 0),
                (float) ($data['monthly_limit'] ?? 0),
            );

            $currency = strtoupper((string) ($data['currency'] ?? $current?->currency ?? config('ceiling.currency', 'XAF')));

            // Date d’effet : ≥ aujourd’hui, arrondie au début de journée (évite les collisions)
            $effectiveFrom = isset($data['effective_from'])
                ? Carbon::parse((string) $data['effective_from'])->startOfDay()
                : now()->startOfDay();

            if ($effectiveFrom->lt(now()->startOfDay())) {
                $effectiveFrom = now()->startOfDay(); // garde-fou en plus de la FormRequest
            }

            $payload = [
                'external_id'    => $externalId,
                'agency_id'      => $data['agency_id'] ?? $agencyId ?? $current?->agency_id,
                'currency'       => $currency,
                'daily_limit'    => $daily,
                'weekly_limit'   => $weekly,
                'monthly_limit'  => $monthly,
                'effective_from' => $effectiveFrom,
                'created_by'     => $actor,
                'created_via'    => 'backoffice',
            ];

            $new = UserCeiling::create($payload);

            Log::channel('audit')->info('userceiling.version_created', [
                'external_id'    => $externalId,
                'id'             => $new->id,
                'daily'          => (float) $new->daily_limit,
                'weekly'         => (float) $new->weekly_limit,
                'monthly'        => (float) $new->monthly_limit,
                'currency'       => $new->currency,
                'effective_from' => $new->effective_from?->toIso8601String(),
                'created_by'     => $actor,
            ]);

            return $new;
        });
    }

    /**
     * Vérifie si un montant respecte le plafond courant pour une période.
     * Périodes supportées : daily | weekly | monthly
     */
    public function isAllowed(string $externalId, float $amount, string $period): bool
    {
        $c = $this->getCeilingFor($externalId);

        return match (strtolower($period)) {
            'daily'   => $amount <= (float) $c->daily_limit,
            'weekly'  => $amount <= (float) $c->weekly_limit,
            'monthly' => $amount <= (float) $c->monthly_limit,
            default   => false,
        };
    }

    /**
     * Alias pour compatibilité avec les anciens contrôleurs.
     */
    public function checkLimits(string $externalId, float $amount, string $period = 'daily'): bool
    {
        return $this->isAllowed($externalId, $amount, $period);
    }

    /**
     * Historique (toutes les versions) d’un utilisateur.
     * @return Collection<int,UserCeiling>
     */
    public function getCeilingHistory(string $externalId): Collection
    {
        return UserCeiling::query()
            ->forUser($externalId)
            ->orderByDesc('effective_from')
            ->get();
    }

    /**
     * Assure l’existence d’un plafond par défaut (idempotent).
     * @return array{0:UserCeiling,1:bool} [ceiling, created?]
     */
    public function ensureDefaultCeiling(string $externalId, ?string $currency = null): array
    {
        $existing = $this->currentFor($externalId);
        if ($existing) {
            return [$existing, false];
        }
        $created = $this->createDefaultCeiling($externalId, $currency);
        return [$created, true];
    }

    /**
     * Crée une version par défaut (monthly ≥ weekly ≥ daily).
     */
    private function createDefaultCeiling(string $externalId, ?string $currency = null): UserCeiling
    {
        // Tolérant: accepte default_limits.daily ou default_limits.daily_limit
        $cfg = (array) config('ceiling.default_limits', []);
        $dailyCfg   = $cfg['daily']        ?? $cfg['daily_limit']   ?? 100000.00;
        $weeklyCfg  = $cfg['weekly']       ?? $cfg['weekly_limit']  ?? 500000.00;
        $monthlyCfg = $cfg['monthly']      ?? $cfg['monthly_limit'] ?? 2000000.00;

        [$daily, $weekly, $monthly] = $this->normalizeLimits(
            (float) $dailyCfg,
            (float) $weeklyCfg,
            (float) $monthlyCfg
        );

        return UserCeiling::create([
            'external_id'    => $externalId,
            'agency_id'      => null,
            'currency'       => strtoupper((string) ($currency ?: config('ceiling.currency', 'XAF'))),
            'daily_limit'    => $daily,
            'weekly_limit'   => $weekly,
            'monthly_limit'  => $monthly,
            'effective_from' => now()->startOfDay(),
            'created_by'     => 'system',
            'created_via'    => 'system',
        ]);
    }

    /**
     * Normalise les limites pour garantir monthly ≥ weekly ≥ daily.
     * Retourne [daily, weekly, monthly] corrigés.
     */
    private function normalizeLimits(float $daily, float $weekly, float $monthly): array
    {
        $daily   = max(0.0, $daily);
        $weekly  = max($daily, $weekly);
        $monthly = max($weekly, $monthly);
        return [$daily, $weekly, $monthly];
    }

    /**
     * Récupère le plafond courant en étant tolérant à l’absence de helper statique.
     * - Si UserCeiling::currentFor() existe → on l’utilise
     * - Sinon → fallback générique (dernier par effective_from)
     */
    private function currentFor(string $externalId): ?UserCeiling
    {
        if (method_exists(UserCeiling::class, 'currentFor')) {
            /** @phpstan-ignore-next-line */
            return UserCeiling::currentFor($externalId);
        }

        // Fallback générique si pas de helper dédié dans le modèle
        return UserCeiling::query()
            ->forUser($externalId)       // suppose l’existence du scope; sinon retirer cette ligne et filtrer where()
            ->orderByDesc('effective_from')
            ->first();
    }
}
