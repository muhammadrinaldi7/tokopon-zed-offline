<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalesVendorReportExport implements FromArray, WithHeadings, WithColumnWidths, WithStyles, WithTitle
{
    protected array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function array(): array
    {
        return $this->data;
    }

    public function headings(): array
    {
        return [
            'VENDOR',
            'CABANG',
            'TANGGAL',
            'NO. ORDER',
            'NO. INVOICE',
            'KASIR',
            'SALES',
            'PELANGGAN',
            'SKU',
            'NAMA PRODUK',
            'SN (SerialNumber)',
            'QTY',
            'CATATAN',
            'HARGA SATUAN (Rp)',
            'DISKON ITEM (Rp)',
            'DISKON PROMO (Rp)',
            'SUBTOTAL ITEM (Rp)',
            'PENJUALAN BERSIH (Rp)',
            'MODAL (Rp)'
        ];
    }

    public function title(): string
    {
        return 'Laporan Penjualan Per Vendor';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 26, 'B' => 16, 'C' => 13, 'D' => 20, 'E' => 20,
            'F' => 18, 'G' => 18, 'H' => 22, 'I' => 18, 'J' => 36,
            'K' => 24, 'L' => 8,  'M' => 26, 'N' => 16, 'O' => 16,
            'P' => 16, 'Q' => 18, 'R' => 18, 'S' => 18,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['argb' => 'FFFFFFFF'],
                    'size' => 11,
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF059669'], // Emerald 600
                ],
                'alignment' => [
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }
}
