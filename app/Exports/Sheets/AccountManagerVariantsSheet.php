<?php

namespace App\Exports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AccountManagerVariantsSheet implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    public function __construct(
        private readonly array $analysis
    ) {}

    public function title(): string
    {
        return 'Rincian Varian';
    }

    public function headings(): array
    {
        $headers = [
            'NO',
            'NAMA PRODUK / VARIAN',
            'QTY SEBELUM',
            'QTY PROMO',
            'SELISIH',
            '% PERUBAHAN',
            'AMOUNT SEBELUM',
            'AMOUNT PROMO',
            'SELISIH AMOUNT',
            '% AMOUNT',
        ];

        if (($this->analysis['promo_type'] ?? 'ig') === 'real') {
            $headers[] = 'QTY KLAIM POS';
            $headers[] = 'DISKON POS';
        }

        return $headers;
    }

    public function array(): array
    {
        $isReal = ($this->analysis['promo_type'] ?? 'ig') === 'real';
        $rows = [];
        foreach ($this->analysis['rows'] as $idx => $row) {
            $entry = [
                $idx + 1,
                $row['name'],
                (int) $row['qty_before'],
                (int) $row['qty_promo'],
                (int) $row['qty_diff'],
                $this->formatPct($row['qty_pct']),
                (float) $row['amount_before'],
                (float) $row['amount_promo'],
                (float) $row['amount_diff'],
                $this->formatPct($row['amount_pct']),
            ];

            if ($isReal) {
                $entry[] = (int) ($row['promo_used_qty'] ?? 0);
                $entry[] = (float) ($row['promo_discount'] ?? 0);
            }

            $rows[] = $entry;
        }

        $totals = $this->analysis['totals'];
        $totalRow = [
            '',
            'TOTAL',
            (int) $totals['qty_before'],
            (int) $totals['qty_promo'],
            (int) $totals['qty_diff'],
            $this->formatPct($totals['qty_pct']),
            (float) $totals['amount_before'],
            (float) $totals['amount_promo'],
            (float) $totals['amount_diff'],
            $this->formatPct($totals['amount_pct']),
        ];

        if ($isReal) {
            $usage = $this->analysis['promo_usage'] ?? [];
            $totalRow[] = (int) ($usage['claimed_qty'] ?? 0);
            $totalRow[] = (float) ($usage['total_discount'] ?? 0);
        }

        $rows[] = $totalRow;

        return $rows;
    }

    public function columnFormats(): array
    {
        $formats = [
            'C' => '#,##0',
            'D' => '#,##0',
            'E' => '#,##0',
            'G' => '#,##0',
            'H' => '#,##0',
            'I' => '#,##0',
        ];

        if (($this->analysis['promo_type'] ?? 'ig') === 'real') {
            $formats['K'] = '#,##0';
            $formats['L'] = '#,##0';
        }

        return $formats;
    }

    public function styles(Worksheet $sheet): array
    {
        $totalRowIndex = count($this->analysis['rows']) + 2;

        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF1E3A5F'],
                ],
            ],
            $totalRowIndex => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFE2E8F0'],
                ],
            ],
        ];
    }

    private function formatPct(?float $pct): string
    {
        if ($pct === null) {
            return '—';
        }

        $sign = $pct > 0 ? '+' : '';

        return $sign . number_format($pct, 2, ',', '.') . '%';
    }
}
