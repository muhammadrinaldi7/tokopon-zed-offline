<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandCapitalAccurateSnapshot extends Model
{
    public const TYPE_RECEIVABLE = 'receivable';
    public const TYPE_PAYABLE = 'payable';

    protected $fillable = [
        'business_unit_id',
        'type',
        'accurate_id',
        'doc_number',
        'trans_date',
        'last_payment_date',
        'counterparty_name',
        'total_amount',
        'prime_owing',
        'status_name',
        'payment_history',
        'synced_at',
        'synced_cutoff_date',
    ];

    protected $casts = [
        'trans_date' => 'date',
        'last_payment_date' => 'date',
        'total_amount' => 'float',
        'prime_owing' => 'float',
        'payment_history' => 'array',
        'synced_at' => 'datetime',
        'synced_cutoff_date' => 'date',
    ];

    /**
     * Reconstruct remaining unpaid balance (piutang/hutang) as of end-of-day cutoffDate (YYYY-MM-DD).
     */
    public function owingAsOf(string $cutoffDate): float
    {
        if ($this->trans_date && $this->trans_date->format('Y-m-d') > $cutoffDate) {
            return 0.0;
        }

        $owing = (float) $this->prime_owing;

        foreach ($this->payment_history ?? [] as $entry) {
            $entryDate = $entry['date'] ?? null;
            if ($entryDate && $entryDate > $cutoffDate) {
                $owing += (float) ($entry['amount'] ?? 0);
            }
        }

        $owing = max(0.0, $owing);

        if ((float) $this->total_amount > 0) {
            $owing = min((float) $this->total_amount, $owing);
        }

        return round($owing, 2);
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BrandCapitalAccurateItem::class, 'snapshot_id');
    }
}
