<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUserCeilingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Les rôles sont vérifiés par le middleware 'check.role:admin'
        return true;
    }

    public function rules(): array
    {
        return [
            // L'external_id doit venir de l'URL (/ceilings/{external_id}), pas du body
            'external_id'    => 'prohibited',

            // Plafonds (alignés sur DECIMAL(15,2))
            'daily_limit'    => 'required|numeric|min:0|max:999999999999.99',
            'weekly_limit'   => 'required|numeric|min:0|max:999999999999.99',
            'monthly_limit'  => 'required|numeric|min:0|max:999999999999.99',

            // Optionnels
            'currency'       => 'sometimes|alpha|size:3',
            'agency_id'      => 'sometimes|string|max:64',

            // Date d'effet : facultative, mais si fournie, pas dans le passé
            'effective_from' => 'sometimes|date|after_or_equal:today',
        ];
    }

    public function messages(): array
    {
        return [
            'external_id.prohibited'        => 'external_id ne doit pas être fourni dans le body (utiliser le paramètre d’URL).',

            'daily_limit.required'          => 'Le plafond journalier est requis.',
            'daily_limit.numeric'           => 'Le plafond journalier doit être numérique.',
            'daily_limit.min'               => 'Le plafond journalier ne peut pas être négatif.',
            'daily_limit.max'               => 'Le plafond journalier est trop élevé.',

            'weekly_limit.required'         => 'Le plafond hebdomadaire est requis.',
            'weekly_limit.numeric'          => 'Le plafond hebdomadaire doit être numérique.',
            'weekly_limit.min'              => 'Le plafond hebdomadaire ne peut pas être négatif.',
            'weekly_limit.max'              => 'Le plafond hebdomadaire est trop élevé.',

            'monthly_limit.required'        => 'Le plafond mensuel est requis.',
            'monthly_limit.numeric'         => 'Le plafond mensuel doit être numérique.',
            'monthly_limit.min'             => 'Le plafond mensuel ne peut pas être négatif.',
            'monthly_limit.max'             => 'Le plafond mensuel est trop élevé.',

            'currency.alpha'                => 'La devise doit contenir uniquement des lettres.',
            'currency.size'                 => 'La devise doit contenir exactement 3 caractères (ex: XAF).',

            'agency_id.string'              => 'agency_id doit être une chaîne.',
            'agency_id.max'                 => 'agency_id est trop long.',

            'effective_from.date'           => 'La date d’effet est invalide.',
            'effective_from.after_or_equal' => 'La date d’effet ne peut pas être dans le passé.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Normalisation : cast numérique + devise en MAJ
        $this->merge([
            'daily_limit'    => is_null($this->daily_limit)   ? null : (float) $this->daily_limit,
            'weekly_limit'   => is_null($this->weekly_limit)  ? null : (float) $this->weekly_limit,
            'monthly_limit'  => is_null($this->monthly_limit) ? null : (float) $this->monthly_limit,
            'currency'       => $this->currency ? strtoupper((string) $this->currency) : $this->currency,
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Validations métiers : weekly >= daily, monthly >= weekly
            if (is_numeric($this->weekly_limit) && is_numeric($this->daily_limit)
                && (float) $this->weekly_limit < (float) $this->daily_limit) {
                $validator->errors()->add('weekly_limit', 'Le plafond hebdomadaire doit être supérieur ou égal au plafond journalier.');
            }

            if (is_numeric($this->monthly_limit) && is_numeric($this->weekly_limit)
                && (float) $this->monthly_limit < (float) $this->weekly_limit) {
                $validator->errors()->add('monthly_limit', 'Le plafond mensuel doit être supérieur ou égal au plafond hebdomadaire.');
            }
        });
    }
}
