<?php

namespace App\Exports;

use App\Models\SellPhone;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LaporanPembelianExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    protected $search;
    protected $filterStartDate;
    protected $filterEndDate;
    protected $filterBranchId;
    protected $filterStatus;
    protected $filterSalesId;
    
    private $rowNumber = 0;

    public function __construct($filters)
    {
        $this->search = $filters['search'] ?? '';
        $this->filterStartDate = $filters['filterStartDate'] ?? '';
        $this->filterEndDate = $filters['filterEndDate'] ?? '';
        $this->filterBranchId = $filters['filterBranchId'] ?? '';
        $this->filterStatus = $filters['filterStatus'] ?? '';
        $this->filterSalesId = $filters['filterSalesId'] ?? '';
    }

    public function query()
    {
        $query = SellPhone::query()
            ->with([
                'user',
                'handledBy',
                'salesBy',
                'branch',
                'productAccurate',
                'latestApprovalRequest.histories.actedBy'
            ])
            ->where('business_unit_id', 2);

        if (!empty($this->search)) {
            $query->where(function($q) {
                $q->where('invoice_number', 'like', '%' . $this->search . '%')
                  ->orWhere('phone_model', 'like', '%' . $this->search . '%')
                  ->orWhere('phone_brand', 'like', '%' . $this->search . '%')
                  ->orWhere('imei', 'like', '%' . $this->search . '%')
                  ->orWhereHas('salesBy', function($sq) {
                      $sq->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('employee_no', 'like', '%' . $this->search . '%');
                  })
                  ->orWhereHas('handledBy', function($hq) {
                      $hq->where('name', 'like', '%' . $this->search . '%');
                  })
                  ->orWhereHas('user', function($uq) {
                      $uq->where('name', 'like', '%' . $this->search . '%');
                  });
            });
        }

        if (!empty($this->filterStartDate)) {
            $query->whereDate('created_at', '>=', $this->filterStartDate);
        }

        if (!empty($this->filterEndDate)) {
            $query->whereDate('created_at', '<=', $this->filterEndDate);
        }

        if (!empty($this->filterBranchId)) {
            $query->where('branch_id', $this->filterBranchId);
        }

        if (!empty($this->filterSalesId)) {
            $query->where('sales_id', $this->filterSalesId);
        }

        if (!empty($this->filterStatus)) {
            $query->where('status', $this->filterStatus);
        }

        return $query->orderBy('created_at', 'desc');
    }

    public function headings(): array
    {
        return [
            'No',
            'Tanggal Transaksi',
            'No. Invoice',
            'Merek & Model HP',
            'Deskripsi',
            'Kategori',
            'Proyek',
            'Handled By (Frontliner)',
            'Tenaga Penjual (Sales)',
            'No. Karyawan Sales',
            'Cabang',
            'Customer',
            'Status',
            'Qty',
            'Harga Dasar',
            'Harga Sistem',
            'Harga Beli Aktual',
            'Catatan Approval',
        ];
    }

    public function map($sellPhone): array
    {
        $this->rowNumber++;

        $kategori = $sellPhone->productAccurate ? $sellPhone->productAccurate->categoryName : '-';
        $proyek = $sellPhone->productAccurate ? $sellPhone->productAccurate->proyek : '-';
        $hargaDasar = $sellPhone->productAccurate ? $sellPhone->productAccurate->buy_price : 0;

        $approval = $sellPhone->latestApprovalRequest;

        // Ambil note dari approval history
        $historyNotes = [];
        if ($approval && $approval->histories && $approval->histories->isNotEmpty()) {
            foreach ($approval->histories as $history) {
                if (!empty($history->notes)) {
                    $historyNotes[] = $history->notes;
                }
            }
        }

        // Fallback jika tidak tercatat di history tapi ada di kolom SellPhone
        if (empty($historyNotes)) {
            if ($sellPhone->price_adjustment_reason) {
                $historyNotes[] = "Penyesuaian Harga: " . $sellPhone->price_adjustment_reason;
            }
            if ($sellPhone->reject_reason) {
                $historyNotes[] = "Alasan Reject: " . $sellPhone->reject_reason;
            }
        }

        if (!empty($sellPhone->catatan_harga)) {
            array_unshift($historyNotes, "Catatan Nego FL: " . $sellPhone->catatan_harga);
        }

        $catatanApproval = !empty($historyNotes) ? implode("\n", $historyNotes) : '-';

        return [
            $this->rowNumber,
            $sellPhone->created_at->format('Y-m-d H:i:s'),
            $sellPhone->invoice_number ?: '-',
            $sellPhone->phone_brand . ' - ' . $sellPhone->phone_model,
            $sellPhone->minus_desc ?: '-',
            $kategori,
            $proyek,
            $sellPhone->handledBy ? $sellPhone->handledBy->name : '-',
            $sellPhone->salesBy ? $sellPhone->salesBy->name : '-',
            $sellPhone->salesBy ? ($sellPhone->salesBy->employee_no ?? '-') : '-',
            $sellPhone->branch ? $sellPhone->branch->name : '-',
            $sellPhone->user ? $sellPhone->user->name : 'Tamu',
            $sellPhone->status,
            1,
            $hargaDasar,
            $sellPhone->original_appraised_value ?? 0,
            $sellPhone->appraised_value ?? 0,
            $catatanApproval,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // Wrap text & atur lebar kolom Deskripsi (Kolom E)
        $sheet->getColumnDimension('E')->setAutoSize(false);
        $sheet->getColumnDimension('E')->setWidth(45);
        $sheet->getStyle('E')->getAlignment()->setWrapText(true);

        // Format kolom Qty (Kolom N) rata tengah
        $sheet->getStyle('N')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // Wrap text & atur lebar kolom Catatan Approval (bergeser ke Kolom R karena penambahan Qty)
        $sheet->getColumnDimension('R')->setAutoSize(false);
        $sheet->getColumnDimension('R')->setWidth(48);
        $sheet->getStyle('R')->getAlignment()->setWrapText(true);

        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
