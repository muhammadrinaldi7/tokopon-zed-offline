<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ManagementSalesReportExport implements FromArray, WithHeadings, WithColumnWidths, WithStyles, WithTitle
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
            'TANGGAL',
            'NO. ORDER',
            'NO. INVOICE',
            'NO. SALES ORDER(SO)',
            'UNIT BISNIS',
            'KASIR',
            'SALES',
            'PELANGGAN',
            'TELEPON',
            'CABANG',
            'PROYEK',
            'SKU',
            'NAMA PRODUK',
            'MERK PRODUK',
            'CATEGORY',
            'VENDOR',
            'SN (SerialNumber)',
            'CATATAN',
            'QTY',
            'HARGA SATUAN (Rp)',
            'DISKON ITEM (Rp)',
            'NAMA PROMO',
            'DISKON PROMO (Rp)',
            'KODE VOUCHER',
            'DISKON VOUCHER (Rp)',
            'DISKON POIN (Rp)',
            'SUBTOTAL ITEM (Rp)',
            'PENJUALAN BERSIH (Rp)',
            'HPP (Rp)',
            'MARGIN (Rp)',
            'MARGIN (%)'
        ];
    }

    public function title(): string
    {
        return 'Laporan Penjualan Management';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 13, 'B' => 20, 'C' => 20, 'D' => 20, 'E' => 18,
            'F' => 18, 'G' => 18, 'H' => 22, 'I' => 15, 'J' => 16,
            'K' => 16, 'L' => 18, 'M' => 36, 'N' => 16, 'O' => 18,
            'P' => 24, 'Q' => 24, 'R' => 26, 'S' => 8,  'T' => 16,
            'U' => 16, 'V' => 24, 'W' => 16, 'X' => 16, 'Y' => 16,
            'Z' => 16, 'AA' => 18, 'AB' => 18, 'AC' => 18, 'AD' => 18,
            'AE' => 12,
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
                    'startColor' => ['argb' => 'FF1E293B'], // Dark slate / corporate navy header
                ],
                'alignment' => [
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }
}
