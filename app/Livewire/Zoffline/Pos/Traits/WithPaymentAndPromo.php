<?php

namespace App\Livewire\Zoffline\Pos\Traits;

use App\Models\Promo;
use Livewire\Attributes\Computed;
use Illuminate\Support\Facades\Auth;

/**
 * @method void applyPromosToCart()
 * @method int subtotal()
 * @method int totalDiscount()
 */
trait WithPaymentAndPromo
{
    // ─── Payment ───────────────────────────────────────────────
    public $useCustomerDeposit = false;
    public $isPartialPaymentAllowed = false;
    public $customDepositAmount = null;
    public $availableCustomerDeposits = [];
    public $availableCustomerDepositTotal = 0;

    // ─── Trade-In (Tukar Tambah GSK -> GSK) ────────────────────
    public $loadedTradeInSellPhoneId = null;
    public $tradeInAmount = 0; // Nilai beli HP lama (appraised_value)
    public $tradeInInfo = null; // Metadata HP lama untuk UI
    public $showTradeInModal = false;
    public $tradeInRefundBankName = '';
    public $tradeInRefundAccountNumber = '';
    public $tradeInRefundAccountName = '';

    #[Computed]
    public function tradeInAppliedAmount(): float
    {
        if (!$this->loadedTradeInSellPhoneId || (float) $this->tradeInAmount <= 0) {
            return 0;
        }
        $loyaltyDiscount = $this->useLoyaltyPoints ? (float) ($this->loyaltyDiscountAmount ?? 0) : 0;
        $depositToUse = (float) $this->depositToUseAmount();
        $netBeforeTradeIn = max(0, (float) $this->subtotal() - (float) $this->totalDiscount() - (float) ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount);

        return min((float) $this->tradeInAmount, $netBeforeTradeIn);
    }

    #[Computed]
    public function tradeInRefundAmount(): float
    {
        if (!$this->loadedTradeInSellPhoneId || (float) $this->tradeInAmount <= 0) {
            return 0;
        }
        return max(0, (float) $this->tradeInAmount - $this->tradeInAppliedAmount());
    }

    #[Computed]
    public function tradeInMode(): string
    {
        if (!$this->loadedTradeInSellPhoneId || (float) $this->tradeInAmount <= 0) {
            return 'none';
        }
        if ($this->tradeInRefundAmount() > 0) {
            return 'downgrade';
        }
        $loyaltyDiscount = $this->useLoyaltyPoints ? (float) ($this->loyaltyDiscountAmount ?? 0) : 0;
        $depositToUse = (float) $this->depositToUseAmount();
        $netBeforeTradeIn = max(0, (float) $this->subtotal() - (float) $this->totalDiscount() - (float) ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount);
        if ($netBeforeTradeIn > (float) $this->tradeInAmount) {
            return 'upgrade';
        }
        return 'even';
    }

    public function updatedUseCustomerDeposit()
    {
        if ($this->useCustomerDeposit) {
            $grandTotalBeforeDeposit = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0));
            $this->customDepositAmount = min($this->availableCustomerDepositTotal, $grandTotalBeforeDeposit);
        } else {
            $this->customDepositAmount = null;
        }

        $this->recalculatePaymentAmount();
    }

    public function updatedCustomDepositAmount()
    {
        // Pastikan tidak melebihi total deposit yang tersedia atau total tagihan
        $grandTotalBeforeDeposit = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0));
        $maxAllowed = min($this->availableCustomerDepositTotal, $grandTotalBeforeDeposit);

        $cleanedAmount = (float) preg_replace('/[^0-9]/', '', (string)$this->customDepositAmount);

        if ($cleanedAmount > $maxAllowed) {
            $this->customDepositAmount = $maxAllowed;
        } elseif ($cleanedAmount < 0 || empty($this->customDepositAmount)) {
            $this->customDepositAmount = 0;
        }

        $this->recalculatePaymentAmount();
    }

    // ─── Loyalty Points ─────────────────────────────────────────
    public $availableLoyaltyPoints = 0;
    public $useLoyaltyPoints = false;
    public $customLoyaltyPoints = null;
    public $loyaltyDiscountAmount = 0;

    public function updatedUseLoyaltyPoints()
    {
        $available = (int) ($this->availableLoyaltyPoints ?? 0);
        if ($this->useLoyaltyPoints && $available >= 50) {
            $pointValue = (int) app(\App\Services\SettingService::class)->get('loyalty_point_value', 100);
            $grandTotalBeforeLoyalty = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0));
            $maxPointsNeeded = (int) floor($grandTotalBeforeLoyalty / max(1, $pointValue));
            $pointsToUse = min($available, $maxPointsNeeded);
            $this->customLoyaltyPoints = $pointsToUse;
            $this->loyaltyDiscountAmount = $pointsToUse * $pointValue;
        } else {
            $this->customLoyaltyPoints = null;
            $this->loyaltyDiscountAmount = 0;
        }

        $this->recalculatePaymentAmount();
    }

    public function updatedCustomLoyaltyPoints()
    {
        $pointValue = (int) app(\App\Services\SettingService::class)->get('loyalty_point_value', 100);
        $grandTotalBeforeLoyalty = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0));
        $maxPointsNeeded = (int) floor($grandTotalBeforeLoyalty / max(1, $pointValue));
        $available = (int) ($this->availableLoyaltyPoints ?? 0);
        $maxAllowed = min($available, $maxPointsNeeded);

        $cleanedPoints = (int) preg_replace('/[^0-9]/', '', (string)$this->customLoyaltyPoints);

        if ($cleanedPoints > $maxAllowed) {
            $this->customLoyaltyPoints = $maxAllowed;
        } elseif ($cleanedPoints < 0 || empty($this->customLoyaltyPoints)) {
            $this->customLoyaltyPoints = 0;
        }

        $this->loyaltyDiscountAmount = (int)$this->customLoyaltyPoints * $pointValue;
        $this->recalculatePaymentAmount();
    }

    protected function recalculatePaymentAmount()
    {
        if ($this->paymentMode !== 'split' && isset($this->payments[0])) {
            $depositToUse = $this->depositToUseAmount();
            $loyaltyDiscount = $this->useLoyaltyPoints ? ($this->loyaltyDiscountAmount ?? 0) : 0;
            $tradeInApplied = $this->tradeInAppliedAmount();
            $remaining = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount - $tradeInApplied);

            // Jika partial payment diizinkan (seperti DP), jangan paksa nominal ke sisa tagihan
            if (!$this->isPartialPaymentAllowed) {
                $this->payments[0]['amount'] = $remaining;
            } else {
                // Di DP, jika user mengecek deposit, kita set nominal tunai/transfer ke 0
                // agar mereka tidak terpaksa membayar sisa tagihan jika hanya ingin pakai deposit
                $this->payments[0]['amount'] = 0;
            }
        }
    }

    public $payments = [
        [
            'category' => '', // 'TUNAI' or 'NON-TUNAI'
            'bank_name' => '', // Selected Bank Group (e.g. BCA, QRIS)
            'payment_method_id' => '',
            'payment_method_rate_id' => '',
            'no_kontrak' => '',
            'amount' => 0,
        ]
    ];
    public $notes = '';
    public $selectedPromos = []; // Menyimpan ID promo yang dipilih
    public $searchPromo = ''; // Menyimpan keyword pencarian promo

    public $paymentMode = null; // 'tunai', 'non-tunai', 'split'
    public $paymentWizardStep = 1; // 1: Mode, 2: Method, 3: MDR & Nominal, 'split_dashboard'
    public $activePaymentIndex = 0;

    public function setPaymentMode($mode)
    {
        $this->paymentMode = $mode;
        $depositToUse = $this->depositToUseAmount();
        $loyaltyDiscount = $this->useLoyaltyPoints ? ($this->loyaltyDiscountAmount ?? 0) : 0;
        $tradeInApplied = $this->tradeInAppliedAmount();
        $remainingTarget = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount - $tradeInApplied);

        if ($mode === 'tunai') {
            $this->payments = [
                [
                    'category' => 'TUNAI',
                    'bank_name' => '',
                    'payment_method_id' => '',
                    'payment_method_rate_id' => '',
                    'no_kontrak' => '',
                    'amount' => $remainingTarget,
                ]
            ];
            $this->activePaymentIndex = 0;
            $this->paymentWizardStep = 2; // Langsung pilih Kas Tunai
        } elseif ($mode === 'non-tunai') {
            $this->payments = [
                [
                    'category' => 'NON-TUNAI',
                    'bank_name' => '',
                    'payment_method_id' => '',
                    'payment_method_rate_id' => '',
                    'no_kontrak' => '',
                    'amount' => $remainingTarget,
                ]
            ];
            $this->activePaymentIndex = 0;
            $this->paymentWizardStep = 1.5; // Pilih Bank Group dulu
        } elseif ($mode === 'split') {
            $this->payments = [];
            $this->paymentWizardStep = 'split_dashboard';
        }
    }

    public function addSplitPayment($category) // 'TUNAI' or 'NON-TUNAI'
    {
        $depositToUse = $this->depositToUseAmount();
        $loyaltyDiscount = $this->useLoyaltyPoints ? ($this->loyaltyDiscountAmount ?? 0) : 0;
        $tradeInApplied = $this->tradeInAppliedAmount();
        $remaining = max(0, ($this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount - $tradeInApplied) - $this->paymentsTotalBase());
        $this->payments[] = [
            'category' => $category,
            'bank_name' => '',
            'payment_method_id' => '',
            'payment_method_rate_id' => '',
            'no_kontrak' => '',
            'amount' => 0,
        ];
        $this->activePaymentIndex = count($this->payments) - 1;

        if ($category === 'NON-TUNAI') {
            $this->paymentWizardStep = 1.5; // Pilih Bank Group dulu
        } else {
            $this->paymentWizardStep = 2; // Langsung pilih metode Tunai
        }
    }

    public function selectBankGroup($bankName)
    {
        $this->payments[$this->activePaymentIndex]['bank_name'] = $bankName;
        $this->paymentWizardStep = 2; // Lanjut ke pemilihan metode
    }

    public function selectPaymentMethod($methodId)
    {
        $this->payments[$this->activePaymentIndex]['payment_method_id'] = $methodId;
        $this->payments[$this->activePaymentIndex]['payment_method_rate_id'] = ''; // reset rate
        
        $this->checkPromoPaymentMethodCompatibility();
        
        $this->paymentWizardStep = 3;
    }

    public function savePaymentLine()
    {
        if ($this->paymentMode === 'split') {
            $this->paymentWizardStep = 'split_dashboard';
        }
    }

    public function prevPaymentWizardStep()
    {
        if ($this->paymentWizardStep === 3) {
            if (isset($this->payments[$this->activePaymentIndex])) {
                $this->payments[$this->activePaymentIndex]['payment_method_id'] = '';
                $this->payments[$this->activePaymentIndex]['payment_method_rate_id'] = '';
            }
            $this->paymentWizardStep = 2;
        } elseif ($this->paymentWizardStep === 2) {
            $cat = $this->payments[$this->activePaymentIndex]['category'] ?? '';
            if ($cat === 'NON-TUNAI') {
                $this->payments[$this->activePaymentIndex]['bank_name'] = '';
                $this->paymentWizardStep = 1.5; // Mundur ke Pilih Bank Group
            } else {
                if ($this->paymentMode === 'split') {
                    if (empty($this->payments[$this->activePaymentIndex]['payment_method_id'])) {
                        unset($this->payments[$this->activePaymentIndex]);
                        $this->payments = array_values($this->payments);
                    }
                    $this->paymentWizardStep = 'split_dashboard';
                } else {
                    $this->paymentMode = null;
                    $this->payments = [
                        [
                            'category' => '',
                            'bank_name' => '',
                            'payment_method_id' => '',
                            'payment_method_rate_id' => '',
                            'no_kontrak' => '',
                            'amount' => 0,
                        ]
                    ];
                    $this->paymentWizardStep = 1;
                }
            }
        } elseif ($this->paymentWizardStep == 1.5) {
            if ($this->paymentMode === 'split') {
                if (empty($this->payments[$this->activePaymentIndex]['payment_method_id'])) {
                    unset($this->payments[$this->activePaymentIndex]);
                    $this->payments = array_values($this->payments);
                }
                $this->paymentWizardStep = 'split_dashboard';
            } else {
                $this->paymentMode = null;
                $this->payments = [
                    [
                        'category' => '',
                        'bank_name' => '',
                        'payment_method_id' => '',
                        'payment_method_rate_id' => '',
                        'no_kontrak' => '',
                        'amount' => 0,
                    ]
                ];
                $this->paymentWizardStep = 1;
            }
        } elseif ($this->paymentWizardStep === 'split_dashboard') {
            $this->paymentMode = null;
            $this->payments = [
                [
                    'category' => '',
                    'bank_name' => '',
                    'payment_method_id' => '',
                    'payment_method_rate_id' => '',
                    'no_kontrak' => '',
                    'amount' => 0,
                ]
            ];
            $this->paymentWizardStep = 1;
        }
    }

    #[Computed]
    public function paymentsTotalBase()
    {
        return collect($this->payments)->sum(fn($p) => (float) preg_replace('/[^0-9]/', '', (string)($p['amount'] ?? 0)));
    }

    #[Computed]
    public function depositToUseAmount()
    {
        if (!$this->useCustomerDeposit) return 0;

        if ($this->customDepositAmount !== null) {
            return (float) preg_replace('/[^0-9]/', '', (string)$this->customDepositAmount);
        }

        $grandTotalBeforeDeposit = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0));
        return min($this->availableCustomerDepositTotal, $grandTotalBeforeDeposit);
    }

    #[Computed]
    public function isPaymentsValid()
    {
        $totalPaid = 0;
        $depositToUse = $this->depositToUseAmount();
        $loyaltyDiscount = $this->useLoyaltyPoints ? ($this->loyaltyDiscountAmount ?? 0) : 0;
        $tradeInApplied = $this->tradeInAppliedAmount();
        $grandTotal = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount - $tradeInApplied);

        if ($grandTotal == 0) {
            // Khusus Trade-In Downgrade (ada kelebihan bayar ke customer), rekening tujuan Finance wajib terisi
            if ($this->tradeInRefundAmount() > 0) {
                return !empty(trim((string) $this->tradeInRefundBankName))
                    && !empty(trim((string) $this->tradeInRefundAccountNumber))
                    && !empty(trim((string) $this->tradeInRefundAccountName));
            }
            return true;
        }

        foreach ($this->payments as $p) {
            // Jika kategori kosong, invalid
            if (empty($p['category'])) {
                return false;
            }

            // Jika ada baris yang belum dipilih payment method-nya
            if (empty($p['payment_method_id'])) {
                return false;
            }

            // Jika Non-Tunai, harus punya rate
            if ($p['category'] === 'NON-TUNAI' && empty($p['payment_method_rate_id'])) {
                // Kecuali Transfer mungkin tidak ada rate, tapi asumsikan harus ada untuk bank
                $pm = \App\Models\PaymentMethod::find($p['payment_method_id']);
                if ($pm && $pm->rates()->where('is_active', true)->count() > 0 && empty($p['payment_method_rate_id'])) {
                    return false;
                }
            }
            if ($p['category'] === 'NON-TUNAI' && strtoupper($p['bank_name'] ?? '') === 'FINANCE') {
                if (empty($p['no_kontrak'])) {
                    return false;
                }
            }
            $totalPaid += (float) preg_replace('/[^0-9]/', '', (string)($p['amount'] ?? 0));
        }

        return abs($grandTotal - $totalPaid) < 0.01;
    }

    public function addPaymentRow()
    {
        $depositToUse = $this->depositToUseAmount();
        $loyaltyDiscount = $this->useLoyaltyPoints ? ($this->loyaltyDiscountAmount ?? 0) : 0;
        $tradeInApplied = $this->tradeInAppliedAmount();
        $remaining = max(0, ($this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount - $tradeInApplied) - $this->paymentsTotalBase());
        $this->payments[] = [
            'category' => '',
            'bank_name' => '',
            'payment_method_id' => '',
            'payment_method_rate_id' => '',
            'no_kontrak' => '',
            'amount' => $remaining,
        ];
    }

    public function removePaymentRow($index)
    {
        if ($this->paymentMode === 'split' || count($this->payments) > 1) {
            unset($this->payments[$index]);
            $this->payments = array_values($this->payments);
            $this->syncSinglePaymentAmount();
        }
    }

    public function autofillRemaining($index)
    {
        $totalOther = 0;
        foreach ($this->payments as $i => $p) {
            if ($i !== $index) {
                $totalOther += (int)$p['amount'];
            }
        }
        $depositToUse = $this->depositToUseAmount();
        $loyaltyDiscount = $this->useLoyaltyPoints ? ($this->loyaltyDiscountAmount ?? 0) : 0;
        $tradeInApplied = $this->tradeInAppliedAmount();
        $target = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount - $tradeInApplied);
        $this->payments[$index]['amount'] = max(0, $target - $totalOther);
    }

    public function syncSinglePaymentAmount()
    {
        if ($this->paymentMode === 'split') {
            return;
        }

        if (count($this->payments) === 1) {
            $depositToUse = $this->depositToUseAmount();
            $loyaltyDiscount = $this->useLoyaltyPoints ? ($this->loyaltyDiscountAmount ?? 0) : 0;
            $tradeInApplied = $this->tradeInAppliedAmount();
            $this->payments[0]['amount'] = max(0, $this->subtotal() - (int)$this->totalDiscount() - ($this->soPaidAmount ?? 0) - $depositToUse - $loyaltyDiscount - $tradeInApplied);
        }
    }

    public function getMdrPercentage($payment)
    {
        $pmId = $payment['payment_method_id'] ?? null;
        $rateId = $payment['payment_method_rate_id'] ?? null;

        if (!$pmId) return 0;

        if ($rateId) {
            $rate = \App\Models\PaymentMethodRate::find($rateId);
            return $rate ? (float) $rate->mdr_percentage : 0;
        }

        $pm = \App\Models\PaymentMethod::find($pmId);
        return $pm ? (float) $pm->mdr_percentage : 0;
    }

    #[Computed]
    public function cashPaymentMethods()
    {
        $user = Auth::user();
        $businessUnitId = method_exists($user, 'getActiveBusinessUnitId') ? $user->getActiveBusinessUnitId() : ($user->business_unit_id ?? 1);
        $warehouseName = $user->warehouse ? trim(strtolower($user->warehouse->name)) : null;

        $methods = \App\Models\PaymentMethod::where('is_active', true)
            ->where('category', 'TUNAI')
            ->where(function ($query) use ($businessUnitId) {
                $query->where('business_unit_id', $businessUnitId)
                    ->orWhereNull('business_unit_id');
            })
            ->get();

        if ($warehouseName) {
            return $methods->filter(function ($method) use ($warehouseName) {
                $methodNameLower = strtolower(trim($method->name));

                // Pengecualian: Selalu tampilkan jika namanya mengandung 'tukar tambah'
                if (str_contains($methodNameLower, 'tukar tambah')) {
                    return true;
                }

                // Ekstrak nama lokasi dari payment method (contoh: "Tunai Banjarbaru" -> "banjarbaru")
                $methodLocation = trim(str_replace('tunai', '', $methodNameLower));

                if (empty($methodLocation)) return false;

                // Gunakan str_contains agar "gsk - banjarbaru" bisa cocok dengan "banjarbaru"
                return str_contains($warehouseName, $methodLocation);
            })->values();
        }

        return $methods;
    }

    #[Computed]
    public function nonCashPaymentMethods()
    {
        $user = Auth::user();
        $businessUnitId = method_exists($user, 'getActiveBusinessUnitId') ? $user->getActiveBusinessUnitId() : ($user->business_unit_id ?? 1);

        return \App\Models\PaymentMethod::where('is_active', true)
            ->where('category', 'NON-TUNAI')
            ->where(function ($query) use ($businessUnitId) {
                $query->where('business_unit_id', $businessUnitId)
                    ->orWhereNull('business_unit_id');
            })
            ->get();
    }

    #[Computed]
    public function nonCashBankGroups()
    {
        return $this->nonCashPaymentMethods()
            ->pluck('bank_name')
            ->filter()
            ->unique()
            ->values()
            ->toArray();
    }
    public function checkPromoPaymentMethodCompatibility()
    {
        if (empty($this->selectedPromos)) return;

        $promos = \App\Models\Promo::with('paymentMethods')->whereIn('id', $this->selectedPromos)->get();
        $usedPaymentMethodIds = collect($this->payments)
            ->pluck('payment_method_id')
            ->filter()
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->toArray();

        if (empty($usedPaymentMethodIds)) return;

        $invalidPromos = [];
        foreach ($promos as $promo) {
            if ($promo->paymentMethods->isEmpty()) {
                continue;
            }

            // Pada mode split dengan allow_split_payment aktif, jangan lepas promo di tengah input baris pembayaran.
            // Validasi akhir dilakukan saat tombol Checkout ditekan.
            if ($this->paymentMode === 'split' && $promo->allow_split_payment) {
                continue;
            }

            if (!$promo->isCompatibleWithPaymentMethods($usedPaymentMethodIds)) {
                $invalidPromos[] = $promo->id;
                $this->dispatch('toast', title: 'Promo Dilepas', message: $promo->getPaymentMethodRestrictionMessage(), type: 'warning');
            }
        }

        if (!empty($invalidPromos)) {
            $this->selectedPromos = array_values(array_diff($this->selectedPromos, $invalidPromos));
            $this->applyPromosToCart();
            $this->syncSinglePaymentAmount();
        }
    }
}
