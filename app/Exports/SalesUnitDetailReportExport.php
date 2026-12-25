<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalesUnitDetailReportExport extends StringValueBinder implements
    FromArray,
    WithHeadings,
    WithColumnWidths,
    WithStyles,
    WithTitle,
    WithCustomValueBinder,
    WithColumnFormatting
{
    /**
     * @param array<int, array<int, mixed>> $data
     */
    public function __construct(protected array $data) {}

    public function bindValue(Cell $cell, $value)
    {
        if (is_int($value) || is_float($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);
            return true;
        }

        $strValue = (string) ($value ?? '');
        if ($strValue !== '' && in_array($strValue[0], ['=', '+', '-', '@'], true)) {
            $cell->getStyle()->setQuotePrefix(true);
        }

        $cell->setValueExplicit($strValue, DataType::TYPE_STRING);
        return true;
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
            'CABANG',
            'PROYEK',
            'KASIR',
            'SALES',
            'PELANGGAN',
            'TELEPON',
            'SKU',
            'NAMA PRODUK',
            'MERK PRODUK',
            'KATEGORI',
            'IMEI / SN',
            'VENDOR ASAL UNIT',
            'QTY',
            'HARGA SATUAN (Rp)',
            'DISKON ITEM (Rp)',
            'NAMA PROMO',
            'DISKON PROMO (Rp)',
            'KODE VOUCHER',
            'DISKON VOUCHER (Rp)',
            'DISKON POIN (Rp)',
            'SUBTOTAL (Rp)',
            'PENJUALAN BERSIH (Rp)',
            'HPP SATUAN (Rp)',
            'TOTAL MODAL / HPP (Rp)',
            'MARGIN KOTOR (Rp)',
            'MARGIN (%)',
            'METODE PEMBAYARAN',
            'BEBAN MDR ALOKASI (Rp)',
            'LABA BERSIH SETELAH MDR (Rp)',
            'CATATAN',
        ];
    }

    public function title(): string
    {
        return 'Detail Penjualan Per IMEI';
    }

    public function columnFormats(): array
    {
        return [
            'O' => NumberFormat::FORMAT_TEXT,
            'Q' => '#,##0',
            'R' => '#,##0',
            'S' => '#,##0',
            'U' => '#,##0',
            'W' => '#,##0',
            'X' => '#,##0',
            'Y' => '#,##0',
            'Z' => '#,##0',
            'AA' => '#,##0',
            'AB' => '#,##0',
            'AC' => '#,##0',
            'AD' => '0.00',
            'AF' => '#,##0',
            'AG' => '#,##0',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 13,
            'B' => 20,
            'C' => 20,
            'D' => 20,
            'E' => 18,
            'F' => 14,
            'G' => 18,
            'H' => 18,
            'I' => 22,
            'J' => 16,
            'K' => 18,
            'L' => 34,
            'M' => 16,
            'N' => 18,
            'O' => 22,
            'P' => 26,
            'Q' => 8,
            'R' => 18,
            'S' => 16,
            'T' => 24,
            'U' => 16,
            'V' => 16,
            'W' => 18,
            'X' => 16,
            'Y' => 18,
            'Z' => 20,
            'AA' => 18,
            'AB' => 20,
            'AC' => 18,
            'AD' => 12,
            'AE' => 22,
            'AF' => 20,
            'AG' => 24,
            'AH' => 28,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->setAutoFilter('A1:AH1');
        $sheet->freezePane('A2');

        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                    'size' => 10,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1C69D4'],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
            'Z1:AD1' => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                    'size' => 10,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '059669'],
                ],
            ],
            'AG1' => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                    'size' => 10,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '059669'],
                ],
            ],
        ];
    }
}
