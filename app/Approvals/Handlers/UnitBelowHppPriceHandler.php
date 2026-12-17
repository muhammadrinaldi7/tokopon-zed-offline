<?php

namespace App\Approvals\Handlers;

use App\Approvals\Contracts\ApprovalHandlerInterface;
use App\Models\ApprovalRequest;
use App\Models\ProductSerialNumber;
use App\Models\SellPhone;
use Exception;

class UnitBelowHppPriceHandler implements ApprovalHandlerInterface
{
    public function handleApproved(ApprovalRequest $request, array $params = []): void
    {
        $sn = $request->approvable instanceof ProductSerialNumber
            ? $request->approvable
            : ProductSerialNumber::find($request->payload['product_serial_number_id'] ?? null);

        if (!$sn) {
            throw new Exception("Data Serial Number untuk approval #{$request->id} tidak ditemukan.");
        }

        $proposedPrice = (float) ($request->payload['proposed_sell_price'] ?? 0);
        if ($proposedPrice <= 0) {
            throw new Exception("Nominal harga jual pengajuan pada approval #{$request->id} tidak valid.");
        }

        $notes = trim((string) ($request->payload['price_notes'] ?? ''));
        if ($notes === '') {
            $notes = trim((string) ($request->reason ?? 'Disetujui di bawah HPP'));
        }

        $sn->update([
            'sell_price' => $proposedPrice,
            'price_notes' => $notes,
            'sell_price_updated_by' => $request->requested_by,
            'sell_price_updated_at' => now(),
        ]);

        $buId = (int) ($request->business_unit_id ?: $sn->business_unit_id);
        if ($buId > 0 && !empty($sn->serial_number)) {
            SellPhone::where('imei', $sn->serial_number)
                ->where('business_unit_id', $buId)
                ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
                ->latest('id')
                ->limit(1)
                ->update(['target_sell_price' => $proposedPrice]);
        }
    }

    public function handleRejected(ApprovalRequest $request, array $params = []): void
    {
        // Penolakan menjaga harga jual lama tetap utuh (tidak menerapkan harga di bawah HPP).
    }
}
