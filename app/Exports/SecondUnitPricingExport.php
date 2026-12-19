<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SecondUnitPricingExport extends StringValueBinder implements
    FromArray,
    WithHeadings,
    ShouldAutoSize,
    WithStyles,
    WithTitle,
    WithCustomValueBinder,
    WithColumnFormatting
{
    /**
     * @param array<int, array<int, mixed>> $rows
     */
    public function __construct(protected array $rows) {}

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
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'ID SN',
            'IMEI / SN',
            'SKU Accurate',
            'Nama Produk',
            'Merek',
            'Proyek',
            'Gudang / Toko',
            'Kondisi QC & Minus',
            'Umur Stok (Hari)',
            'HPP (Modal)',
            'Harga Accurate',
            'Harga Jual IMEI',
            'Catatan Harga',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'J' => '#,##0',
            'K' => '#,##0',
            'L' => '#,##0',
        ];
    }

    public function title(): string
    {
        return 'Kontrol Harga IMEI';
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->setAutoFilter('A1:M1');
        $sheet->freezePane('A2');

        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => '1E293B']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'EEF2FF'],
                ],
            ],
            'L1:M1' => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4F46E5'],
                ],
            ],
        ];
    }
}
