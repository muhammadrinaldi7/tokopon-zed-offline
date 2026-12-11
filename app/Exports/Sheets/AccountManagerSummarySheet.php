<?php

namespace App\Exports\Sheets;

use App\Models\MarketingPromo;
use App\Models\Promo;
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
    /** @var array<int, int> */
    private array $headerRows = [];

    /** @var array<int, int> */
    private array $numberRows = [];

    private int $metaLastRow = 1;

    public function __construct(
        private readonly MarketingPromo|Promo $promo,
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
        $isRealPromo = $this->promo instanceof Promo;

        $promoPeriod = $periods['promo']
            ? $periods['promo']['start']->format('d-m-Y') . ' s/d ' . $periods['promo']['end']->format('d-m-Y')
            : '-';
        $beforePeriod = $periods['before']
            ? $periods['before']['start']->format('d-m-Y') . ' s/d ' . $periods['before']['end']->format('d-m-Y')
            : '-';

        $beforeDays = (int) ($periods['before_days'] ?? $periods['days'] ?? 0);
        $promoDays = (int) ($periods['promo_days'] ?? $periods['days'] ?? 0);
        $daysLabel = $beforeDays !== $promoDays
            ? "Pembanding: {$beforeDays} hari | Promo: {$promoDays} hari"
            : $promoDays;

        $rows = [
            ['Jenis Promo', $isRealPromo ? 'Promo Riil (POS)' : 'Promo IG'],
            ['Nama Promo', $this->promo->name],
        ];

        if ($isRealPromo) {
            $scopeLabel = $this->promo->apply_to_all_items ? 'Semua Produk' : 'SKU Target';
            if ($this->promo->is_bundle) {
                $scopeLabel .= ' + Bundling';
            }
            $rows[] = ['Kode Promo', $this->promo->code ?: '-'];
            $rows[] = ['Cakupan', $scopeLabel];
        } else {
            $posted = $periods['posted_at']?->format('d-m-Y') ?? '-';
            $rows[] = ['Tanggal Posting', $posted];
        }

        $rows[] = ['Status', $periods['status'] ?? '-'];
        $rows[] = ['Mode Perbandingan', ! empty($periods['is_custom']) ? 'Custom Range' : 'Default Promo'];
        $rows[] = ['Periode Promo', $promoPeriod];
        $rows[] = ['Periode Pembanding', $beforePeriod];
        $rows[] = ['Jumlah Hari', $daysLabel];

        $this->metaLastRow = count($rows);
        $rows[] = [];

        $this->headerRows = [];
        $this->numberRows = [];

        $rows[] = ['Indikator', 'Sebelum', 'Selama', 'Selisih', '% Perubahan'];
        $this->headerRows[] = count($rows);

        $rows[] = [
            'QTY',
            (int) $totals['qty_before'],
            (int) $totals['qty_promo'],
            (int) $totals['qty_diff'],
            $this->formatPct($totals['qty_pct']),
        ];
        $this->numberRows[] = count($rows);

        $rows[] = [
            'AMOUNT',
            (float) $totals['amount_before'],
            (float) $totals['amount_promo'],
            (float) $totals['amount_diff'],
            $this->formatPct($totals['amount_pct']),
        ];
        $this->numberRows[] = count($rows);

        if ($isRealPromo && isset($this->analysis['promo_usage'])) {
            $usage = $this->analysis['promo_usage'];
            $rows[] = [];
            $rows[] = ['Realisasi Pemakaian Promo (POS)', 'Nilai'];
            $this->headerRows[] = count($rows);

            $rows[] = ['Transaksi Memakai Promo', (int) ($usage['orders_count'] ?? 0)];
            $this->numberRows[] = count($rows);

            $rows[] = ['Unit Memakai Promo', (int) ($usage['claimed_qty'] ?? 0)];
            $this->numberRows[] = count($rows);

            $rows[] = ['Total Diskon Promo Riil', (float) ($usage['total_discount'] ?? 0)];
            $this->numberRows[] = count($rows);

            $rows[] = ['Penjualan Bersih Berpromo', (float) ($usage['claimed_amount'] ?? 0)];
            $this->numberRows[] = count($rows);
        }

        return $rows;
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
        if (empty($this->headerRows)) {
            $this->array();
        }

        foreach ($this->numberRows as $rowIdx) {
            $sheet->getStyle("B{$rowIdx}:D{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("A{$rowIdx}")->getFont()->setBold(true);
        }

        $styles = [
            "A1:A{$this->metaLastRow}" => ['font' => ['bold' => true]],
        ];

        foreach ($this->headerRows as $headerRowIdx) {
            $styles[$headerRowIdx] = [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF1E3A5F'],
                ],
            ];
        }

        return $styles;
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
