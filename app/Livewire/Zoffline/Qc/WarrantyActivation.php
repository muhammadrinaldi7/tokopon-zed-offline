<?php

namespace App\Livewire\Zoffline\Qc;

use App\Models\DeviceInspection;
use App\Models\OrderItem;
use App\Models\QcTemplate;
use App\Models\Warranty;
use App\Models\WarrantyPolicy;
use App\Models\Brand;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

#[Layout('layouts.z')]
class WarrantyActivation extends Component
{
    use WithFileUploads;

    #[Url(as: 'sn')]
    public $searchQuery = '';
    
    public $foundItem = null;
    public $isInspecting = false;
    public $errorMessage = '';

    // Photos
    public $photo_depan;
    public $photo_belakang;
    public $photo_kiri;
    public $photo_kanan;
    public $photo_atas;
    public $photo_bawah;
    public $photo_box;
    public $photo_kelengkapan;

    // QC State
    public $qc_results = [];
    public $qc_notes = '';
    public $template;
    public $isSaved = false;
    
    // Warranty Result State
    public $generatedWarranties = [];

    public function mount()
    {
        if (!empty($this->searchQuery)) {
            $this->searchItem();
        }
    }

    public function searchItem()
    {
        $this->validate([
            'searchQuery' => 'required|string|min:3'
        ], [
            'searchQuery.required' => 'Serial Number wajib diisi',
            'searchQuery.min' => 'Serial Number minimal 3 karakter'
        ]);

        $this->errorMessage = '';
        $this->foundItem = null;
        $this->isInspecting = false;
        $this->isSaved = false;
        $this->generatedWarranties = [];

        $activeUnitId = Auth::user()->getActiveBusinessUnitId();

        $items = OrderItem::with(['order.user', 'order.businessUnit', 'variant'])
            ->where('serial_number', 'LIKE', '%' . $this->searchQuery . '%')
            ->orderByDesc('id') // Prioritaskan transaksi terbaru
            ->get();

        $search = strtolower(trim($this->searchQuery));

        // Filter item yang benar-benar memuat serial number yang dicari
        $matchingItems = $items->filter(function ($i) use ($search) {
            $sns = array_map(function($s) {
                return strtolower(trim($s));
            }, explode(',', $i->serial_number));
            return in_array($search, $sns);
        });

        if ($matchingItems->isEmpty()) {
            $this->errorMessage = 'Barang dengan Serial Number tersebut tidak ditemukan di sistem.';
            return;
        }

        // Ambil transaksi paling baru untuk IMEI ini
        $latestItem = $matchingItems->first();

        // 1. Validasi jika transaksi terbaru masih berstatus DRAFT
        if ($latestItem->order && $latestItem->order->order_status === 'DRAFT') {
            $orderNo = $latestItem->order->order_number ?? '-';
            $this->errorMessage = "Transaksi ({$orderNo}) untuk IMEI ini masih berstatus DRAFT. Harap selesaikan pembayaran di kasir terlebih dahulu sebelum melakukan aktivasi garansi.";
            return;
        }

        // 2. Validasi jika transaksi terbaru dibatalkan atau diretur
        if ($latestItem->order && in_array($latestItem->order->order_status, ['CANCELLED', 'RETURNED'])) {
            $orderNo = $latestItem->order->order_number ?? '-';
            $this->errorMessage = "Transaksi ({$orderNo}) untuk IMEI ini telah dibatalkan atau diretur.";
            return;
        }

        // 3. Hanya proses OrderItem dari transaksi sah (COMPLETED atau PIUTANG)
        $validItems = $matchingItems->filter(function ($i) {
            return $i->order && in_array($i->order->order_status, ['COMPLETED', 'PIUTANG']);
        });

        if ($validItems->isEmpty()) {
            $this->errorMessage = 'Tidak ada transaksi penjualan yang sah (COMPLETED / PIUTANG) untuk Serial Number ini.';
            return;
        }

        // Cari OrderItem yang BELUM punya inspeksi (prioritas utama)
        $item = $validItems->first(function ($i) use ($search) {
            // Cek apakah OrderItem ini BELUM diinspeksi
            $hasInspection = \App\Models\DeviceInspection::where('imei', $search)
                ->where('inspectable_type', get_class($i))
                ->where('inspectable_id', $i->id)
                ->exists();
                
            return !$hasInspection; // Hanya ambil yang belum diinspeksi
        });

        if (!$item) {
            // Fallback: jika semua transaksi valid sudah diinspeksi, cek apakah ini kasus garansi gantung
            $anyMatch = $validItems->first();
            
            if ($anyMatch) {
                if ($anyMatch->order->business_unit_id != $activeUnitId) {
                    $this->errorMessage = 'Barang ini dibeli dari cabang lain. Anda hanya dapat melakukan aktivasi garansi untuk transaksi dari cabang Anda.';
                    return;
                }

                // Cek apakah perangkat ini sudah memiliki garansi aktif
                $hasActiveWarranty = \App\Models\Warranty::where('serial_number', $search)
                    ->where('order_item_id', $anyMatch->id)
                    ->where('status', 'active')
                    ->exists();

                if (!$hasActiveWarranty) {
                    // Kasus Garansi Gantung: Inspeksi QC sudah ada, tapi garansi belum terbentuk
                    $existingInspection = \App\Models\DeviceInspection::where('imei', $search)
                        ->where('inspectable_type', get_class($anyMatch))
                        ->where('inspectable_id', $anyMatch->id)
                        ->latest()
                        ->first();

                    if ($existingInspection) {
                        $this->foundItem = $anyMatch;
                        $this->generateWarranties($existingInspection);

                        if (count($this->generatedWarranties) > 0) {
                            $this->isSaved = true;
                            $this->isInspecting = false;
                            $this->dispatch('toast', 
                                title: 'Garansi Otomatis Diaktifkan', 
                                message: 'Perangkat ini sebelumnya belum memiliki garansi aktif. Kartu garansi berhasil digenerate otomatis!', 
                                type: 'success'
                            );
                            return;
                        }
                    }
                }

                $this->errorMessage = 'Semua transaksi untuk IMEI ini sudah pernah diaktivasi garansinya (Sudah ada Inspeksi & Garansi Aktif).';
            } else {
                $this->errorMessage = 'Barang dengan Serial Number tersebut tidak ditemukan di sistem.';
            }
            return;
        }

        if ($item->order->business_unit_id != $activeUnitId) {
            $this->errorMessage = 'Barang ini dibeli dari cabang lain. Anda hanya dapat melakukan aktivasi garansi untuk transaksi dari cabang Anda.';
            return;
        }

        $this->foundItem = $item;
    }

    public function startInspection()
    {
        if ($this->foundItem) {
            $this->isInspecting = true;
            $this->loadTemplate();
        }
    }

    private function loadTemplate()
    {
        $this->qc_results = [];
        
        $brandId = null;
        $deviceCategory = null;
        $variant = $this->foundItem->variant ?? null;
        
        // Cek brand_name dari ProductAccurate
        if ($variant) {
            $brandName = null;
            if ($variant instanceof \App\Models\ProductAccurate) {
                $brandName = $variant->brandName;
                $deviceCategory = \App\Models\QcTemplate::normalizeDeviceCategory($variant->categoryName);
            } elseif (method_exists($variant, 'accurateData') && $variant->accurateData) {
                $brandName = $variant->accurateData->brandName;
                $deviceCategory = \App\Models\QcTemplate::normalizeDeviceCategory($variant->accurateData->categoryName);
            }

            if ($brandName) {
                $brand = \App\Models\Brand::where('name', 'like', '%' . $brandName . '%')->first();
                $brandId = $brand->id ?? null;
            }
        }
        
        // Fallback: coba product->brand_id jika belum dapat
        if (!$brandId && isset($variant->product->brand_id)) {
            $brandId = $variant->product->brand_id;
        }

        $this->template = QcTemplate::findForBrandAndCategory($brandId, $deviceCategory);

        if ($this->template) {
            $items = $this->template->items;
            if (!is_array($items)) {
                $items = json_decode($items, true) ?? [];
            }

            foreach ($items as $item) {
                $this->qc_results[] = [
                    'name' => $item['name'] ?? 'Unknown',
                    'type' => $item['type'] ?? 'boolean',
                    'value' => ($item['type'] ?? 'boolean') === 'boolean' ? 1 : '',
                    'category' => $item['category'] ?? 'Lainnya'
                ];
            }
        }
    }

    public function submit()
    {
        $this->validate([
            'photo_depan' => 'required|image|max:5120',
            'photo_belakang' => 'required|image|max:5120',
            'photo_kiri' => 'required|image|max:5120',
            'photo_kanan' => 'required|image|max:5120',
            'photo_atas' => 'required|image|max:5120',
            'photo_bawah' => 'required|image|max:5120',
            'photo_box' => 'required|image|max:5120',
            'photo_kelengkapan' => 'required|image|max:5120',
        ]);

        $inspection = new DeviceInspection([
            'imei' => $this->searchQuery,
            'second_product_variant_id' => null, // Not a second hand device
            'qc_template_id' => $this->template?->id,
            'inspectable_type' => get_class($this->foundItem),
            'inspectable_id' => $this->foundItem->id,
            'label' => 'Aktivasi Garansi / Unboxing',
            'checklist_results' => $this->qc_results,
            'verdict' => 'pass', // Unboxing is always pass
            'inspector_notes' => $this->qc_notes,
            'inspected_by' => Auth::id(),
        ]);

        $inspection->calculateCounts();
        $inspection->save();

        // Save Photos
        $photos = [
            'photo_depan' => $this->photo_depan,
            'photo_belakang' => $this->photo_belakang,
            'photo_kiri' => $this->photo_kiri,
            'photo_kanan' => $this->photo_kanan,
            'photo_atas' => $this->photo_atas,
            'photo_bawah' => $this->photo_bawah,
            'photo_box' => $this->photo_box,
            'photo_kelengkapan' => $this->photo_kelengkapan,
        ];

        $photoLabels = [
            'photo_depan' => 'Tampak Depan',
            'photo_belakang' => 'Tampak Belakang',
            'photo_kiri' => 'Sisi Kiri',
            'photo_kanan' => 'Sisi Kanan',
            'photo_atas' => 'Sisi Atas',
            'photo_bawah' => 'Sisi Bawah',
            'photo_box' => 'Box / Stiker IMEI',
            'photo_kelengkapan' => 'Kelengkapan',
        ];

        foreach ($photos as $key => $photo) {
            $inspection->addMedia($photo->getRealPath())
                ->usingName($photo->getClientOriginalName())
                ->usingFileName($photo->getClientOriginalName())
                ->withCustomProperties([
                    'position' => str_replace('photo_', '', $key),
                    'label' => $photoLabels[$key] ?? $key,
                ])
                ->toMediaCollection('qc_photos');
        }

        $this->generateWarranties($inspection);

        $this->isSaved = true;
        $this->isInspecting = false;
        
        $this->dispatch('toast', title: 'Berhasil', message: 'Aktivasi Garansi berhasil disimpan!', type: 'success');
    }

    private function generateWarranties(DeviceInspection $inspection)
    {
        $order = $this->foundItem->order;
        $now = \Carbon\Carbon::now();
        $this->generatedWarranties = [];

        $actualSn = collect(explode(',', $this->foundItem->serial_number))
            ->map(fn($s) => trim($s))
            ->first(fn($s) => strcasecmp($s, trim($this->searchQuery)) === 0)
            ?? trim($this->searchQuery);
        $snToUse = strtoupper($actualSn);

        // 1. Cek apakah ada garansi yang sudah ada untuk SN ini dari proses Ganti Unit (replacement)
        //    Ini terjadi ketika unit pengganti sudah memiliki garansi yang di-transfer dari unit lama.
        $existingWarranties = \App\Models\Warranty::where(function($q) use ($snToUse) {
                $q->where('serial_number', $snToUse)
                  ->orWhere('serial_number', strtolower($snToUse));
            })
            ->where('order_item_id', $this->foundItem->id)
            ->whereNull('device_inspection_id') // Belum pernah di-QC aktivasi
            ->where('status', 'active')
            ->get();

        if ($existingWarranties->isNotEmpty()) {
            // Garansi dari replacement sudah ada, cukup tautkan inspeksi QC saja
            foreach ($existingWarranties as $warranty) {
                $warranty->device_inspection_id = $inspection->id;
                $warranty->serial_number = $snToUse;
                $warranty->save();
                $this->generatedWarranties[] = $warranty;
            }
            return; // Jangan buat garansi baru
        }

        // 2. Otomatis batalkan (void) garansi aktif dari transaksi sebelumnya untuk SN ini
        //    karena unit telah berpindah kepemilikan / dijual kembali ke pembeli baru.
        \App\Models\Warranty::where(function($q) use ($snToUse) {
                $q->where('serial_number', $snToUse)
                  ->orWhere('serial_number', strtolower($snToUse));
            })
            ->where('status', 'active')
            ->where('order_item_id', '!=', $this->foundItem->id)
            ->update([
                'status' => 'voided',
            ]);

        // 3. Calculate Warranties using Service (Returns Collection of WarrantyPolicy)
        $calculator = new \App\Services\WarrantyCalculatorService();
        $policies = $calculator->calculateWarranties($order, $this->foundItem);

        foreach ($policies as $policy) {
            $warranty = \App\Models\Warranty::create([
                'warranty_policy_id' => $policy->id, 
                'order_item_id' => $this->foundItem->id,
                'serial_number' => $snToUse,
                'customer_user_id' => $order->user_id,
                'type' => $policy->coverage_type, // full_cover atau ganti_unit
                'duration_days' => $policy->duration_days,
                'activated_at' => $now,
                'expires_at' => $now->copy()->addDays($policy->duration_days),
                'status' => 'active',
                'claims_used' => 0,
                'device_inspection_id' => $inspection->id,
                'source' => $policy->type === 'addon_warranty' ? 'purchase' : 'activation', // bedakan source
            ]);
            
            $this->generatedWarranties[] = $warranty;
        }
    }

    public function goBack()
    {
        if ($this->isSaved) {
            $this->isSaved = false;
            $this->foundItem = null;
            $this->searchQuery = '';
        } else if ($this->isInspecting) {
            $this->isInspecting = false;
        } else if ($this->foundItem) {
            $this->foundItem = null;
            $this->searchQuery = '';
        } else {
            return $this->redirectRoute('zoffline', navigate: true);
        }
    }

    public function render()
    {
        return view('livewire.zoffline.qc.warranty-activation');
    }
}
