<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BrandCapitalReportExport implements FromArray, WithHeadings, ShouldAutoSize, WithStyles, WithTitle, WithColumnFormatting
{
    protected array $rows;
    protected array $totals;
    protected string $periodLabel;

    public function __construct(array $rows, array $totals, string $periodLabel = '')
    {
        $this->rows = $rows;
        $this->totals = $totals;
        $this->periodLabel = $periodLabel;
    }

    public function title(): string
    {
        return $this->periodLabel ?: 'Modal & Persediaan Merek';
    }

    public function headings(): array
    {
        return [
            'MEREK',
            'STOCK',
            'PIUTANG',
            'SALDO',
            'LDU',
            'TOTAL PERSEDIAAN',
            'HUTANG',
            'MODAL',
            'TARGET',
            'SELISIH',
        ];
    }

    public function array(): array
    {
        $data = [];

        foreach ($this->rows as $row) {
            $data[] = [
                $row['name'],
                (float) $row['stock'],
                (float) $row['piutang'],
                (float) $row['saldo'],
                (float) $row['ldu'],
                (float) $row['total_persediaan'],
                (float) $row['hutang'],
                (float) $row['modal'],
                (float) $row['target'],
                (float) $row['selisih'],
            ];
        }

        $data[] = [
            'TOTAL',
            (float) ($this->totals['stock'] ?? 0),
            (float) ($this->totals['piutang'] ?? 0),
            (float) ($this->totals['saldo'] ?? 0),
            (float) ($this->totals['ldu'] ?? 0),
            (float) ($this->totals['total_persediaan'] ?? 0),
            (float) ($this->totals['hutang'] ?? 0),
            (float) ($this->totals['modal'] ?? 0),
            (float) ($this->totals['target'] ?? 0),
            (float) ($this->totals['selisih'] ?? 0),
        ];

        return $data;
    }

    public function columnFormats(): array
    {
        $format = '#,##0;(#,##0);"-"';
        return [
            'B' => $format,
            'C' => $format,
            'D' => $format,
            'E' => $format,
            'F' => $format,
            'G' => $format,
            'H' => $format,
            'I' => $format,
            'J' => $format,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $highestRow = count($this->rows) + 2; // 1 header + N rows + 1 total

        // Borders for entire table
        $sheet->getStyle("A1:J{$highestRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFD1D5DB'],
                ],
            ],
        ]);

        // Right-align numeric columns
        $sheet->getStyle("B2:J{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Conditional highlight on SELISIH column (J) for data rows
        foreach ($this->rows as $index => $row) {
            $excelRow = $index + 2;
            $selisih = (float) ($row['selisih'] ?? 0);

            if ($selisih > 0) {
                $sheet->getStyle("J{$excelRow}")->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFFECDD3'], // Rose-200
                    ],
                    'font' => ['color' => ['argb' => 'FF881337'], 'bold' => true],
                ]);
            } elseif ($selisih < 0) {
                $sheet->getStyle("J{$excelRow}")->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFFEF08A'], // Yellow-200
                    ],
                    'font' => ['color' => ['argb' => 'FF713F12'], 'bold' => true],
                ]);
            }
        }

        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5670']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ],
            $highestRow => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5670']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ],
        ];
    }
}
