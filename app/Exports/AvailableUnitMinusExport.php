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
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AvailableUnitMinusExport extends StringValueBinder implements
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
            'SellPhone ID',
            'ID SN',
            'IMEI / SN',
            'Unit Bisnis',
            'Gudang / Toko',
            'Tanggal Pembelian',
            'SKU Accurate',
            'Merek',
            'Model HP',
            'Harga Beli',
            'Minus Desc',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_TEXT,
            'G' => NumberFormat::FORMAT_TEXT,
            'J' => '#,##0',
        ];
    }

    public function title(): string
    {
        return 'Koreksi Minus Unit Available';
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->setAutoFilter('A1:K1');
        $sheet->freezePane('A2');

        $highestRow = max(2, count($this->rows) + 1);
        $sheet->getStyle("K2:K{$highestRow}")
            ->getAlignment()
            ->setWrapText(true)
            ->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getColumnDimension('K')->setAutoSize(false);
        $sheet->getColumnDimension('K')->setWidth(60);

        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => '1E293B']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'EEF2FF'],
                ],
            ],
            'K1' => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4F46E5'],
                ],
            ],
        ];
    }
}
