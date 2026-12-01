<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarrantyReplacementResetLog extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'previous_price' => 'decimal:2',
        'new_price' => 'decimal:2',
        'previous_diff' => 'decimal:2',
        'new_diff' => 'decimal:2',
        'is_finance_order' => 'boolean',
        'deleted_accurate_docs_snapshot' => 'array',
        'created_accurate_docs_snapshot' => 'array',
    ];

    public function claim()
    {
        return $this->belongsTo(WarrantyClaim::class, 'warranty_claim_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function approvalRequest()
    {
        return $this->belongsTo(ApprovalRequest::class, 'approval_request_id');
    }
}
