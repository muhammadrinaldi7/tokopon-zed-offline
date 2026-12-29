<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class SellPhone extends Model implements HasMedia
{
    use InteractsWithMedia;
    protected $fillable = [
        'user_id',
        'product_accurate_id',
        'phone_brand',
        'phone_model',
        'phone_ram',
        'phone_storage',
        'minus_desc',
        'catatan_harga',
        'appraised_value',
        'target_sell_price',
        'original_appraised_value',
        'is_price_adjusted',
        'price_adjusted_by',
        'price_adjustment_reason',
        'is_wa_sent',
        'is_email_sent',
        'status',
        'is_trade_in',
        'trade_in_type',
        'linked_order_id',
        'trade_in_applied_amount',
        'trade_in_refund_amount',
        'customer_shipping_receipt',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'invoice_number',
        'accurate_pp_clearing_no',
        'accurate_pp_cash_no',
        'handled_by',
        'imei',
        'business_unit_id',
        'reject_reason',
        'payment_receipt_path',
        'store_bank_no',
        'branch_id',
        'sales_id'
    ];

    protected $casts = [
        'appraised_value' => 'integer',
        'target_sell_price' => 'integer',
        'original_appraised_value' => 'integer',
        'is_price_adjusted' => 'boolean',
        'is_wa_sent' => 'boolean',
        'is_email_sent' => 'boolean',
        'is_trade_in' => 'boolean',
        'trade_in_applied_amount' => 'decimal:2',
        'trade_in_refund_amount' => 'decimal:2',
    ];

    public function linkedOrder()
    {
        return $this->belongsTo(Order::class, 'linked_order_id');
    }

    public function salesBy()
    {
        return $this->belongsTo(Employe::class, 'sales_id');
    }

    public function sales()
    {
        return $this->belongsTo(Employe::class, 'sales_id');
    }

    public function productAccurate()
    {
        return $this->belongsTo(ProductAccurate::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function productVariants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function secondProductVariant()
    {
        return $this->hasOne(SecondProductVariant::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')
            ->useDisk(config('media-library.operational_disk_name', 'public'));
    }

    public function buybackDevice()
    {
        return $this->belongsTo(BuybackDevice::class, 'buyback_device_id');
    }

    public function inventoryStatus()
    {
        return $this->hasOne(\App\Models\ProductSerialNumber::class, 'serial_number', 'imei');
    }

    public function handledBy()
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function businessUnit()
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function inspections()
    {
        return $this->morphMany(DeviceInspection::class, 'inspectable');
    }

    public function hasPassedQc(): bool
    {
        return $this->inspections()->where('verdict', 'pass')->exists();
    }

    public function approvalRequests()
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable');
    }

    public function latestApprovalRequest()
    {
        return $this->morphOne(ApprovalRequest::class, 'approvable')
            ->where('request_type', 'SELL_PHONE_APPROVAL')
            ->latestOfMany();
    }

    public function issues()
    {
        return $this->hasMany(SellPhoneIssue::class)->latest();
    }

    public function openIssues()
    {
        return $this->hasMany(SellPhoneIssue::class)->where('status', 'OPEN');
    }

    public function messageLogs()
    {
        return $this->morphMany(MessageLog::class, 'source')->latest();
    }

    public function resetLogs()
    {
        return $this->hasMany(SellPhoneResetLog::class)->latest();
    }

    public function salesLogs()
    {
        return $this->hasMany(SellPhoneSalesLog::class)->latest();
    }

    public function minusDescLogs()
    {
        return $this->hasMany(SellPhoneMinusDescLog::class)->latest();
    }
}
