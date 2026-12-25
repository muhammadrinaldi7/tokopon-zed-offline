<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EcommerceFlashSale extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'countdown_cycle_hours' => 'integer',
        'is_active' => 'boolean',
    ];

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(EcommerceFlashSaleItem::class, 'flash_sale_id');
    }

    public function isRunning(): bool
    {
        $now = now();
        return $this->is_active && $now->between($this->start_time, $this->end_time);
    }

    /**
     * Hitung batas waktu akhir efektif yang ditampilkan ke customer.
     * Jika countdown_cycle_hours diisi (mis. 3 jam), countdown akan berputar deterministik
     * berdasarkan start_time (sama di semua device & tidak reset saat F5), dan tidak pernah melewati end_time asli.
     */
    public function resolveEffectiveEndTime(?CarbonInterface $now = null): ?CarbonInterface
    {
        if (!$this->end_time) {
            return null;
        }

        $now ??= now();
        $cycleHours = (int) ($this->attributes['countdown_cycle_hours'] ?? 0);

        if ($cycleHours <= 0 || !$this->start_time || $now->lt($this->start_time) || $now->gte($this->end_time)) {
            return $this->end_time;
        }

        $cycleSeconds = $cycleHours * 3600;
        $elapsedSeconds = max(0, (int) floor($this->start_time->diffInSeconds($now, false)));
        $cycleIndex = intdiv($elapsedSeconds, $cycleSeconds);
        $windowEnd = $this->start_time->copy()->addSeconds(($cycleIndex + 1) * $cycleSeconds);

        return $windowEnd->lt($this->end_time) ? $windowEnd : $this->end_time;
    }

    /**
     * Sisa detik efektif yang aman untuk Carbon 3 (selalu >= 0 selama belum berakhir).
     */
    public function resolveSecondsRemaining(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $effectiveEnd = $this->resolveEffectiveEndTime($now);

        if (!$effectiveEnd) {
            return 0;
        }

        return max(0, (int) floor($now->diffInSeconds($effectiveEnd, false)));
    }

    /**
     * Sisa detik asli hingga end_time sebenarnya di database.
     */
    public function resolveRealSecondsRemaining(?CarbonInterface $now = null): int
    {
        if (!$this->end_time) {
            return 0;
        }

        $now ??= now();
        return max(0, (int) floor($now->diffInSeconds($this->end_time, false)));
    }

    /**
     * Metadata urgensi lengkap untuk API frontend & admin CRM.
     *
     * @return array<string, mixed>
     */
    public function resolveUrgencyMeta(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $effectiveEnd = $this->resolveEffectiveEndTime($now);
        $secondsRemaining = $this->resolveSecondsRemaining($now);
        $realSecondsRemaining = $this->resolveRealSecondsRemaining($now);
        $cycleHours = (int) ($this->attributes['countdown_cycle_hours'] ?? 0);
        $isRolling = $cycleHours > 0
            && $effectiveEnd !== null
            && $this->end_time !== null
            && $effectiveEnd->lt($this->end_time);

        $urgencyLevel = match (true) {
            $secondsRemaining > 0 && $secondsRemaining <= 3600 => 'critical',
            $secondsRemaining > 0 && $secondsRemaining <= 10800 => 'high',
            $secondsRemaining > 0 && $secondsRemaining <= 21600 => 'medium',
            default => 'normal',
        };

        return [
            'end_time' => $effectiveEnd?->toIso8601String(),
            'real_end_time' => $this->end_time?->toIso8601String(),
            'seconds_remaining' => $secondsRemaining,
            'real_seconds_remaining' => $realSecondsRemaining,
            'countdown_cycle_hours' => $cycleHours > 0 ? $cycleHours : null,
            'is_rolling_countdown' => $isRolling,
            'is_ending_soon' => $secondsRemaining > 0 && $secondsRemaining <= 10800,
            'urgency_level' => $urgencyLevel,
        ];
    }
}
