<?php

namespace App\Livewire\Zoffline\SellPhone;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;

use App\Models\User;
use App\Support\ImeiValidator;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToRetrieveMetadata;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Computed;
use Livewire\WithFileUploads;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class SellPhone extends Component
{
    use ResolvesWorkspaceLayout, WithFileUploads;

    // KEPERLUAN DATA USER DI FL
    public $name;
    public $mobilePhone;
    public $email;
    public $domisili;

    public $account_number;
    public $account_name;

    public $bank_name;
    public $selectedBankId = null;

    // Mode Tukar Tambah (Trade-In GSK -> GSK)
    public bool $isTradeIn = false;

    // FL Customer Search
    public $isNewCustomer = true;
    public $searchCustomer = '';
    public $selectedCustomerId = null;
    public $needsBankInfo = false;

    // Customer Auto-Detection & Preview
    public $existingUserId = null;
    public $isExistingUserFound = false;
    public $existingUserPreview = null;

    // Customer Update Confirmation Modal
    public $showConfirmUpdateCustomerModal = false;
    public $customerDiff = [];
    public $isCustomerUpdateConfirmed = false;

    // Tenaga Penjualan (Sales)
    public $selected_sales_id = null;
    public $searchSales = '';
    public $selectedSalesName = '';

    // END KEPERLUAN DATA USER DI FL

    public $selected_brand_id;
    public $selected_categoryName;
    public $selected_proyek;
    public $selected_model_name;

    // For calculation
    public $device_rules = [];
    public $selected_rules = [];
    public $final_price = 0;
    public $calculated_price = 0;
    public $is_price_adjusted = false;
    public $target_sell_price = '';

    // Fallback notes
    public $old_phone_additional_note;
    public $catatan_harga = '';
    public $photos = [];
    public $photo_depan;
    public $photo_belakang;
    public $photo_kiri;
    public $photo_kanan;
    public $photo_atas;
    public $photo_bawah;
    public $photo_box;
    public $photo_kelengkapan;

    // Temporary properties for UI dropdowns
    public $available_categories = [];
    public $available_proyek = [];
    public $available_models = [];
    public $brands = []; // Cache brands agar tidak query ulang di render()
    public $base_price = 0;
    public $selected_tier_name = null;

    // QC Kelayakan (Step 2 Baru)
    public $imei = '';
    public ?array $imeiValidation = null;
    public bool $imeiOverrideConfirmed = false;
    public $qc_template = null;
    public $qc_results = [];
    public $qc_notes = '';
    public $qc_verdict = ''; // pass, conditional, fail
    public $qc_max_weight_threshold = 3;

    public function mount()
    {
        // Cache brands yang memiliki produk selain proyek ACCESSORIES
        $accurateBrands = \App\Models\ProductAccurate::where('business_unit_id', 2)
            ->whereNotNull('brandName')
            ->where('brandName', '!=', '')
            ->where(function ($query) {
                $query->whereNull('proyek')
                    ->orWhereRaw("UPPER(proyek) NOT LIKE '%ACCESSORIES%'");
            })
            ->select('brandName')
            ->distinct()
            ->orderBy('brandName')
            ->pluck('brandName');

        $this->brands = $accurateBrands->map(function ($name) {
            return (object) ['id' => $name, 'name' => $name];
        });

        // Terapkan data dari halaman Estimasi Harga Beli (jika ada).
        $prefill = session()->pull('estimator_prefill');
        if (is_array($prefill)) {
            $this->applyEstimatorPrefill($prefill);
        }
    }

    /**
     * Isi otomatis model & kondisi dari halaman Estimasi Harga Beli.
     */
    private function applyEstimatorPrefill(array $prefill): void
    {
        $brand = trim((string) ($prefill['brand'] ?? ''));
        $model = trim((string) ($prefill['model'] ?? ''));

        if ($brand === '' || $model === '' || $brand === '-') {
            return;
        }

        $this->selected_brand_id = $brand;
        $this->updatedSelectedBrandId();

        $this->selected_categoryName = ($prefill['category'] ?? null) !== '-' ? ($prefill['category'] ?? null) : null;
        $this->updatedSelectedCategoryName();

        $proyek = $prefill['proyek'] ?? null;
        $this->selected_proyek = ($proyek && $proyek !== '-') ? $proyek : null;
        $this->updatedSelectedProyek();

        $this->selected_model_name = $model;
        $this->updatedSelectedModelName();

        if (empty($this->device_rules)) {
            return;
        }

        // Petakan ulang rule key dari estimasi ke struktur selected_rules SellPhone.
        $rulesByKey = collect($this->device_rules)->keyBy('key');
        $selected = [];

        foreach (($prefill['rules'] ?? []) as $ruleKey) {
            $rule = $rulesByKey->get($ruleKey);

            if (! $rule) {
                continue;
            }

            if (! empty($rule['is_multiple'])) {
                $selected[$ruleKey] = true;
            } else {
                $selected[$rule['category']] = $ruleKey;
            }
        }

        $this->selected_rules = $selected;
        $this->calculatePrice();

        $this->dispatch(
            'toast',
            title: 'Estimasi Diterapkan',
            message: 'Model dan kondisi dari simulasi sudah terisi otomatis. Lanjutkan verifikasi IMEI & QC fisik.',
            type: 'success'
        );
    }

    #[Computed]
    public function isFinanceRiskBrand(): bool
    {
        $brand = strtoupper(trim($this->selected_brand_id ?? ''));
        if (empty($brand) && !empty($this->selected_model_name)) {
            $brand = strtoupper(trim(\App\Models\ProductAccurate::where('business_unit_id', 2)
                ->where('name', $this->selected_model_name)
                ->value('brandName') ?? ''));
        }
        return in_array($brand, ['OPPO', 'SAMSUNG', 'VIVO']);
    }

    #[Computed]
    public function salesResults()
    {
        if (strlen($this->searchSales) < 2) return [];

        $user = Auth::user();
        $businessUnitId = $user ? $user->getActiveBusinessUnitId() : 2;

        return \App\Models\Employe::active()
            ->where(function ($q) use ($businessUnitId) {
                $q->where('business_unit_id', $businessUnitId)
                    ->orWhereNull('business_unit_id');
            })
            ->with('branch')
            ->where(function ($q) {
                if (Auth::user()?->branch_id) {
                    $q->where('branch_id', Auth::user()->branch_id)
                        ->orWhereNull('branch_id');
                }
            })
            ->where(function ($q) {
                $q->where('name', 'like', '%' . $this->searchSales . '%')
                    ->orWhere('employee_no', 'like', '%' . $this->searchSales . '%');
            })->take(10)->get();
    }

    public function selectSales($id)
    {
        $sales = \App\Models\Employe::find($id);
        if ($sales) {
            $this->selected_sales_id = $sales->id;
            $this->selectedSalesName = $sales->name . ($sales->employee_no ? ' (' . $sales->employee_no . ')' : '');
        }
        $this->searchSales = '';
    }

    public function clearSelectedSales()
    {
        $this->selected_sales_id = null;
        $this->selectedSalesName = '';
        $this->searchSales = '';
    }

    #[Computed]
    public function customerResults()
    {
        if (strlen($this->searchCustomer) < 2) return [];

        return User::whereHas('roles', function ($q) {
            $q->where('name', 'user');
        })->where(function ($q) {
            $q->where('name', 'like', '%' . $this->searchCustomer . '%')
                ->orWhere('email', 'like', '%' . $this->searchCustomer . '%')
                ->orWhereHas('profile', function ($q2) {
                    $q2->where('phone_number', 'like', '%' . $this->searchCustomer . '%');
                });
        })->take(5)->get();
    }

    public function selectCustomer($id)
    {
        $this->selectedCustomerId = $id;
        $customer = User::with(['profile', 'bankAccounts'])->find($id);
        if (!$customer) return;

        $this->existingUserId = $id;
        $this->isExistingUserFound = true;
        $this->searchCustomer = $customer->name;
        $this->name = $customer->name;
        $this->email = $customer->email;
        $this->mobilePhone = $customer->profile?->phone_number ?? '';
        $this->domisili = $customer->profile?->domisili ?? '';

        $latestBank = $customer->bankAccounts()->where('is_primary', true)->first() 
            ?? $customer->bankAccounts()->latest()->first();
        if ($latestBank) {
            $this->selectedBankId = $latestBank->id;
            $this->bank_name = $latestBank->bank_name;
            $this->account_number = $latestBank->account_number;
            $this->account_name = $latestBank->account_name;
            $this->needsBankInfo = false;
        } else {
            $this->selectedBankId = null;
            $this->bank_name = '';
            $this->account_number = '';
            $this->account_name = '';
            $this->needsBankInfo = true;
            $this->dispatch('toast', title: 'Perhatian!', message: 'Pelanggan ini belum memiliki informasi rekening bank. Silakan lengkapi data bank di bawah.', type: 'warning');
        }

        $this->existingUserPreview = [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->profile?->phone_number ?? $this->mobilePhone,
            'domisili' => $customer->profile?->domisili ?? '-',
            'banks' => $customer->bankAccounts->sortByDesc('is_primary')->map(function ($b) {
                return [
                    'id' => $b->id,
                    'bank_name' => $b->bank_name,
                    'account_number' => $b->account_number,
                    'account_name' => $b->account_name,
                    'is_primary' => (bool) $b->is_primary,
                ];
            })->values()->toArray(),
        ];
    }

    public function selectBankAccount($bankId)
    {
        $bank = \App\Models\UserBankAccount::find($bankId);
        if ($bank) {
            $this->selectedBankId = $bank->id;
            $this->bank_name = $bank->bank_name;
            $this->account_number = $bank->account_number;
            $this->account_name = $bank->account_name;
            $this->dispatch('toast', title: 'Rekening Dipilih', message: "Rekening {$bank->bank_name} ({$bank->account_number}) telah dimuat.", type: 'info');
        }
    }

    public function clearSelectedCustomer()
    {
        $this->selectedCustomerId = null;
        $this->selectedBankId = null;
        $this->name = '';
        $this->email = '';
        $this->mobilePhone = '';
        $this->domisili = '';
        $this->bank_name = '';
        $this->account_number = '';
        $this->account_name = '';
        $this->needsBankInfo = false;
        $this->showConfirmUpdateCustomerModal = false;
        $this->customerDiff = [];
        $this->isCustomerUpdateConfirmed = false;
    }

    /**
     * Pengecekan nomor HP pelanggan lama (Model B: Tombol Cek No HP / Enter)
     */
    public function searchCustomerByPhone()
    {
        $cleanPhone = preg_replace('/[^0-9]/', '', (string) $this->mobilePhone);

        // Jika nomor HP kosong atau kurang dari 9 digit, beri peringatan
        if (strlen($cleanPhone) < 9) {
            $this->dispatch(
                'toast',
                title: 'Nomor Tidak Valid',
                message: 'Silakan masukkan nomor HP minimal 9 digit terlebih dahulu.',
                type: 'warning'
            );
            return;
        }

        // Cari user yang memiliki nomor telepon ini di user_profiles
        $user = User::with(['profile', 'bankAccounts'])->whereHas('profile', function ($q) use ($cleanPhone) {
            $q->where('phone_number', $cleanPhone)
                ->orWhere('phone_number', 'like', '%' . $cleanPhone);
        })->first();

        // Fallback cek format awalan 0 vs 62
        if (!$user) {
            $phoneVariations = [];
            if (str_starts_with($cleanPhone, '0')) {
                $phoneVariations[] = '62' . substr($cleanPhone, 1);
            } elseif (str_starts_with($cleanPhone, '62')) {
                $phoneVariations[] = '0' . substr($cleanPhone, 2);
            }

            if (!empty($phoneVariations)) {
                $user = User::with(['profile', 'bankAccounts'])->whereHas('profile', function ($q) use ($phoneVariations) {
                    $q->whereIn('phone_number', $phoneVariations);
                })->first();
            }
        }

        if ($user) {
            $this->existingUserId = $user->id;
            $this->isExistingUserFound = true;
            $this->isCustomerUpdateConfirmed = false;

            // Muat data lama ke form
            $this->name = $user->name;
            $this->email = $user->email;
            $this->domisili = $user->profile?->domisili ?? '';

            // Muat data rekening terakhir jika ada
            $latestBank = $user->bankAccounts()->where('is_primary', true)->first() 
                ?? $user->bankAccounts()->latest()->first();
            if ($latestBank) {
                $this->selectedBankId = $latestBank->id;
                $this->bank_name = $latestBank->bank_name;
                $this->account_number = $latestBank->account_number;
                $this->account_name = $latestBank->account_name;
            } else {
                $this->selectedBankId = null;
                $this->bank_name = '';
                $this->account_number = '';
                $this->account_name = '';
            }

            $this->existingUserPreview = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->profile?->phone_number ?? $this->mobilePhone,
                'domisili' => $user->profile?->domisili ?? '-',
                'banks' => $user->bankAccounts->sortByDesc('is_primary')->map(function ($b) {
                    return [
                        'id' => $b->id,
                        'bank_name' => $b->bank_name,
                        'account_number' => $b->account_number,
                        'account_name' => $b->account_name,
                        'is_primary' => (bool) $b->is_primary,
                    ];
                })->values()->toArray(),
            ];

            $this->dispatch(
                'toast',
                title: 'Pelanggan Terdaftar Ditemukan',
                message: "Nomor HP terdaftar atas nama {$user->name}. Data lama telah dimuat otomatis.",
                type: 'info'
            );
        } else {
            $this->existingUserId = null;
            $this->isExistingUserFound = false;
            $this->existingUserPreview = null;
            $this->isCustomerUpdateConfirmed = false;
            $this->customerDiff = [];
            $this->showConfirmUpdateCustomerModal = false;

            $this->dispatch(
                'toast',
                title: 'Pelanggan Baru',
                message: 'Nomor HP belum terdaftar. Silakan lengkapi formulir untuk mendaftarkan pelanggan baru.',
                type: 'info'
            );
        }
    }

    /**
     * Reset / Kosongkan formulir pelanggan
     */
    public function resetExistingCustomer()
    {
        $this->existingUserId = null;
        $this->selectedBankId = null;
        $this->isExistingUserFound = false;
        $this->existingUserPreview = null;
        $this->name = '';
        $this->mobilePhone = '';
        $this->email = '';
        $this->domisili = '';
        $this->bank_name = '';
        $this->account_number = '';
        $this->account_name = '';
        $this->showConfirmUpdateCustomerModal = false;
        $this->customerDiff = [];
        $this->isCustomerUpdateConfirmed = false;
    }

    /**
     * Cek apakah ada perbedaan antara data lama pelanggan di DB dengan data input baru di form
     */
    private function getExistingCustomerWithDiff()
    {
        $cleanPhone = preg_replace('/[^0-9]/', '', (string) $this->mobilePhone);
        $phoneVariations = [];
        if (!empty($cleanPhone)) {
            $phoneVariations[] = $cleanPhone;
            if (str_starts_with($cleanPhone, '0')) {
                $phoneVariations[] = '62' . substr($cleanPhone, 1);
            } elseif (str_starts_with($cleanPhone, '62')) {
                $phoneVariations[] = '0' . substr($cleanPhone, 2);
            }
        }

        $existingUser = null;
        if ($this->existingUserId) {
            $existingUser = User::with(['profile', 'bankAccounts'])->find($this->existingUserId);
        } elseif ($this->selectedCustomerId) {
            $existingUser = User::with(['profile', 'bankAccounts'])->find($this->selectedCustomerId);
        } elseif (!empty($phoneVariations)) {
            $existingUser = User::with(['profile', 'bankAccounts'])->whereHas('profile', function ($q) use ($phoneVariations) {
                $q->whereIn('phone_number', $phoneVariations);
            })->first();
        }

        if (!$existingUser) {
            return null;
        }

        $nameChanged = !empty($this->name) && trim((string) $existingUser->name) !== trim((string) $this->name);
        $emailChanged = !empty($this->email) && trim((string) $existingUser->email) !== trim((string) $this->email);

        $oldDomisili = trim((string) ($existingUser->profile?->domisili ?? ''));
        $newDomisili = trim((string) $this->domisili);
        $domisiliChanged = !empty($newDomisili) && $oldDomisili !== $newDomisili;

        $hasDiff = $nameChanged || $emailChanged || $domisiliChanged;

        return [
            'user' => $existingUser,
            'has_diff' => $hasDiff,
            'diff' => [
                'name_changed' => $nameChanged,
                'old_name' => $existingUser->name,
                'new_name' => $this->name,

                'email_changed' => $emailChanged,
                'old_email' => $existingUser->email ?: '(Belum ada)',
                'new_email' => $this->email ?: '(Belum ada)',

                'domisili_changed' => $domisiliChanged,
                'old_domisili' => $oldDomisili ?: '(Belum ada)',
                'new_domisili' => $newDomisili ?: '(Belum ada)',

                'phone' => $existingUser->profile?->phone_number ?? $this->mobilePhone,
            ]
        ];
    }

    /**
     * Konfirmasi perbarui data master pelanggan & lanjutkan submit
     */
    public function confirmUpdateCustomerAndSubmit()
    {
        $this->isCustomerUpdateConfirmed = true;
        $this->showConfirmUpdateCustomerModal = false;
        $this->submit();
    }

    /**
     * Tolak update data master: kembalikan ke data lama & lanjutkan submit
     */
    public function cancelUpdateCustomerAndSubmit()
    {
        if ($this->existingUserId) {
            $existingUser = User::with('profile')->find($this->existingUserId);
            if ($existingUser) {
                $this->name = $existingUser->name;
                $this->email = $existingUser->email;
                $this->domisili = $existingUser->profile?->domisili ?? '';
            }
        }
        $this->isCustomerUpdateConfirmed = true;
        $this->showConfirmUpdateCustomerModal = false;
        $this->submit();
    }

    /**
     * Tutup modal konfirmasi pelanggan
     */
    public function closeConfirmCustomerModal()
    {
        $this->showConfirmUpdateCustomerModal = false;
    }

    public function updatedSelectedBrandId()
    {
        $this->selected_categoryName = null;
        $this->selected_proyek = null;
        $this->selected_model_name = null;
        $this->selected_tier_name = null;

        $this->available_categories = [];
        $this->available_proyek = [];
        $this->available_models = [];
        $this->base_price = 0;

        $this->imei = '';
        $this->imeiValidation = null;
        $this->imeiOverrideConfirmed = false;
        $this->qc_template = null;
        $this->qc_results = [];
        $this->qc_notes = '';
        $this->qc_max_weight_threshold = 3;

        $this->device_rules = [];
        $this->selected_rules = [];
        $this->final_price = 0;

        if ($this->selected_brand_id) {
            $this->available_categories = \App\Models\ProductAccurate::where('business_unit_id', 2)
                ->where('brandName', $this->selected_brand_id)
                ->whereNotNull('categoryName')
                ->where('categoryName', '!=', '')
                ->where(function ($query) {
                    $query->whereNull('proyek')
                        ->orWhereRaw("UPPER(proyek) NOT LIKE '%ACCESSORIES%'");
                })
                ->select('categoryName')
                ->distinct()
                ->orderBy('categoryName')
                ->pluck('categoryName')
                ->toArray();
        }
    }

    public function updatedSelectedCategoryName()
    {
        $this->selected_proyek = null;
        $this->selected_model_name = null;
        $this->selected_tier_name = null;

        $this->available_proyek = [];
        $this->available_models = [];
        $this->base_price = 0;
        $this->device_rules = [];
        $this->selected_rules = [];
        $this->final_price = 0;
        $this->qc_template = null;
        $this->qc_results = [];
        $this->qc_notes = '';

        if ($this->selected_brand_id && $this->selected_categoryName) {
            $this->available_proyek = \App\Models\ProductAccurate::where('business_unit_id', 2)
                ->where('brandName', $this->selected_brand_id)
                ->where('categoryName', $this->selected_categoryName)
                ->whereNotNull('proyek')
                ->where('proyek', '!=', '')
                ->whereRaw("UPPER(proyek) NOT LIKE '%ACCESSORIES%'")
                ->select('proyek')
                ->distinct()
                ->orderBy('proyek')
                ->pluck('proyek')
                ->toArray();
        }
    }

    public function updatedSelectedProyek()
    {
        $this->selected_model_name = null;
        $this->selected_tier_name = null;

        $this->available_models = [];
        $this->base_price = 0;
        $this->device_rules = [];
        $this->selected_rules = [];
        $this->final_price = 0;
        $this->qc_template = null;
        $this->qc_results = [];
        $this->qc_notes = '';

        if ($this->selected_brand_id && $this->selected_categoryName && $this->selected_proyek) {
            $this->available_models = \App\Models\ProductAccurate::where('business_unit_id', 2)
                ->where('brandName', $this->selected_brand_id)
                ->where('categoryName', $this->selected_categoryName)
                ->where('proyek', $this->selected_proyek)
                ->whereNotNull('name')
                ->select('name')
                ->distinct()
                ->orderBy('name')
                ->pluck('name')
                ->toArray();
        }
    }

    private function loadQcTemplate()
    {
        $this->qc_results = [];
        $this->qc_notes = '';
        $this->qc_max_weight_threshold = 3;

        $brandId = $this->selected_brand_id; // Ini sekarang string brandName
        $deviceCategory = null;

        if ($this->selected_categoryName) {
            $deviceCategory = \App\Models\QcTemplate::normalizeDeviceCategory($this->selected_categoryName);
        }

        $brand = \App\Models\Brand::whereRaw('LOWER(name) = ?', [strtolower($brandId)])->first();
        $realBrandId = $brand ? $brand->id : null;
        $isApple = $brand && strtolower($brand->name) === 'apple';

        // Load QC Template untuk Buyback (berdasarkan brand asli dan kategori)
        $this->qc_template = \App\Models\QcTemplate::findForBrandAndCategory($realBrandId, $deviceCategory);

        if ($this->qc_template) {
            $this->qc_max_weight_threshold = $this->qc_template->max_weight_threshold ?? 3;

            foreach ($this->qc_template->items as $item) {
                if ($item['name'] === 'Health Battery' && !$isApple) {
                    continue; // Skip Health Battery for non-Apple brands
                }

                $this->qc_results[] = [
                    'name' => $item['name'],
                    'type' => $item['type'],
                    'value' => $item['type'] === 'boolean' ? null : '',
                    'weight' => $item['weight'] ?? 1,
                    'is_fatal' => $item['is_fatal'] ?? false,
                    'category' => $item['category'] ?? 'Lainnya'
                ];
            }
        } else {
            // Jika tidak ada template QC sama sekali
            $this->qc_verdict = 'pass';
            $this->qc_notes = 'Tidak ada form QC yang dikonfigurasi untuk perangkat ini.';
        }
    }

    public function calculateAutoVerdict()
    {
        $totalWeightDeduction = 0;
        $hasFatalFailure = false;
        $allPass = true;

        $this->qc_notes = ''; // Reset notes

        foreach ($this->qc_results as $item) {
            $val = $item['value'];

            if ($item['name'] === 'Health Battery') {
                if ($val !== '' && is_numeric($val) && $val < 85) {
                    $allPass = false;
                    $weight = $item['weight'] ?? 1;
                    $totalWeightDeduction += $weight;
                    if (!empty($item['is_fatal'])) {
                        $hasFatalFailure = true;
                        $this->qc_notes .= "- FATAL: Battery Health (" . $val . "%) terdeteksi di bawah standar.\n";
                    } else {
                        $this->qc_notes .= "- Battery Health (" . $val . "%) terdeteksi di bawah standar (Bobot: {$weight}).\n";
                    }
                }
            } elseif ($item['type'] === 'boolean') {
                if ($val === '0' || $val === false || $val === 0) { // Failed
                    $allPass = false;
                    $weight = $item['weight'] ?? 1;
                    $totalWeightDeduction += $weight;

                    if (!empty($item['is_fatal'])) {
                        $hasFatalFailure = true;
                        $this->qc_notes .= "- FATAL: " . $item['name'] . " rusak/bermasalah.\n";
                    } else {
                        $this->qc_notes .= "- " . $item['name'] . " rusak/bermasalah (Bobot: {$weight}).\n";
                    }
                }
            }
        }

        if ($hasFatalFailure || $totalWeightDeduction > $this->qc_max_weight_threshold) {
            $this->qc_verdict = 'fail';
        } elseif ($totalWeightDeduction > 0) {
            $this->qc_verdict = 'conditional';
        } else {
            $this->qc_verdict = 'pass';
            $this->qc_notes = "Semua komponen berfungsi normal.";
        }
    }



    public function updatedSelectedModelName()
    {
        $this->base_price = 0;
        $this->device_rules = [];
        $this->selected_rules = [];
        $this->final_price = 0;
        $this->target_sell_price = '';
        $this->selected_tier_name = null;

        $this->imei = '';
        $this->imeiValidation = null;
        $this->imeiOverrideConfirmed = false;
        $this->qc_template = null;
        $this->qc_results = [];
        $this->qc_notes = '';
        $this->qc_max_weight_threshold = 3;

        if ($this->selected_model_name) {
            $query = \App\Models\ProductAccurate::where('business_unit_id', 2)
                ->where('name', $this->selected_model_name);

            if ($this->selected_brand_id) {
                $query->where('brandName', $this->selected_brand_id);
            }

            if ($this->selected_categoryName) {
                $query->where('categoryName', $this->selected_categoryName);
            }

            if ($this->selected_proyek) {
                $query->where('proyek', $this->selected_proyek);
            }

            $productAccurate = $query->first();

            if ($productAccurate) {
                $this->base_price = (float) ($productAccurate->buy_price ?? 0);

                // Cari tier menggunakan hierarki BuybackDevice
                $buybackDevice = \App\Models\BuybackDevice::findByProductAccurate($productAccurate);
                $tier = $buybackDevice?->tier;

                if ($tier) {
                    $this->selected_tier_name = $tier->name;
                    $flat = [];
                    foreach ($tier->getRulesByCategory() as $category => $data) {
                        $isMultiple = $data['is_multiple'] ?? false;
                        $items = $data['items'] ?? [];
                        foreach ($items as $idx => $item) {
                            $flat[] = [
                                'key'         => \Illuminate\Support\Str::slug($category) . '_' . $idx,
                                'category'    => $category,
                                'is_multiple' => $isMultiple,
                                'name'        => $item['name'],
                                'type'        => $item['type'],
                                'value'       => (float) $item['value'],
                                'description' => $item['description'] ?? '',
                            ];
                        }
                    }
                    $this->device_rules = $flat;
                }
            }

            $this->calculatePrice();
            $this->loadQcTemplate();

            // Beri notifikasi instan sesuai kondisi kelayakan
            if ($this->base_price <= 0) {
                $this->dispatch(
                    'toast',
                    title: 'Harga Beli Belum Disetting',
                    message: 'Model ini belum memiliki harga pembelian di Accurate (Rp 0). Harap hubungi Admin/Purchasing sebelum melanjutkan QC.',
                    type: 'error'
                );
            } elseif (empty($this->device_rules)) {
                $this->dispatch(
                    'toast',
                    title: 'Kualifikasi Belum Dikonfigurasi',
                    message: 'Model ini belum memiliki standar kualifikasi unit. Harap hubungi Admin Master Data.',
                    type: 'warning'
                );
            } else {
                $this->dispatch(
                    'toast',
                    title: 'Model Siap Diproses',
                    message: 'Harga acuan: Rp ' . number_format($this->base_price, 0, ',', '.') . ' (Kualifikasi: ' . ($this->selected_tier_name ?? 'Aktif') . ')',
                    type: 'success'
                );
            }
        }
    }

    /**
     * Validasi kelayakan sebelum lanjut ke tahap QC (Step 2)
     */
    public function proceedToQc()
    {
        if (!$this->selected_model_name) {
            $this->dispatch('toast', title: 'Pilih Model', message: 'Silakan pilih model perangkat terlebih dahulu.', type: 'warning');
            return;
        }

        if ((float) $this->base_price <= 0) {
            $this->dispatch(
                'toast',
                title: 'Tidak Bisa Lanjut ke QC',
                message: 'Harga beli untuk model ini belum disetting di sistem/Accurate (Rp 0). Silakan hubungi Purchasing/Admin terlebih dahulu.',
                type: 'error'
            );
            return;
        }

        if (empty($this->device_rules)) {
            $this->dispatch(
                'toast',
                title: 'Tidak Bisa Lanjut ke QC',
                message: 'Model ini belum memiliki standar kualifikasi kondisi unit.',
                type: 'error'
            );
            return;
        }

        $this->dispatch('go-to-step', step: 2);
    }

    #[Computed]
    public function isModelReady(): bool
    {
        return !empty($this->selected_model_name)
            && (float) $this->base_price > 0
            && count($this->device_rules) > 0;
    }

    public function updatedSelectedRules()
    {
        $this->calculatePrice();
    }

    public function toggleRule(string $ruleKey, string $category, bool $isMultiple): void
    {
        if ($isMultiple) {
            // Multi-select (Checkbox): jika sudah dipilih, hapus (unselect). Jika belum, pilih.
            if (!empty($this->selected_rules[$ruleKey])) {
                unset($this->selected_rules[$ruleKey]);
            } else {
                $this->selected_rules[$ruleKey] = true;
            }
        } else {
            // Single-select (Radio): jika opsi yang sama diklik lagi, unselect. Jika opsi lain, pindah pilihan.
            if (($this->selected_rules[$category] ?? null) === $ruleKey) {
                unset($this->selected_rules[$category]);
            } else {
                $this->selected_rules[$category] = $ruleKey;
            }
        }

        $this->calculatePrice();
    }

    public function resetCalculation()
    {
        $this->is_price_adjusted = false;
        $this->calculatePrice();
    }

    public function calculatePrice()
    {
        $price = $this->base_price;

        // Convert flat rules array to key-based collection for easy lookup
        $rulesByKey = collect($this->device_rules)->keyBy('key');

        foreach ($this->selected_rules as $key => $value) {
            $ruleId = null;
            if (is_bool($value) && $value) {
                // Checkbox checked
                $ruleId = $key;
            } elseif (is_string($value) && !empty($value) && $value !== 'false' && $value !== '0') {
                // Radio button selected
                $ruleId = $value;
            }

            if ($ruleId) {
                $rule = $rulesByKey->get($ruleId);

                if ($rule) {
                    $type = $rule['type'];
                    $val = $rule['value'];

                    // Hitung nominal perubahan (fixed atau persentase)
                    $adjustment = ($type == 'fixed')
                        ? $val
                        : ($this->base_price * ($val / 100));

                    $price -= $adjustment;
                }
            }
        }
        if ($price <= 0) {
            $price = 0;
        }

        $this->calculated_price = $price;
        $this->final_price = $price;
    }

    protected function rules()
    {
        $rules = [
            'selected_sales_id'         => 'required|exists:employes,id',
            'selected_brand_id'         => 'required',
            'selected_categoryName'     => 'required',
            'selected_proyek'           => 'required',
            'selected_model_name'       => 'required',
            'base_price'                => 'required|numeric|min:1',
            'imei' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    $res = ImeiValidator::validate((string) $value);
                    if ($res['type'] === 'empty' || $res['type'] === 'invalid_chars') {
                        $fail($res['message']);
                    } elseif (!$res['valid'] && !$this->imeiOverrideConfirmed) {
                        $fail($res['message'] . ' Silakan periksa ulang fisik perangkat atau centang konfirmasi jika nomor memang sudah benar.');
                    }
                },
            ],
            'selected_rules'            => 'required|array|min:1',
            // Aturan Baru: Semua slot wajib berupa gambar dan maksimal 5MB (5120 KB)
            'photo_depan'               => 'required|image|max:5120',
            'photo_belakang'            => 'required|image|max:5120',
            'photo_kiri'                => 'required|image|max:5120',
            'photo_kanan'               => 'required|image|max:5120',
            'photo_atas'                => 'required|image|max:5120',
            'photo_bawah'               => 'required|image|max:5120',
            'photo_box'                 => 'required|image|max:5120',
            'photo_kelengkapan'         => 'required|image|max:5120',

            'old_phone_additional_note' => 'nullable|string|max:1000',
            'catatan_harga'             => 'nullable|string|max:1000',
            'target_sell_price' => [
                'nullable',
                function ($attribute, $value, $fail) {
                    if (!\App\Models\BusinessUnit::isSecondUnitBuId(Auth::user()?->getActiveBusinessUnitId())) {
                        return;
                    }
                    $parsed = $this->parseTargetSellPrice($value);
                    if ($parsed !== null && $parsed > 0 && (float) $this->final_price > 0 && $parsed < (float) $this->final_price) {
                        $fail('Rencana harga jual (Rp ' . number_format($parsed, 0, ',', '.') . ') tidak boleh lebih rendah dari harga beli/taksiran (Rp ' . number_format((float) $this->final_price, 0, ',', '.') . ').');
                    }
                },
            ],
            // 'old_phone_battery_health'  => 'required_if:buyback_device->brand->name,Apple,APPLE|nullable|numeric|min:1|max:100',
            // Jika kamu masih memakai BH atau RAM secara manual, tambahkan di sini. 
            // Tapi jika sudah include di selected_rules, ini sudah cukup.
        ];
        // Validasi data customer & rekening transfer
        if (Auth::check()) {
            $rules['name']        = 'required|string|max:255';
            $rules['mobilePhone'] = [
                'required',
                'string',
                'min:9',
                'max:20',
                function ($attribute, $value, $fail) {
                    if (preg_match('/^0+$/', (string) $value)) {
                        $fail('Nomor HP tidak boleh hanya berisi angka 0.');
                    }
                },
            ];

            if ($this->existingUserId) {
                $rules['email'] = 'required|email:rfc,filter|unique:users,email,' . $this->existingUserId;
            } else {
                $rules['email'] = 'required|email:rfc,filter|unique:users,email';
            }

            $rules['domisili'] = 'required|string|max:500';
            if ($this->isTradeIn) {
                $rules['account_number'] = 'nullable|string|max:30';
                $rules['account_name']   = 'nullable|string|max:100';
                $rules['bank_name']      = 'nullable|string|max:50';
            } else {
                $rules['account_number'] = 'required|string|max:30';
                $rules['account_name']   = 'required|string|max:100';
                $rules['bank_name']      = 'required|string|max:50';
            }
        }
        return $rules;
    }

    protected $validationAttributes = [
        'photo_depan'       => 'foto tampak depan',
        'photo_belakang'    => 'foto tampak belakang',
        'photo_kiri'        => 'foto samping kiri',
        'photo_kanan'       => 'foto samping kanan',
        'photo_atas'        => 'foto tampak atas',
        'photo_bawah'       => 'foto tampak bawah',
        'photo_box'         => 'foto box',
        'photo_kelengkapan' => 'foto kelengkapan',
    ];

    protected $messages = [
        'selected_sales_id.required'    => 'Silakan pilih tenaga penjualan (sales).',
        'selected_sales_id.exists'      => 'Tenaga penjualan yang dipilih tidak valid.',
        'selected_model_name.required'  => 'Silakan pilih model perangkat terlebih dahulu.',
        'base_price.required'           => 'Harga beli dasar perangkat tidak valid.',
        'base_price.min'                => 'Harga beli dasar untuk perangkat ini belum disetting di sistem (Rp 0). Transaksi tidak dapat dilanjutkan.',
        'imei.required'                 => 'IMEI perangkat wajib diisi saat proses QC.',
        'selected_rules.required'       => 'Silakan pilih kondisi perangkat Anda.',
        'selected_rules.min'            => 'Setidaknya satu kondisi harus dipilih.',
        // Pesan Error Baru Per Slot
        'photo_depan.required'          => 'Foto tampak depan wajib diunggah.',
        'photo_depan.image'             => 'File foto depan harus berupa gambar.',
        'photo_depan.max'               => 'Ukuran foto depan maksimal 5MB.',
        'photo_depan.uploaded'          => 'Gagal mengunggah foto tampak depan. Silakan ambil ulang.',

        'photo_belakang.required'       => 'Foto tampak belakang wajib diunggah.',
        'photo_belakang.image'          => 'File foto belakang harus berupa gambar.',
        'photo_belakang.max'            => 'Ukuran foto belakang maksimal 5MB.',
        'photo_belakang.uploaded'       => 'Gagal mengunggah foto tampak belakang. Silakan ambil ulang.',

        'photo_kiri.required'           => 'Foto samping kiri wajib diunggah.',
        'photo_kiri.image'              => 'File foto samping kiri harus berupa gambar.',
        'photo_kiri.max'                => 'Ukuran foto samping kiri maksimal 5MB.',
        'photo_kiri.uploaded'           => 'Gagal mengunggah foto samping kiri. Silakan ambil ulang.',

        'photo_kanan.required'          => 'Foto samping kanan wajib diunggah.',
        'photo_kanan.image'             => 'File foto samping kanan harus berupa gambar.',
        'photo_kanan.max'               => 'Ukuran foto samping kanan maksimal 5MB.',
        'photo_kanan.uploaded'          => 'Gagal mengunggah foto samping kanan. Silakan ambil ulang.',

        'photo_atas.required'           => 'Foto tampak atas wajib diunggah.',
        'photo_atas.image'              => 'File foto tampak atas harus berupa gambar.',
        'photo_atas.max'                => 'Ukuran foto tampak atas maksimal 5MB.',
        'photo_atas.uploaded'           => 'Gagal mengunggah foto tampak atas. Silakan ambil ulang.',

        'photo_bawah.required'          => 'Foto tampak bawah wajib diunggah.',
        'photo_bawah.image'             => 'File foto tampak bawah harus berupa gambar.',
        'photo_bawah.max'               => 'Ukuran foto tampak bawah maksimal 5MB.',
        'photo_bawah.uploaded'          => 'Gagal mengunggah foto tampak bawah. Silakan ambil ulang.',

        'photo_box.required'            => 'Foto box wajib diunggah.',
        'photo_box.image'               => 'File foto box harus berupa gambar.',
        'photo_box.max'                 => 'Ukuran foto box maksimal 5MB.',
        'photo_box.uploaded'            => 'Gagal mengunggah foto box belakang. Silakan ambil ulang.',

        'photo_kelengkapan.required'    => 'Foto kelengkapan wajib diunggah.',
        'photo_kelengkapan.image'       => 'File foto kelengkapan harus berupa gambar.',
        'photo_kelengkapan.max'         => 'Ukuran foto kelengkapan maksimal 5MB.',
        'photo_kelengkapan.uploaded'    => 'Gagal mengunggah foto kelengkapan. Silakan ambil ulang.',
        'old_phone_additional_note.max' => 'Catatan tambahan maksimal 1000 karakter.',
        'catatan_harga.max'             => 'Catatan nego harga maksimal 1000 karakter.',

        // Tambahkan baris ini di dalam array $messages Anda yang sudah ada
        'name.required'       => 'Nama lengkap wajib diisi.',
        'mobilePhone.required' => 'Nomor HP wajib diisi.',
        'email.required'      => 'Email wajib diisi.',
        'email.email'         => 'Format email tidak valid (wajib menggunakan domain lengkap, contoh: nama@gmail.com).',
        'email.unique'        => 'Email sudah terdaftar di sistem.',
        'domisili.required'   => 'Domisili wajib diisi.',
        'account_number.required' => 'Nomor Rekening wajib diisi.',
        'account_name.required' => 'Nama Pemilik Rekening wajib diisi.',
        'bank_name.required' => 'Nama Bank wajib diisi.',
        'selectedCustomerId.required' => 'Silakan cari dan pilih pelanggan terlebih dahulu.',
    ];

    public function removePhoto($propertyName)
    {
        $validPhotos = [
            'photo_depan',
            'photo_belakang',
            'photo_kiri',
            'photo_kanan',
            'photo_atas',
            'photo_bawah',
            'photo_box',
            'photo_kelengkapan',
        ];

        if (in_array($propertyName, $validPhotos)) {
            $this->$propertyName = null;
            $this->resetErrorBag($propertyName);
        }
    }

    public function updatedImei($value)
    {
        $this->imeiOverrideConfirmed = false;
        $this->resetErrorBag('imei');

        if (trim((string) $value) === '') {
            $this->imeiValidation = null;
            return;
        }

        $result = ImeiValidator::validate((string) $value);
        $this->imeiValidation = $result;

        if ($result['type'] === 'invalid_chars') {
            $this->addError('imei', $result['message']);
        }
    }

    public function resetErrorBag($field = null)
    {
        parent::resetErrorBag($field);
    }

    public function submit()
    {
        // Cek Autentikasi Utama
        if (!Auth::check()) {
            Log::channel('sell_phone')->warning("Submit SellPhone ditolak: Pengguna belum login.");
            return redirect()->to('/login');
        }

        $currentUser = Auth::user(); // Cache user sekali, hindari query berulang
        $userIdToSave = $currentUser->id;

        Log::channel('sell_phone')->info("=== [START SUBMIT PEMBELIAN HP (SELLPHONE)] ===", [
            'submitted_by' => [
                'id' => $currentUser->id,
                'name' => $currentUser->name,
                'email' => $currentUser->email,
                'branch_id' => $currentUser->branch_id,
                'business_unit_id' => $currentUser->getActiveBusinessUnitId(),
            ],
            'device_info' => [
                'brand' => $this->selected_brand_id,
                'category' => $this->selected_categoryName,
                'proyek' => $this->selected_proyek,
                'model' => $this->selected_model_name,
                'imei' => $this->imei,
                'calculated_price' => $this->calculated_price,
                'final_price' => $this->final_price,
                'sales_id' => $this->selected_sales_id,
                'qc_verdict' => $this->qc_verdict,
            ],
            'customer_info' => [
                'is_new' => $this->isNewCustomer,
                'selected_id' => $this->selectedCustomerId,
                'existing_user_id' => $this->existingUserId,
                'name' => $this->name,
                'phone' => $this->mobilePhone,
                'email' => $this->email,
                'bank' => $this->bank_name,
                'account_number' => $this->account_number,
                'account_name' => $this->account_name,
            ],
        ]);

        // Auto-resolve existing user by phone/email jika kasir lupa menekan tombol 'Cek No HP'
        if (!$this->existingUserId && !empty($this->mobilePhone)) {
            $cleanPhone = preg_replace('/[^0-9]/', '', (string) $this->mobilePhone);
            if (strlen($cleanPhone) >= 9) {
                $phoneVariations = [$cleanPhone];
                if (str_starts_with($cleanPhone, '0')) {
                    $phoneVariations[] = '62' . substr($cleanPhone, 1);
                } elseif (str_starts_with($cleanPhone, '62')) {
                    $phoneVariations[] = '0' . substr($cleanPhone, 2);
                }

                $foundUser = User::whereHas('profile', function ($q) use ($phoneVariations) {
                    $q->whereIn('phone_number', $phoneVariations);
                })->first();

                if ($foundUser) {
                    $this->existingUserId = $foundUser->id;
                    $this->isExistingUserFound = true;
                }
            }
        }

        // -------------------------------------------------------------
        // PRE-FLIGHT INTEGRITY CHECK UNTUK FILE UPLOAD FOTO
        // -------------------------------------------------------------
        $photoSlots = [
            'photo_depan'       => 'Tampak Depan',
            'photo_belakang'    => 'Tampak Belakang',
            'photo_kiri'        => 'Samping Kiri',
            'photo_kanan'       => 'Samping Kanan',
            'photo_atas'        => 'Tampak Atas',
            'photo_bawah'       => 'Tampak Bawah',
            'photo_box'         => 'Box Belakang',
            'photo_kelengkapan' => 'Kelengkapan / Box',
        ];

        $missingPhotos = [];
        $resetSlots = [];

        foreach ($photoSlots as $prop => $label) {
            if ($this->$prop) {
                if ($this->$prop instanceof TemporaryUploadedFile) {
                    try {
                        if (!$this->$prop->exists()) {
                            $missingPhotos[] = $label;
                            $resetSlots[] = $prop;
                            $this->$prop = null;
                        }
                    } catch (\Throwable $th) {
                        $missingPhotos[] = $label;
                        $resetSlots[] = $prop;
                        $this->$prop = null;
                    }
                }
            }
        }

        if (!empty($missingPhotos)) {
            $missingText = implode(', ', $missingPhotos);
            Log::channel('sell_phone')->warning("File foto kedaluwarsa atau hilang dari disk saat submit:", [
                'missing' => $missingPhotos,
                'user_id' => $currentUser->id,
                'imei' => $this->imei,
            ]);

            $this->dispatch('toast',
                title: 'Foto Kedaluwarsa',
                message: "Foto [{$missingText}] sudah kedaluwarsa atau tidak ditemukan di server. Silakan ambil ulang foto tersebut.",
                type: 'error'
            );

            // Arahkan kembali ke Step 2 (Foto)
            $this->dispatch('go-to-step', step: 2);
            $this->dispatch('set-qc-step', qcStep: 0);
            $this->dispatch('reset-missing-photo-previews', slots: $resetSlots);
            return;
        }

        // Jalankan Validasi dengan tangkapan error detail & proteksi exception Flysystem
        try {
            $this->validate();
        } catch (\Illuminate\Validation\ValidationException $e) {
            $errors = $e->validator->errors()->all();
            $errorMap = $e->validator->errors()->toArray();

            Log::channel('sell_phone')->warning("Validasi Gagal saat Submit Pembelian HP (SellPhone):", [
                'errors' => $errorMap,
                'user_id' => $currentUser->id,
                'imei' => $this->imei,
                'model' => $this->selected_model_name,
            ]);

            // Jika error disebabkan oleh foto yang belum diisi/valid, arahkan kasir langsung ke step 2 foto
            $photoKeys = array_keys($photoSlots);
            $hasPhotoError = false;
            foreach ($photoKeys as $pKey) {
                if (isset($errorMap[$pKey])) {
                    $hasPhotoError = true;
                    break;
                }
            }

            if ($hasPhotoError || isset($errorMap['imei'])) {
                $this->dispatch('go-to-step', step: 2);
                $this->dispatch('set-qc-step', qcStep: 0);
            }

            $firstError = $errors[0] ?? 'Silakan lengkapi formulir dengan benar.';
            $this->dispatch('toast', title: 'Validasi Gagal', message: $firstError, type: 'error');
            throw $e;
        } catch (FilesystemException | UnableToRetrieveMetadata | \RuntimeException $e) {
            Log::channel('sell_phone')->error("Flysystem/Metadata error saat validasi file foto:", [
                'error'   => $e->getMessage(),
                'user_id' => $currentUser->id,
                'imei'    => $this->imei,
            ]);

            // Bersihkan semua properti foto agar tidak berulang
            foreach ($photoSlots as $prop => $label) {
                $this->$prop = null;
            }

            $this->dispatch('toast',
                title: 'File Foto Kedaluwarsa',
                message: 'Satu atau lebih file foto telah kedaluwarsa atau hilang dari server. Silakan ambil ulang foto pada Step 2.',
                type: 'error'
            );

            $this->dispatch('go-to-step', step: 2);
            $this->dispatch('set-qc-step', qcStep: 0);
            $this->dispatch('reset-missing-photo-previews', slots: array_keys($photoSlots));
            return;
        }

        // Normalisasi & audit IMEI/SN sebelum diproses
        $imeiCheck = ImeiValidator::validate((string) $this->imei);
        if (!empty($imeiCheck['clean'])) {
            $this->imei = $imeiCheck['clean'];
        }
        if (!$imeiCheck['valid'] && $this->imeiOverrideConfirmed) {
            Log::channel('sell_phone')->warning('IMEI/SN di-override secara sadar oleh FL (Soft-Guard):', [
                'imei' => $this->imei,
                'validation_type' => $imeiCheck['type'] ?? null,
                'validation_message' => $imeiCheck['message'] ?? null,
                'user_id' => $currentUser->id,
            ]);
        }

        // Cek apakah ada perubahan data pada pelanggan lama sebelum eksekusi transaksi
        if (!$this->isCustomerUpdateConfirmed) {
            $check = $this->getExistingCustomerWithDiff();
            if ($check && $check['has_diff']) {
                $this->customerDiff = $check['diff'];
                $this->existingUserId = $check['user']->id;
                $this->showConfirmUpdateCustomerModal = true;
                return;
            }
        }

        // Mulai Transaksi Database
        DB::beginTransaction();

        try {
            $cleanPhone = preg_replace('/[^0-9]/', '', (string) $this->mobilePhone);

            // Cek apakah user sudah terdaftar (baik via existingUserId atau query database langsung)
            $existingUser = null;
            if ($this->existingUserId) {
                $existingUser = User::find($this->existingUserId);
            }

            if (!$existingUser) {
                $phoneVariations = [$cleanPhone];
                if (str_starts_with($cleanPhone, '0')) {
                    $phoneVariations[] = '62' . substr($cleanPhone, 1);
                } elseif (str_starts_with($cleanPhone, '62')) {
                    $phoneVariations[] = '0' . substr($cleanPhone, 2);
                }

                $existingUser = User::where('email', $this->email)
                    ->orWhereHas('profile', function ($q) use ($phoneVariations) {
                        $q->whereIn('phone_number', $phoneVariations);
                    })
                    ->first();
            }

            if ($existingUser) {
                // Gunakan user yang sudah ada
                $customer = $existingUser;

                // Update data nama & profil/domisili jika ada perubahan
                $customer->update(['name' => $this->name]);
                if ($customer->profile) {
                    $customer->profile->update([
                        'full_name' => $this->name,
                        'domisili'  => $this->domisili,
                    ]);
                } else {
                    $customer->profile()->create([
                        'user_id'      => $customer->id,
                        'full_name'    => $this->name,
                        'phone_number' => $cleanPhone,
                        'domisili'     => $this->domisili,
                    ]);
                }

                // Cek data rekening bank pelanggan
                if (!empty(trim((string) $this->account_number)) && !empty(trim((string) $this->bank_name))) {
                    $targetBank = null;
                    if ($this->selectedBankId) {
                        $selectedBank = $customer->bankAccounts()->find($this->selectedBankId);
                        if ($selectedBank && $selectedBank->account_number === $this->account_number) {
                            $targetBank = $selectedBank;
                        }
                    }

                    if (!$targetBank) {
                        $targetBank = $customer->bankAccounts()
                            ->where('account_number', $this->account_number)
                            ->first();
                    }

                    if ($targetBank) {
                        $targetBank->update([
                            'account_number' => $this->account_number,
                            'account_name'   => $this->account_name,
                            'bank_name'      => $this->bank_name,
                            'is_primary'     => true,
                        ]);
                        $customer->bankAccounts()->where('id', '!=', $targetBank->id)->update(['is_primary' => false]);
                    } else {
                        $newBank = $customer->bankAccounts()->create([
                            'account_number' => $this->account_number,
                            'account_name'   => $this->account_name,
                            'bank_name'      => $this->bank_name,
                            'is_primary'     => true,
                        ]);
                        $customer->bankAccounts()->where('id', '!=', $newBank->id)->update(['is_primary' => false]);
                        Log::channel('sell_phone')->info("Rekening baru berhasil ditambahkan untuk user lama ID {$customer->id}: {$this->bank_name} - {$this->account_number}");
                    }
                }

                $userIdToSave = $customer->id;
                $userForAccurate = $customer;

                Log::channel('sell_phone')->info("Menggunakan akun customer eksisting: ID {$customer->id} ({$customer->name}) untuk transaksi SellPhone.");
            } else {
                // Buat User Baru untuk Customer
                $customer = User::create([
                    'name'         => $this->name,
                    'email'        => $this->email,
                    'identity'     => null, // NIK
                    'npwp'         => null,
                    'password'     => \Illuminate\Support\Facades\Hash::make($cleanPhone),
                ]);

                if ($customer) {
                    $customer->assignRole('user');
                    $customer->profile()->create([
                        'user_id'      => $customer->id,
                        'full_name'    => $this->name,
                        'phone_number' => $cleanPhone,
                        'domisili'     => $this->domisili,
                    ]);

                    if (!empty(trim((string) $this->account_number)) && !empty(trim((string) $this->bank_name))) {
                        $customer->bankAccounts()->create([
                            'account_number' => $this->account_number,
                            'account_name'   => $this->account_name,
                            'bank_name'      => $this->bank_name,
                            'is_primary'     => true,
                        ]);
                    }
                }
                event(new Registered($customer));

                $userIdToSave = $customer->id;
                $userForAccurate = $customer;

                Log::channel('sell_phone')->info("Customer baru berhasil didaftarkan: ID {$customer->id} ({$customer->name})");
            }

            // -------------------------------------------------------------
            // PROSES INSERT DATA DEVICE & TRANSMISI KE ACCURATE
            // -------------------------------------------------------------

            $activeBuId = Auth::user()?->getActiveBusinessUnitId() ?? 2;
            $basePaQuery = \App\Models\ProductAccurate::where('name', $this->selected_model_name);

            if ($this->selected_brand_id) {
                $basePaQuery->where('brandName', $this->selected_brand_id);
            }

            if ($this->selected_categoryName) {
                $basePaQuery->where('categoryName', $this->selected_categoryName);
            }

            if ($this->selected_proyek) {
                $basePaQuery->where('proyek', $this->selected_proyek);
            }

            // Cari di Business Unit aktif terlebih dahulu, fallback ke BU Second (ID 2) jika katalog buyback terpusat di Second
            $productAccurate = (clone $basePaQuery)->where('business_unit_id', $activeBuId)->first()
                ?? (clone $basePaQuery)->where('business_unit_id', 2)->first();

            if (!$productAccurate) {
                DB::rollBack();
                Log::channel('sell_phone')->error("Data perangkat ProductAccurate tidak ditemukan di database:", [
                    'model' => $this->selected_model_name,
                    'brand' => $this->selected_brand_id,
                    'category' => $this->selected_categoryName,
                    'proyek' => $this->selected_proyek,
                ]);
                $this->dispatch('toast', title: 'Gagal', message: 'Data perangkat (' . $this->selected_model_name . ') tidak valid di database Accurate.', type: 'error');
                return;
            }

            $rulesByKey = collect($this->device_rules)->keyBy('key');

            // Array baru untuk menampung data yang sudah dikelompokkan per kategori
            $groupedSelections = [];

            foreach ($this->selected_rules as $key => $value) {
                $ruleId = null;

                // Logika pembacaan nilai dari checkbox (boolean) atau radio (string)
                if (is_bool($value) && $value) {
                    $ruleId = $key;
                } elseif (is_string($value) && !empty($value) && $value !== 'false' && $value !== '0') {
                    $ruleId = $value;
                }

                if ($ruleId) {
                    $rule = $rulesByKey->get($ruleId);
                    if ($rule) {
                        $categoryName = $rule['category']; // Ambil nama kategori (misal: "Kondisi Fisik", "Kelengkapan")

                        // Masukkan nama kondisi ke dalam kelompok kategorinya
                        $groupedSelections[$categoryName][] = $rule['name'];
                    }
                }
            }

            // Merakit array kelompok menjadi string kalimat yang rapi
            $formattedConditions = [];
            foreach ($groupedSelections as $category => $items) {
                // Gabungkan item-item dalam satu kategori dengan koma. Contoh: "Lecet Wajar, Layar Retak"
                $joinedItems = implode(', ', $items);

                // Gabungkan dengan nama kategorinya. Contoh: "Kondisi Fisik: Lecet Wajar, Layar Retak"
                $formattedConditions[] = "{$category}: {$joinedItems}";
            }

            // Gabungkan semua kategori yang sudah diformat dengan tanda pemisah " | " atau ", "
            $kondisi = !empty($formattedConditions)
                ? implode(' | ', $formattedConditions)
                : 'Mulus / Normal';

            $catatanText = $this->old_phone_additional_note
                ? ". Catatan Tambahan: {$this->old_phone_additional_note}"
                : "";

            // Hasil akhir: "Kondisi Fisik: Lecet Wajar | Kelengkapan: Fullset. Catatan Tambahan: Casing belakang agak kotor"
            $minusDesc = "{$kondisi}{$catatanText}";

            // Hit API Accurate dengan data user/customer yang sesuai
            try {
                $buId = Auth::user()->getActiveBusinessUnitId();
                $bu = \App\Models\BusinessUnit::find($buId);
                $dbSource = $bu ? $bu->code : 'syihab';

                Log::channel('sell_phone')->info("Sinkronisasi Vendor ke Accurate untuk customer ID {$userForAccurate->id} (db: {$dbSource})");
                app(\App\Services\AccurateService::class)->syncVendor($userForAccurate, $dbSource);
            } catch (\Exception $e) {
                Log::channel('sell_phone')->warning('Gagal sync vendor ke Accurate (transaksi tetap dilanjutkan): ' . $e->getMessage());
            }

            $finalStatus = $this->qc_verdict === 'fail' ? 'CANCELLED' : 'PAYING';
            $activeBuId = $currentUser->getActiveBusinessUnitId() ?? 2;
            $requiredLevel = app(\App\Services\ApprovalService::class)->getRequiredLevel('SELL_PHONE_APPROVAL', $activeBuId, (float) $this->final_price, Auth::user()->branch_id);
            if ($requiredLevel <= 0) {
                $requiredLevel = 1;
            }
            $needsApproval = false;

            // WAJIB APPROVAL UNTUK SEMUA TRANSAKSI SELLPHONE (Jika tidak cancelled)
            if ($finalStatus === 'PAYING') {
                $finalStatus = 'PENDING_APPROVAL';
                $needsApproval = true;
            }

            // Simpan ke Database
            $activeBuIdForTarget = $currentUser->getActiveBusinessUnitId();
            $parsedTargetSellPrice = \App\Models\BusinessUnit::isSecondUnitBuId($activeBuIdForTarget)
                ? $this->parseTargetSellPrice($this->target_sell_price)
                : null;
            $sellPhone = \App\Models\SellPhone::create([
                'user_id'                  => $userIdToSave,
                'sales_id'                 => $this->selected_sales_id,
                'product_accurate_id'      => $productAccurate->id,
                'phone_brand'              => $productAccurate->brandName,
                'phone_model'              => $productAccurate->name,
                'phone_ram'                => null,
                'phone_storage'            => null,
                'imei'                     => $this->imei,
                'minus_desc'               => $minusDesc,
                'catatan_harga'            => trim((string) $this->catatan_harga) ?: null,
                'appraised_value'          => $this->final_price,
                'target_sell_price'        => ($parsedTargetSellPrice !== null && $parsedTargetSellPrice > 0) ? $parsedTargetSellPrice : null,
                'original_appraised_value' => $this->calculated_price,
                'is_price_adjusted'        => false, // Set false karena kasir tidak bisa mengubah harga lagi
                'status'                   => $finalStatus,
                'is_trade_in'              => (bool) $this->isTradeIn,
                'handled_by'               => $currentUser->id,
                'business_unit_id'         => $currentUser->getActiveBusinessUnitId(),
                'branch_id'                => Auth::user()->branch_id,
                'bank_name'                => $this->bank_name ?: null,
                'bank_account_number'      => $this->account_number ?: null,
                'bank_account_name'        => $this->account_name ?: null,
            ]);

            Log::channel('sell_phone')->info("SellPhone berhasil disimpan ke DB. ID: {$sellPhone->id}, IMEI: {$sellPhone->imei}, Status: {$sellPhone->status}");

            // Simpan Data QC Kelayakan (Device Inspection)
            if ($this->qc_template) {
                $inspection = new \App\Models\DeviceInspection([
                    'imei' => $this->imei,
                    'qc_template_id' => $this->qc_template->id,
                    'inspectable_type' => \App\Models\SellPhone::class,
                    'inspectable_id' => $sellPhone->id,
                    'label' => 'QC Kelayakan Buyback',
                    'checklist_results' => $this->qc_results,
                    'verdict' => $this->qc_verdict ?: 'pass',
                    'inspector_notes' => $this->qc_notes ?: 'QC Kelayakan dilakukan di depan pelanggan (Step 2).',
                    'inspected_by' => Auth::id(),
                ]);
                $inspection->calculateCounts();
                $inspection->save();
                Log::channel('sell_phone')->info("DeviceInspection berhasil disimpan. ID: {$inspection->id}, Verdict: {$inspection->verdict}");
            }

            // 1. Petakan semua properti slot ke dalam array beserta label custom-nya
            $slots = [
                'photo_depan' => 'Tampak Depan',
                'photo_belakang' => 'Tampak Belakang',
                'photo_kiri' => 'Samping Kiri',
                'photo_kanan' => 'Samping Kanan',
                'photo_atas' => 'Tampak Atas',
                'photo_bawah' => 'Tampak Bawah',
                'photo_box' => 'Box Belakang',
                'photo_kelengkapan' => 'Kelengkapan / Box',
            ];

            // 2. Loop tiap slot dan upload jika filenya ada
            foreach ($slots as $propertyName => $label) {
                if ($this->$propertyName) {
                    $photo = $this->$propertyName;

                    try {
                        $sellPhone->addMediaFromString($photo->get())
                            ->usingFileName($photo->getClientOriginalName())
                            ->withCustomProperties([
                                'position' => str_replace('photo_', '', $propertyName),
                                'label' => $label
                            ])
                            ->toMediaCollection('photos');
                        Log::channel('sell_phone')->debug("Foto '{$label}' berhasil diunggah untuk SellPhone ID: {$sellPhone->id}");
                    } catch (\Throwable $photoEx) {
                        Log::channel('sell_phone')->warning("Gagal mengunggah foto [{$label}] untuk SellPhone ID {$sellPhone->id}: " . $photoEx->getMessage());
                    }
                }
            }

            if ($needsApproval) {
                $qcList = [];
                foreach ($this->qc_results as $qc) {
                    if ($qc['type'] === 'boolean') {
                        $status = ($qc['value'] === '1' || $qc['value'] === true || $qc['value'] === 1) ? '✅ Normal' : '❌ Bermasalah';
                    } else {
                        $status = $qc['value'] ? $qc['value'] : '-';
                    }
                    $qcList[] = "- " . $qc['name'] . ': ' . $status;
                }
                $qcListText = implode("\n", $qcList);

                $salesInfo = $sellPhone->salesBy ? "\nSales: " . $sellPhone->salesBy->name . ($sellPhone->salesBy->employee_no ? " ({$sellPhone->salesBy->employee_no})" : "") : "";

                $reasonText = 'Pembelian: ' . $sellPhone->phone_brand . ' ' . $sellPhone->phone_model . " (Rp " . number_format($sellPhone->appraised_value, 0, ',', '.') . ")" . $salesInfo . "\n\n" .
                    "IMEI: " . $sellPhone->imei . "\n\n" .
                    "List QC:\n" . $qcListText . "\n\n" .
                    "Minus:\n" . str_replace(" | ", "\n", $sellPhone->minus_desc);

                if (!empty($sellPhone->catatan_harga)) {
                    $reasonText .= "\n\n💬 *Catatan Nego Harga (FL/Sales):*\n" . $sellPhone->catatan_harga;
                }

                // Peringatan Nego Harga
                if ($sellPhone->is_price_adjusted) {
                    $difference = $sellPhone->appraised_value - $sellPhone->original_appraised_value;
                    $diffText = "Rp " . number_format(abs($difference), 0, ',', '.');
                    $originalPriceText = "Rp " . number_format($sellPhone->original_appraised_value, 0, ',', '.');

                    $reasonText .= "\n\n⚠️ *Peringatan Nego Harga!*\n";
                    if ($difference > 0) {
                        $reasonText .= "Harga dinaikkan sebesar *$diffText* dari taksiran sistem ($originalPriceText).";
                    } else {
                        $reasonText .= "Harga diturunkan sebesar *$diffText* dari taksiran sistem ($originalPriceText).";
                    }
                }

                // 2. Analisa Persediaan Historis
                $historyStats = \App\Models\SellPhone::where('phone_brand', $sellPhone->phone_brand)
                    ->where('phone_model', $sellPhone->phone_model)
                    ->where('phone_storage', $sellPhone->phone_storage)
                    ->whereIn('status', ['COMPLETED', 'PAYING'])
                    ->selectRaw('AVG(appraised_value) as average_price, COUNT(id) as total_count')
                    ->first();

                if ($historyStats && $historyStats->total_count > 0) {
                    $averagePrice = $historyStats->average_price;
                    $historyCount = $historyStats->total_count;

                    $avgDiff = $sellPhone->appraised_value - $averagePrice;
                    $avgDiffText = "Rp " . number_format(abs($avgDiff), 0, ',', '.');
                    $avgPriceText = "Rp " . number_format($averagePrice, 0, ',', '.');

                    $reasonText .= "\n\n📊 *Analisa Persediaan (Data Historis ZED):*\n";
                    $reasonText .= "Rata-rata beli: *$avgPriceText*\n";
                    if ($avgDiff > 0) {
                        $reasonText .= "Pengajuan kali ini *LEBIH MAHAL $avgDiffText* dari rata-rata historis.\n";
                    } elseif ($avgDiff < 0) {
                        $reasonText .= "Pengajuan kali ini *LEBIH MURAH $avgDiffText* dari rata-rata historis.\n";
                    } else {
                        $reasonText .= "Pengajuan kali ini *SAMA* dengan rata-rata historis.\n";
                    }
                    $reasonText .= "*(Dari total $historyCount transaksi sebelumnya)*";
                } else {
                    $reasonText .= "\n\n📊 *Analisa Persediaan (Data Historis ZED):*\n";
                    $reasonText .= "Belum ada riwayat transaksi sukses untuk tipe HP ini.";
                }

                $requestApproval = app(\App\Services\ApprovalService::class)->createRequest([
                    'approvable'       => $sellPhone,
                    'request_type'     => 'SELL_PHONE_APPROVAL',
                    'requested_by'     => Auth::id(),
                    'business_unit_id' => $sellPhone->business_unit_id,
                    'branch_id'        => $sellPhone->branch_id,
                    'total_amount'     => $sellPhone->appraised_value,
                    'reason'           => $reasonText,
                    'required_level'   => $requiredLevel,
                ]);

                Log::channel('sell_phone')->info("Approval Request berhasil dibuat. Request ID: {$requestApproval->id}, Required Level: {$requiredLevel}");

                $this->dispatch('toast', title: 'Menunggu Persetujuan', message: 'Transaksi berhasil disimpan dan sedang menunggu approval Pusat.', type: 'info');
            } else {
                $this->dispatch('toast', title: 'Transaksi berhasil diproses!', message: 'Data berhasil disimpan.', type: 'success');
            }

            DB::commit();
            Log::channel('sell_phone')->info("=== [SELESAI SUBMIT PEMBELIAN HP - SUKSES] === SellPhone ID: {$sellPhone->id}, Status: {$sellPhone->status}");
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::channel('sell_phone')->error("=== [ERROR SUBMIT PEMBELIAN HP] === " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'user_id' => $currentUser->id ?? null,
                'imei' => $this->imei,
                'model' => $this->selected_model_name,
            ]);

            $this->dispatch('toast', title: 'Gagal Menyimpan Transaksi', message: 'Terjadi kesalahan sistem: ' . $e->getMessage(), type: 'error');
            return;
        }

        // Reset semua form input termasuk input data user FL
        $this->reset([
            'name',
            'mobilePhone',
            'email',
            'domisili',
            'account_number',
            'account_name',
            'bank_name',
            'selectedBankId',
            'isNewCustomer',
            'searchCustomer',
            'selectedCustomerId',
            'existingUserId',
            'isExistingUserFound',
            'existingUserPreview',
            'selected_sales_id',
            'searchSales',
            'selectedSalesName',
            'selected_brand_id',
            'selected_categoryName',
            'selected_proyek',
            'selected_model_name',
            'imei',
            'imeiValidation',
            'imeiOverrideConfirmed',
            'qc_template',
            'qc_results',
            'qc_notes',
            'qc_verdict',
            'selected_rules',
            'final_price',
            'target_sell_price',
            'base_price',
            'old_phone_additional_note',
            'catatan_harga',
            // Bersihkan state file upload per slot di memory
            'photo_depan',
            'photo_belakang',
            'photo_kiri',
            'photo_kanan',
            'photo_atas',
            'photo_bawah',
            'photo_box',
            'photo_kelengkapan',
            'available_categories',
            'available_proyek',
            'available_models',
            'showConfirmUpdateCustomerModal',
            'customerDiff',
            'isCustomerUpdateConfirmed',
        ]);

        return $this->redirect($this->inAdminWorkspace ? route('admin.finance.sell-phone-history') : route('zoffline.sell-phone-history'), navigate: true);
    }

    protected function parseTargetSellPrice($value): ?float
    {
        if ($value === null) {
            return null;
        }
        $cleaned = preg_replace('/[^0-9]/', '', (string) $value);
        if ($cleaned === '') {
            return null;
        }
        return (float) $cleaned;
    }

    public function render()
    {
        return view('livewire.zoffline.sell-phone.sell-phone')->layout($this->workspaceLayout(), ['title' => 'Proses Pembelian HP']);
    }
}
