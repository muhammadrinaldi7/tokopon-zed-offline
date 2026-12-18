<?php

namespace App\Exports;

use App\Models\BrandCapitalGroup;
use App\Models\BrandCapitalOpeningBalance;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BrandCapitalSettingsTemplateExport implements WithMultipleSheets
{
    public function __construct(
        protected int $businessUnitId = 1,
        protected string $proyek = 'SJU'
    ) {}

    public function sheets(): array
    {
        return [
            new BrandCapitalSettingsTemplateDataSheet($this->businessUnitId, $this->proyek),
            new BrandCapitalSettingsGuideSheet(),
        ];
    }
}

class BrandCapitalSettingsTemplateDataSheet implements FromArray, WithHeadings, ShouldAutoSize, WithStyles, WithTitle, WithColumnFormatting
{
    public function __construct(
        protected int $businessUnitId,
        protected string $proyek
    ) {}

    public function title(): string
    {
        return 'Template Import';
    }

    public function headings(): array
    {
        return [
            'MEREK',
            'MARGIN_SPLIT_PERSEN',
            'TANGGAL_SALDO_AWAL',
            'SALDO_BANK_AWAL',
            'CATATAN',
        ];
    }

    public function array(): array
    {
        $groups = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('proyek', $this->proyek)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $latestBalances = BrandCapitalOpeningBalance::where('business_unit_id', $this->businessUnitId)
            ->orderBy('effective_date', 'desc')
            ->get()
            ->groupBy('brand_group_id')
            ->map(fn ($list) => $list->first());

        $today = now()->toDateString();
        $rows = [];

        foreach ($groups as $g) {
            $bal = $latestBalances->get($g->id);
            $rows[] = [
                $g->name,
                $g->isGrossMarginMode() ? 'MARGIN_AKTUAL' : (float) $g->margin_split_percentage,
                $bal?->effective_date?->format('Y-m-d') ?? $today,
                $bal ? (float) $bal->opening_balance : 0,
                $bal?->notes ?? 'Saldo Awal Pertama Kali',
            ];
        }

        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'B' => '0.00',
            'D' => '#,##0',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $rowCount = BrandCapitalGroup::where('business_unit_id', $this->businessUnitId)
            ->where('proyek', $this->proyek)
            ->where('is_active', true)
            ->count() + 1;

        $sheet->getStyle("A1:E{$rowCount}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFD1D5DB'],
                ],
            ],
        ]);

        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5670']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
        ];
    }
}

class BrandCapitalSettingsGuideSheet implements FromArray, WithHeadings, ShouldAutoSize, WithStyles, WithTitle
{
    public function title(): string
    {
        return 'Panduan Pengisian';
    }

    public function headings(): array
    {
        return ['KOLOM', 'PENJELASAN', 'CONTOH PENGISIAN', 'ATURAN'];
    }

    public function array(): array
    {
        return [
            ['MEREK', 'Nama kelompok merek sesuai master di sistem.', 'APPLE', 'JANGAN ubah ejaan nama MEREK dari sheet Template Import.'],
            ['MARGIN_SPLIT_PERSEN', 'Persentase penyisih margin dari Penjualan Bersih (SJU default 6%). Khusus SAB tertulis MARGIN_AKTUAL.', '6', 'SJU: angka 0 s/d 100 tanpa tanda %. SAB: biarkan MARGIN_AKTUAL (otomatis Penjualan Bersih - HPP).'],
            ['TANGGAL_SALDO_AWAL', 'Tanggal mulai berlakunya Saldo Bank Awal untuk rollforward harian.', '2026-12-17', 'Format YYYY-MM-DD (atau format tanggal Excel).'],
            ['SALDO_BANK_AWAL', 'Nominal saldo bank awal pada tanggal tersebut (Rupiah).', '500000000', 'Isi angka penuh tanpa Rp/titik; kosongkan jika hanya update Margin %.'],
            ['CATATAN', 'Keterangan singkat (opsional).', 'Saldo Awal Pertama Kali', 'Bebas diisi untuk audit catatan.'],
            ['HAK AKSES KOREKSI', 'Aturan timpa/koreksi Saldo Bank Awal yang sudah pernah diinput.', '-', 'Tim Finance/Purchase dapat mengisi pertama kali; hanya Superadmin yang bisa menimpa/mengoreksi saldo awal yang sudah ada.'],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5670']],
            ],
        ];
    }
}
