<?php

namespace App\Approvals\Handlers;

use App\Approvals\Contracts\ApprovalHandlerInterface;
use App\Models\ApprovalRequest;
use App\Models\WarrantyClaim;
use App\Services\WarrantyReplacementLifecycleService;
use Exception;
use Illuminate\Support\Facades\Auth;

class WarrantyReplacementRollbackHandler implements ApprovalHandlerInterface
{
    public function handleApproved(ApprovalRequest $request, array $params = []): void
    {
        /** @var WarrantyClaim|null $claim */
        $claim = $request->approvable;
        if (!$claim instanceof WarrantyClaim) {
            throw new Exception("Data Klaim Garansi tidak ditemukan untuk approval #{$request->id}.");
        }

        $reason = trim((string) ($request->reason ?: ($request->payload['reason'] ?? 'Pembatalan / Rollback Ganti Unit')));
        $actorId = (int) ($request->requested_by ?: Auth::id() ?: 1);
        $approvedById = Auth::id() ?: $actorId;

        app(WarrantyReplacementLifecycleService::class)->rollbackReplacement(
            $claim,
            $reason,
            $actorId,
            $approvedById,
            $request->id
        );
    }

    public function handleRejected(ApprovalRequest $request, array $params = []): void
    {
        // Tidak ada perubahan data saat pengajuan rollback ditolak.
    }
}
