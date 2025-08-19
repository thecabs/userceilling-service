<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class UserCeiling extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType   = 'string';

    protected $fillable = [
        'id',
        'external_id',
        'agency_id',
        'currency',
        'daily_limit',
        'weekly_limit',
        'monthly_limit',
        'effective_from',
        'created_by',
        'created_via',
    ];

    protected $casts = [
        'daily_limit'    => 'decimal:2',
        'weekly_limit'   => 'decimal:2',
        'monthly_limit'  => 'decimal:2',
        'effective_from' => 'datetime',
        'created_at'     => 'datetime',
        'updated_at'     => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $m) {
            if (empty($m->id)) {
                $m->id = (string) Str::uuid();
            }
            if (empty($m->effective_from)) {
                $m->effective_from = now();
            }
            if (empty($m->currency)) {
                $m->currency = 'XAF';
            }
        });
    }

    public function scopeForUser($q, string $externalId)
    {
        return $q->where('external_id', $externalId);
    }

    public function scopeEffective($q, $date = null)
    {
        $date = $date ?: now();
        return $q->where('effective_from', '<=', $date);
    }

    public static function currentFor(string $externalId): ?self
    {
        return self::forUser($externalId)
            ->effective()
            ->orderByDesc('effective_from')
            ->first();
    }
}
