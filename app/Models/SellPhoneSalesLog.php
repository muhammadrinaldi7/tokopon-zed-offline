<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellPhoneSalesLog extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function sellPhone(): BelongsTo
    {
        return $this->belongsTo(SellPhone::class);
    }

    public function previousSales(): BelongsTo
    {
        return $this->belongsTo(Employe::class, 'previous_sales_id');
    }

    public function newSales(): BelongsTo
    {
        return $this->belongsTo(Employe::class, 'new_sales_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
