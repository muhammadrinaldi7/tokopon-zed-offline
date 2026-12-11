<?php

namespace App\Exports\Sheets;

use App\Models\MarketingPromo;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AccountManagerSummarySheet implements FromArray, ShouldAutoSize, WithColumnFormatting, WithStrictNullComparison, WithStyles, WithTitle
{
    public function __construct(
        private readonly MarketingPromo $promo,
        private readonly array $analysis
    ) {}

    public function title(): string
    {
        return 'Ringkasan';
    }

    public function array(): array
    {
        $periods = $this->analysis['periods'];
        $totals = $this->analysis['totals'];

        $posted = $periods['posted_at']?->format('d-m-Y') ?? '-';
        $promoPeriod = $periods['promo']
            ? $periods['promo']['start']->format('d-m-Y') . ' s/d ' . $periods['promo']['end']->format('d-m-Y')
            : '-';
        $beforePeriod = $periods['before']
            ? $periods['before']['start']->format('d-m-Y') . ' s/d ' . $periods['before']['end']->format('d-m-Y')
            : '-';

        return [
            ['Nama Promo', $this->promo->name],
            ['Status', $periods['status'] ?? '-'],
            ['Tanggal Posting', $posted],
            ['Periode Promo', $promoPeriod],
            ['Periode Sebelum', $beforePeriod],
            ['Jumlah Hari', (int) ($periods['days'] ?? 0)],
            [],
            ['Indikator', 'Sebelum', 'Selama', 'Selisih', '% Perubahan'],
            [
                'QTY',
                (int) $totals['qty_before'],
                (int) $totals['qty_promo'],
                (int) $totals['qty_diff'],
                $this->formatPct($totals['qty_pct']),
            ],
            [
                'AMOUNT',
                (float) $totals['amount_before'],
                (float) $totals['amount_promo'],
                (float) $totals['amount_diff'],
                $this->formatPct($totals['amount_pct']),
            ],
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => '#,##0',
            'C' => '#,##0',
            'D' => '#,##0',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('B9:D9')->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle('B10:D10')->getNumberFormat()->setFormatCode('#,##0');

        return [
            'A1:A6' => ['font' => ['bold' => true]],
            8 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF1E3A5F'],
                ],
            ],
            'A9:A10' => ['font' => ['bold' => true]],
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
