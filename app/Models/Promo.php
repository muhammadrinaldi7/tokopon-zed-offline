<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Promo extends Model
{
    protected $guarded = ['id'];
    
    protected $casts = [
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'is_active' => 'boolean',
        'is_bundle' => 'boolean',
        'discount_value' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'min_transaction_amount' => 'decimal:2',
        'min_qty' => 'integer',
        'max_qty' => 'integer',
        'bundle_discount_value' => 'decimal:2',
        'bundle_max_discount' => 'decimal:2',
        'bundle_max_qty' => 'integer',
        'apply_to_all_items' => 'boolean',
        'is_multiply' => 'boolean',
        'is_combinable' => 'boolean',
        'allow_split_payment' => 'boolean',
    ];

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function businessUnit()
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function branches()
    {
        return $this->belongsToMany(Branch::class, 'promo_branches');
    }

    public function orders()
    {
        return $this->belongsToMany(Order::class, 'order_promos')->withPivot('discount_applied')->withTimestamps();
    }

    public function skus()
    {
        return $this->hasMany(PromoSku::class);
    }

    public function bundleSkus()
    {
        return $this->hasMany(PromoBundleSku::class);
    }

    public function paymentMethods()
    {
        return $this->belongsToMany(PaymentMethod::class, 'promo_payment_methods');
    }

    /**
     * Cek apakah promo kompatibel dengan daftar ID metode pembayaran yang digunakan.
     */
    public function isCompatibleWithPaymentMethods(array $usedPaymentMethodIds): bool
    {
        $this->loadMissing('paymentMethods');

        if ($this->paymentMethods->isEmpty()) {
            return true;
        }

        $usedIds = array_values(array_unique(array_filter(array_map('intval', $usedPaymentMethodIds))));
        if (empty($usedIds)) {
            return false;
        }

        $requiredIds = $this->paymentMethods->pluck('id')->map(fn($id) => (int) $id)->toArray();

        if ($this->allow_split_payment) {
            return count(array_intersect($usedIds, $requiredIds)) > 0;
        }

        return count(array_diff($usedIds, $requiredIds)) === 0;
    }

    /**
     * Pesan penjelasan syarat metode pembayaran untuk toast/error di POS.
     */
    public function getPaymentMethodRestrictionMessage(): string
    {
        $this->loadMissing('paymentMethods');
        $pmNames = $this->paymentMethods->map(fn($pm) => $pm->full_label)->implode(', ');

        if ($this->allow_split_payment) {
            return "Promo {$this->name} hanya berlaku jika transaksi menyertakan pembayaran (bisa split): {$pmNames}.";
        }

        return "Promo {$this->name} hanya berlaku untuk pembayaran penuh menggunakan: {$pmNames} (tidak berlaku split dengan metode lain).";
    }
}

