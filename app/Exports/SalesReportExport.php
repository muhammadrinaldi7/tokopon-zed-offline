<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalesReportExport implements FromArray, WithHeadings, WithColumnWidths, WithStyles, WithTitle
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
            // 'WARNA',
            // 'STORAGE',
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
            'PENJUALAN BERSIH',
            'MODAL (Rp)',
            'METODE 1',
            'NOMINAL 1 (Rp)',
            'MDR 1 (%)',
            'BEBAN MDR 1 (Rp)',
            'TIPE BEBAN MDR 1',
            'NO KONTRAK 1',
            'METODE 2',
            'NOMINAL 2 (Rp)',
            'MDR 2 (%)',
            'BEBAN MDR 2 (Rp)',
            'TIPE BEBAN MDR 2',
            'NO KONTRAK 2',
            'METODE 3',
            'NOMINAL 3 (Rp)',
            'MDR 3 (%)',
            'BEBAN MDR 3 (Rp)',
            'TIPE BEBAN MDR 3',
            'NO KONTRAK 3',
            'METODE 4',
            'NOMINAL 4 (Rp)',
            'MDR 4 (%)',
            'BEBAN MDR 4 (Rp)',
            'TIPE BEBAN MDR 4',
            'NO KONTRAK 4',
            'TOTAL PEMBAYARAN'
        ];
    }

    public function title(): string
    {
        return 'Laporan Transaksi Penjualan';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 13, 'B' => 20, 'C' => 20, 'D' => 20, 'E' => 18,
            'F' => 18, 'G' => 22, 'H' => 15, 'I' => 16, 'J' => 16,
            'K' => 18, 'L' => 36, 'M' => 16, 'N' => 18, 'O' => 24,
            'P' => 24, 'Q' => 26, 'R' => 8,  'S' => 16, 'T' => 16,
            'U' => 24, 'V' => 16, 'W' => 16, 'X' => 16, 'Y' => 16,
            'Z' => 18, 'AA' => 18, 'AB' => 18,
            'AC' => 18, 'AD' => 16, 'AE' => 10, 'AF' => 15, 'AG' => 18, 'AH' => 18,
            'AI' => 18, 'AJ' => 16, 'AK' => 10, 'AL' => 15, 'AM' => 18, 'AN' => 18,
            'AO' => 18, 'AP' => 16, 'AQ' => 10, 'AR' => 15, 'AS' => 18, 'AT' => 18,
            'AU' => 18, 'AV' => 16, 'AW' => 10, 'AX' => 15, 'AY' => 18, 'AZ' => 18,
            'BA' => 20,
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
                    'startColor' => ['argb' => 'FF1C69D4'], // Brand Blue color
                ],
                'alignment' => [
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }
}
