<?php

namespace App\Approvals\Handlers;

use App\Approvals\Contracts\ApprovalHandlerInterface;
use App\Models\ApprovalRequest;
use App\Models\WarrantyClaim;
use App\Services\WarrantyReplacementLifecycleService;
use Exception;
use Illuminate\Support\Facades\Auth;

class WarrantyReplacementPriceCorrectionHandler implements ApprovalHandlerInterface
{
    public function handleApproved(ApprovalRequest $request, array $params = []): void
    {
        /** @var WarrantyClaim|null $claim */
        $claim = $request->approvable;
        if (!$claim instanceof WarrantyClaim) {
            throw new Exception("Data Klaim Garansi tidak ditemukan untuk approval #{$request->id}.");
        }

        $payload = $request->payload ?? [];
        $newPrice = (float) ($payload['new_price'] ?? 0);
        $paymentRows = is_array($payload['payment_rows'] ?? null) ? $payload['payment_rows'] : [];
        $reason = trim((string) ($request->reason ?: ($payload['reason'] ?? 'Koreksi Harga Ganti Unit')));
        $actorId = (int) ($request->requested_by ?: Auth::id() ?: 1);
        $approvedById = Auth::id() ?: $actorId;

        app(WarrantyReplacementLifecycleService::class)->correctReplacementPrice(
            $claim,
            $newPrice,
            $paymentRows,
            $reason,
            $actorId,
            $approvedById,
            $request->id
        );
    }

    public function handleRejected(ApprovalRequest $request, array $params = []): void
    {
        // Tidak ada perubahan data saat pengajuan koreksi harga ditolak.
    }
}
