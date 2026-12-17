<?php

namespace App\Services;

use App\Approvals\Contracts\ApprovalHandlerInterface;
use App\Approvals\Handlers\CustomCashbackHandler;
use App\Approvals\Handlers\OrderCancellationHandler;
use App\Approvals\Handlers\SellPhoneApprovalHandler;
use App\Approvals\Handlers\WarrantyExtensionHandler;
use App\Approvals\Handlers\StockAdjustmentApprovalHandler;
use App\Approvals\Handlers\StockOpnameApprovalHandler;
use App\Approvals\Handlers\WarrantyReplacementHandler;
use App\Approvals\Handlers\WarrantyReplacementRollbackHandler;
use App\Approvals\Handlers\WarrantyReplacementPriceCorrectionHandler;
use App\Approvals\Handlers\WarrantyExtraClaimHandler;
use App\Approvals\Handlers\SwitchWarrantyApprovalHandler;
use App\Approvals\Handlers\UnitBelowHppPriceHandler;
use App\Approvals\Handlers\UnitSellPriceApprovalHandler;
use App\Http\Controllers\ApprovalController;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\ProductSerialNumber;
use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ApprovalService
{
    /**
     * Peta handler untuk setiap jenis request approval.
     */
    protected array $handlers = [
        'ORDER_CANCELLATION'   => OrderCancellationHandler::class,
        'cancellation'         => OrderCancellationHandler::class,
        'SELL_PHONE_APPROVAL'  => SellPhoneApprovalHandler::class,
        'WARRANTY_EXTENSION'                   => WarrantyExtensionHandler::class,
        'WARRANTY_EXTRA_CLAIM'                 => WarrantyExtraClaimHandler::class,
        'WARRANTY_REPLACEMENT'                 => WarrantyReplacementHandler::class,
        'WARRANTY_REPLACEMENT_ROLLBACK'        => WarrantyReplacementRollbackHandler::class,
        'WARRANTY_REPLACEMENT_PRICE_CORRECTION'=> WarrantyReplacementPriceCorrectionHandler::class,
        'CUSTOM_CASHBACK'      => CustomCashbackHandler::class,
        'STOCK_OPNAME_REPORT'  => StockOpnameApprovalHandler::class,
        'STOCK_ADJUSTMENT'     => StockAdjustmentApprovalHandler::class,
        'SWITCH_WARRANTY'      => SwitchWarrantyApprovalHandler::class,
        'UNIT_BELOW_HPP_PRICE' => UnitBelowHppPriceHandler::class,
        'UNIT_SELL_PRICE'      => UnitSellPriceApprovalHandler::class,
    ];

    /**
     * Mengambil daftar aturan approval yang cocok secara hierarkis (Spesifik BU -> Global Fallback).
     */
    public function resolveRules(string $module, ?int $businessUnitId = null, ?float $amount = null, ?int $branchId = null): Collection
    {
        $module = ($module === 'cancellation') ? 'ORDER_CANCELLATION' : $module;

        // 1. Coba cari aturan spesifik untuk Business Unit terkait
        if ($businessUnitId) {
            $buRules = ApprovalRule::with('role')
                ->where('module', $module)
                ->where('business_unit_id', $businessUnitId)
                ->when($amount !== null, function ($q) use ($amount) {
                    $q->where('min_amount', '<=', $amount)
                        ->where(function ($sq) use ($amount) {
                            $sq->whereNull('max_amount')->orWhere('max_amount', '>=', $amount);
                        });
                })
                ->when($branchId !== null, function ($q) use ($branchId) {
                    $q->where(function ($sq) use ($branchId) {
                        $sq->whereNull('branch_id')->orWhere('branch_id', $branchId);
                    });
                })
                ->orderBy('level', 'asc')
                ->get();

            if ($buRules->isNotEmpty()) {
                return $buRules;
            }
        }

        // 2. Fallback: Ambil aturan Global Default (business_unit_id IS NULL)
        $globalRules = ApprovalRule::with('role')
            ->where('module', $module)
            ->whereNull('business_unit_id')
            ->when($amount !== null, function ($q) use ($amount) {
                $q->where('min_amount', '<=', $amount)
                    ->where(function ($sq) use ($amount) {
                        $sq->whereNull('max_amount')->orWhere('max_amount', '>=', $amount);
                    });
            })
            ->when($branchId !== null, function ($q) use ($branchId) {
                $q->where(function ($sq) use ($branchId) {
                    $sq->whereNull('branch_id')->orWhere('branch_id', $branchId);
                });
            })
            ->orderBy('level', 'asc')
            ->get();

        if ($globalRules->isNotEmpty()) {
            return $globalRules;
        }

        // 3. Fallback modul turunan Warranty Replacement -> WARRANTY_REPLACEMENT -> ORDER_CANCELLATION
        if (in_array($module, ['WARRANTY_REPLACEMENT_ROLLBACK', 'WARRANTY_REPLACEMENT_PRICE_CORRECTION'], true)) {
            $fallback = $this->resolveRules('WARRANTY_REPLACEMENT', $businessUnitId, $amount, $branchId);
            if ($fallback->isNotEmpty()) {
                return $fallback;
            }
            return $this->resolveRules('ORDER_CANCELLATION', $businessUnitId, $amount, $branchId);
        }

        return $globalRules;
    }

    /**
     * Menghitung level tertinggi yang dibutuhkan untuk modul & konteks transaksi.
     */
    public function getRequiredLevel(string $module, ?int $businessUnitId = null, ?float $amount = null, ?int $branchId = null): int
    {
        $rules = $this->resolveRules($module, $businessUnitId, $amount, $branchId);
        return (int) ($rules->max('level') ?? 0);
    }

    /**
     * Mengecek apakah modul memiliki aturan approval aktif (BU spesifik atau Global fallback) tanpa memandang nominal.
     */
    public function hasActiveRulesForModule(string $module, ?int $businessUnitId = null, ?int $branchId = null): bool
    {
        return $this->resolveRules($module, $businessUnitId, null, $branchId)->isNotEmpty();
    }

    /**
     * Mengambil spesifik rule untuk level tertentu dengan prioritas BU -> Global.
     */
    public function getRuleForLevel(string $module, int $level, ?int $businessUnitId = null): ?ApprovalRule
    {
        $module = ($module === 'cancellation') ? 'ORDER_CANCELLATION' : $module;

        if ($businessUnitId) {
            $rule = ApprovalRule::with('role')
                ->where('module', $module)
                ->where('level', $level)
                ->where('business_unit_id', $businessUnitId)
                ->first();

            if ($rule) {
                return $rule;
            }
        }

        return ApprovalRule::with('role')
            ->where('module', $module)
            ->where('level', $level)
            ->whereNull('business_unit_id')
            ->first();
    }

    /**
     * Membuat request approval baru secara terpusat dan aman.
     */
    public function createRequest(array $data): ApprovalRequest
    {
        $approvable = $data['approvable'] ?? null;
        $requestType = $data['request_type'];
        $requestedBy = $data['requested_by'] ?? Auth::id();
        if ($requestedBy instanceof User) {
            $requestedBy = $requestedBy->id;
        }

        // Resolusi Business Unit
        $businessUnitId = $data['business_unit_id'] ?? null;
        if (!$businessUnitId && $approvable && isset($approvable->business_unit_id)) {
            $businessUnitId = $approvable->business_unit_id;
        }
        if (!$businessUnitId) {
            $user = User::find($requestedBy);
            $businessUnitId = $user ? $user->getActiveBusinessUnitId() : 1;
        }

        // Resolusi Branch
        $branchId = $data['branch_id'] ?? null;
        if (!$branchId && $approvable && isset($approvable->branch_id)) {
            $branchId = $approvable->branch_id;
        }
        if (!$branchId) {
            $user = User::find($requestedBy);
            $branchId = $user?->branch_id;
        }

        $totalAmount = isset($data['total_amount']) ? (float) $data['total_amount'] : null;

        // Hitung level yang dibutuhkan
        $requiredLevel = $data['required_level'] ?? $this->getRequiredLevel($requestType, $businessUnitId, $totalAmount, $branchId);
        if ($requiredLevel <= 0) {
            $requiredLevel = 1; // Minimal 1 level jika ada approval
        }

        $approvableType = $approvable instanceof Model ? get_class($approvable) : ($data['approvable_type'] ?? User::class);
        $approvableId = $approvable instanceof Model ? $approvable->getKey() : ($data['approvable_id'] ?? $requestedBy);

        $request = ApprovalRequest::create([
            'approvable_type'  => $approvableType,
            'approvable_id'    => $approvableId,
            'request_type'     => $requestType,
            'requested_by'     => $requestedBy,
            'business_unit_id' => $businessUnitId,
            'branch_id'        => $branchId,
            'total_amount'     => $totalAmount,
            'reason'           => $data['reason'] ?? null,
            'payload'          => $data['payload'] ?? null,
            'status'           => 'PENDING',
            'required_level'   => $requiredLevel,
            'current_level'    => 0,
        ]);

        // Pemicu notifikasi Telegram n8n (non-blocking jika error webhook/role)
        try {
            ApprovalController::sendTelegramNotification($request);
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim notifikasi Telegram untuk ApprovalRequest #{$request->id}: " . $e->getMessage());
        }

        return $request;
    }

    /**
     * Membuat pengajuan approval penetapan harga jual unit (UNIT_SELL_PRICE) secara konsisten.
     */
    public function createUnitSellPriceRequest(
        ProductSerialNumber $sn,
        float $proposedPrice,
        float $effectiveHpp,
        ?string $notes,
        ?int $requestedBy,
        int $businessUnitId,
        ?int $branchId,
        int $requiredLevel,
        bool $cancelPending = true
    ): ApprovalRequest {
        if ($cancelPending) {
            ApprovalRequest::where('approvable_type', ProductSerialNumber::class)
                ->where('approvable_id', $sn->id)
                ->whereIn('request_type', ['UNIT_BELOW_HPP_PRICE', 'UNIT_SELL_PRICE'])
                ->where('status', 'PENDING')
                ->update([
                    'status' => 'REJECTED',
                    'reason' => 'Digantikan oleh pengajuan harga baru.',
                ]);
        }

        $sn->loadMissing(['productAccurate', 'warehouse']);
        $productName = (string) ($sn->productAccurate?->name ?? $sn->product_name ?? $sn->item_no ?? 'Unit Second');
        $margin = $effectiveHpp > 0 ? ($proposedPrice - $effectiveHpp) : 0.0;
        $marginText = $effectiveHpp > 0
            ? ' (Margin ' . ($margin >= 0 ? '+' : '-') . 'Rp ' . number_format(abs($margin), 0, ',', '.') . ')'
            : '';

        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
        $reasonSummary = "Pengajuan Penetapan Harga Jual Unit (IMEI)\n"
            . "Produk: {$productName} ({$sn->item_no})\n"
            . "IMEI: {$sn->serial_number}\n"
            . "HPP: " . ($effectiveHpp > 0 ? ('Rp ' . number_format($effectiveHpp, 0, ',', '.')) : 'Belum ada HPP') . "\n"
            . "Harga Jual Diajukan: Rp " . number_format($proposedPrice, 0, ',', '.') . $marginText
            . ($cleanNotes ? "\nCatatan: {$cleanNotes}" : '');

        return $this->createRequest([
            'approvable'       => $sn,
            'request_type'     => 'UNIT_SELL_PRICE',
            'requested_by'     => $requestedBy,
            'business_unit_id' => $businessUnitId,
            'branch_id'        => $branchId,
            'total_amount'     => $proposedPrice,
            'required_level'   => $requiredLevel,
            'reason'           => $reasonSummary,
            'payload'          => [
                'product_serial_number_id' => $sn->id,
                'serial_number'            => $sn->serial_number,
                'item_no'                  => $sn->item_no,
                'product_name'             => $productName,
                'warehouse_name'           => $sn->warehouse?->name,
                'hpp'                      => $effectiveHpp,
                'proposed_sell_price'      => $proposedPrice,
                'price_notes'              => $cleanNotes,
            ],
        ]);
    }

    /**
     * Mengambil instance handler yang sesuai untuk request_type.
     */
    public function getHandler(string $requestType): ApprovalHandlerInterface
    {
        if (!isset($this->handlers[$requestType])) {
            throw new Exception("Handler untuk tipe approval '{$requestType}' belum terdaftar.");
        }

        return app($this->handlers[$requestType]);
    }
}
