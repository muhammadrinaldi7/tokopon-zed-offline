<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BrandCapitalReportExport implements WithMultipleSheets
{
    public function __construct(
        protected array $sjuRows,
        protected array $sjuTotals,
        protected string $periodLabel = '',
        protected array $sjuCashflowRows = [],
        protected array $sjuCashflowTotals = [],
        protected array $details = [],
        protected array $sabRows = [],
        protected array $sabTotals = [],
        protected array $sabCashflowRows = [],
        protected array $sabCashflowTotals = [],
        protected array $grandTotals = [],
        protected array $grandCashflowTotals = []
    ) {}

    public function sheets(): array
    {
        $moneyFmt = '#,##0;(#,##0);"-"';
        $qtyFmt = '#,##0';

        return [
            new BrandCapitalSummarySheet(
                $this->sjuRows,
                $this->sjuTotals,
                $this->sabRows,
                $this->sabTotals,
                $this->grandTotals
            ),
            new BrandCapitalCashflowSheet(
                $this->sjuCashflowRows,
                $this->sjuCashflowTotals,
                $this->sabCashflowRows,
                $this->sabCashflowTotals,
                $this->grandCashflowTotals
            ),
            new BrandCapitalDetailSheet(
                'Detail Stock',
                ['PROYEK', 'MEREK', 'SKU', 'NAMA PRODUK', 'GUDANG', 'QTY', 'TOTAL HPP'],
                $this->details['stock'] ?? [],
                ['F' => $qtyFmt, 'G' => $moneyFmt],
                [5, 6]
            ),
            new BrandCapitalDetailSheet(
                'Detail LDU',
                ['PROYEK', 'MEREK', 'SKU', 'NAMA PRODUK', 'GUDANG', 'QTY', 'TOTAL HPP'],
                $this->details['ldu'] ?? [],
                ['F' => $qtyFmt, 'G' => $moneyFmt],
                [5, 6]
            ),
            new BrandCapitalDetailSheet(
                'Detail Piutang',
                ['PROYEK', 'MEREK', 'NO FAKTUR', 'TGL FAKTUR', 'CUSTOMER', 'SKU', 'NAMA ITEM', 'QTY', 'SISA PIUTANG'],
                $this->details['piutang'] ?? [],
                ['H' => $qtyFmt, 'I' => $moneyFmt],
                [7, 8]
            ),
            new BrandCapitalDetailSheet(
                'Detail Hutang',
                ['PROYEK', 'MEREK', 'NO FAKTUR', 'TGL FAKTUR', 'VENDOR', 'SKU', 'NAMA ITEM', 'QTY', 'SISA HUTANG'],
                $this->details['hutang'] ?? [],
                ['H' => $qtyFmt, 'I' => $moneyFmt],
                [7, 8]
            ),
            new BrandCapitalDetailSheet(
                'Detail Pencairan Piutang',
                ['PROYEK', 'MEREK', 'NO FAKTUR', 'NO BUKTI BAYAR', 'TGL FAKTUR', 'TGL CAIR', 'CUSTOMER', 'NAMA ITEM', 'QTY', 'NOMINAL CAIR'],
                $this->details['pencairan_piutang'] ?? [],
                ['I' => $qtyFmt, 'J' => $moneyFmt],
                [8, 9]
            ),
            new BrandCapitalDetailSheet(
                'Detail Penjualan Tunai',
                ['PROYEK', 'MEREK', 'NO ORDER', 'TANGGAL', 'CABANG', 'METODE BAYAR', 'NAMA PRODUK', 'QTY', 'NOMINAL SETELAH MDR'],
                $this->details['penjualan_tunai'] ?? [],
                ['H' => $qtyFmt, 'I' => $moneyFmt],
                [7, 8]
            ),
            new BrandCapitalDetailSheet(
                'Detail Pembayaran Utang',
                ['PROYEK', 'MEREK', 'NO FAKTUR', 'NO BUKTI BAYAR', 'TGL FAKTUR', 'TGL BAYAR', 'VENDOR', 'NAMA ITEM', 'QTY', 'NOMINAL BAYAR'],
                $this->details['pembayaran_utang'] ?? [],
                ['I' => $qtyFmt, 'J' => $moneyFmt],
                [8, 9]
            ),
            new BrandCapitalDetailSheet(
                'Detail Penyisih Margin',
                ['PROYEK', 'MEREK', 'NO ORDER', 'TANGGAL', 'NAMA PRODUK', 'QTY', 'PENJUALAN BERSIH', 'PENYISIH MARGIN'],
                $this->details['pemisahan_margin'] ?? [],
                [
                    'F' => $qtyFmt,
                    'G' => $moneyFmt,
                    'H' => $moneyFmt,
                ],
                [5, 6, 7]
            ),
        ];
    }
}

class BrandCapitalSummarySheet implements FromArray, WithHeadings, ShouldAutoSize, WithStyles, WithTitle, WithColumnFormatting
{
    public function __construct(
        protected array $sjuRows,
        protected array $sjuTotals,
        protected array $sabRows = [],
        protected array $sabTotals = [],
        protected array $grandTotals = []
    ) {}

    public function title(): string
    {
        return 'Modal & Persediaan';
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

    protected function formatSummaryRow(string $label, array $metrics): array
    {
        return [
            $label,
            (float) ($metrics['stock'] ?? 0),
            (float) ($metrics['piutang'] ?? 0),
            (float) ($metrics['saldo'] ?? 0),
            (float) ($metrics['ldu'] ?? 0),
            (float) ($metrics['total_persediaan'] ?? 0),
            (float) ($metrics['hutang'] ?? 0),
            (float) ($metrics['modal'] ?? 0),
            (float) ($metrics['target'] ?? 0),
            (float) ($metrics['selisih'] ?? 0),
        ];
    }

    public function array(): array
    {
        $data = [];

        foreach ($this->sjuRows as $row) {
            $data[] = $this->formatSummaryRow($row['name'], $row);
        }

        $hasSab = !empty($this->sabRows);
        $data[] = $this->formatSummaryRow($hasSab ? 'TOTAL SJU' : 'TOTAL', $this->sjuTotals);

        if ($hasSab) {
            $data[] = array_fill(0, 10, '');
            $data[] = array_merge(['PROYEK SAB'], array_fill(0, 9, ''));

            foreach ($this->sabRows as $row) {
                $data[] = $this->formatSummaryRow($row['name'], $row);
            }

            $data[] = $this->formatSummaryRow('TOTAL SAB', $this->sabTotals);
            $data[] = $this->formatSummaryRow('GRAND TOTAL (SJU + SAB)', $this->grandTotals);
        }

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
        $borderStyle = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFD1D5DB'],
                ],
            ],
        ];
        $tealRowStyle = [
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5670']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ];

        $sjuCount = count($this->sjuRows);
        $sjuEndRow = $sjuCount + 2; // +1 header, +1 TOTAL SJU

        $sheet->getStyle("A1:J{$sjuEndRow}")->applyFromArray($borderStyle);
        $sheet->getStyle("B2:J{$sjuEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $styles = [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5670']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ],
            $sjuEndRow => $tealRowStyle,
        ];

        $applySelisihColor = function (int $excelRow, float $selisih) use ($sheet) {
            if ($selisih > 0) {
                $sheet->getStyle("J{$excelRow}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFECDD3']],
                    'font' => ['color' => ['argb' => 'FF881337'], 'bold' => true],
                ]);
            } elseif ($selisih < 0) {
                $sheet->getStyle("J{$excelRow}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF08A']],
                    'font' => ['color' => ['argb' => 'FF713F12'], 'bold' => true],
                ]);
            }
        };

        foreach ($this->sjuRows as $index => $row) {
            $applySelisihColor($index + 2, (float) ($row['selisih'] ?? 0));
        }

        if (!empty($this->sabRows)) {
            $sabHeaderRow = $sjuEndRow + 2; // +1 blank row, +1 PROYEK SAB subheader
            $sabDataStart = $sabHeaderRow + 1;
            $sabTotalRow = $sabDataStart + count($this->sabRows);
            $grandTotalRow = $sabTotalRow + 1;

            $sheet->getStyle("A{$sabHeaderRow}:J{$grandTotalRow}")->applyFromArray($borderStyle);
            $sheet->getStyle("B{$sabDataStart}:J{$grandTotalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            foreach ($this->sabRows as $index => $row) {
                $applySelisihColor($sabDataStart + $index, (float) ($row['selisih'] ?? 0));
            }

            $styles[$sabHeaderRow] = [
                'font' => ['bold' => true, 'color' => ['argb' => 'FF1B5670'], 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE2E8F0']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ];
            $styles[$sabTotalRow] = $tealRowStyle;
            $styles[$grandTotalRow] = [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0F384A']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ];
        }

        return $styles;
    }
}

class BrandCapitalCashflowSheet implements FromArray, WithHeadings, ShouldAutoSize, WithStyles, WithTitle, WithColumnFormatting
{
    public function __construct(
        protected array $sjuRows,
        protected array $sjuTotals,
        protected array $sabRows = [],
        protected array $sabTotals = [],
        protected array $grandTotals = []
    ) {}

    public function title(): string
    {
        return 'Rincian Saldo Bank';
    }

    public function headings(): array
    {
        return [
            'MEREK',
            'SALDO BANK AWAL',
            '(+) PENCAIRAN PIUTANG',
            '(+) PENJUALAN TUNAI',
            '(-) PEMBAYARAN UTANG',
            '(-) PENYISIH MARGIN',
            'SALDO AKHIR',
        ];
    }

    protected function formatCashflowRow(string $label, array $metrics): array
    {
        return [
            $label,
            (float) ($metrics['saldo_awal'] ?? 0),
            (float) ($metrics['pencairan_piutang'] ?? 0),
            (float) ($metrics['penjualan_tunai'] ?? 0),
            (float) ($metrics['pembayaran_utang'] ?? 0),
            (float) ($metrics['pemisahan_margin'] ?? 0),
            (float) ($metrics['saldo_akhir'] ?? 0),
        ];
    }

    public function array(): array
    {
        $data = [];

        foreach ($this->sjuRows as $row) {
            $data[] = $this->formatCashflowRow($row['name'], $row);
        }

        $hasSab = !empty($this->sabRows);
        $data[] = $this->formatCashflowRow($hasSab ? 'TOTAL SJU' : 'TOTAL', $this->sjuTotals);

        if ($hasSab) {
            $data[] = array_fill(0, 7, '');
            $data[] = array_merge(['PROYEK SAB'], array_fill(0, 6, ''));

            foreach ($this->sabRows as $row) {
                $data[] = $this->formatCashflowRow($row['name'], $row);
            }

            $data[] = $this->formatCashflowRow('TOTAL SAB', $this->sabTotals);
            $data[] = $this->formatCashflowRow('GRAND TOTAL (SJU + SAB)', $this->grandTotals);
        }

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
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $borderStyle = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFD1D5DB'],
                ],
            ],
        ];
        $tealRowStyle = [
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5670']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ];

        $sjuEndRow = count($this->sjuRows) + 2;

        $sheet->getStyle("A1:G{$sjuEndRow}")->applyFromArray($borderStyle);
        $sheet->getStyle("B2:G{$sjuEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $styles = [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5670']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ],
            $sjuEndRow => $tealRowStyle,
        ];

        if (!empty($this->sabRows)) {
            $sabHeaderRow = $sjuEndRow + 2;
            $sabDataStart = $sabHeaderRow + 1;
            $sabTotalRow = $sabDataStart + count($this->sabRows);
            $grandTotalRow = $sabTotalRow + 1;

            $sheet->getStyle("A{$sabHeaderRow}:G{$grandTotalRow}")->applyFromArray($borderStyle);
            $sheet->getStyle("B{$sabDataStart}:G{$grandTotalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $styles[$sabHeaderRow] = [
                'font' => ['bold' => true, 'color' => ['argb' => 'FF1B5670'], 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE2E8F0']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ];
            $styles[$sabTotalRow] = $tealRowStyle;
            $styles[$grandTotalRow] = [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0F384A']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ];
        }

        return $styles;
    }
}

class BrandCapitalDetailSheet implements FromArray, WithHeadings, ShouldAutoSize, WithStyles, WithTitle, WithColumnFormatting
{
    public function __construct(
        protected string $sheetTitle,
        protected array $sheetHeadings,
        protected array $rows,
        protected array $numericColFormats = [],
        protected array $sumColIndices = []
    ) {}

    public function title(): string
    {
        return mb_substr($this->sheetTitle, 0, 31);
    }

    public function headings(): array
    {
        return $this->sheetHeadings;
    }

    public function array(): array
    {
        $data = $this->rows;
        $colCount = count($this->sheetHeadings);
        $totalRow = array_fill(0, $colCount, '');
        $totalRow[0] = 'TOTAL';

        foreach ($this->sumColIndices as $idx) {
            $sum = 0.0;
            foreach ($this->rows as $r) {
                $sum += (float) ($r[$idx] ?? 0);
            }
            $totalRow[$idx] = $sum;
        }

        $data[] = $totalRow;

        return $data;
    }

    public function columnFormats(): array
    {
        return $this->numericColFormats;
    }

    public function styles(Worksheet $sheet): array
    {
        $colCount = count($this->sheetHeadings);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $highestRow = count($this->rows) + 2;

        $sheet->setAutoFilter("A1:{$lastCol}1");

        $sheet->getStyle("A1:{$lastCol}{$highestRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFD1D5DB'],
                ],
            ],
        ]);

        foreach (array_keys($this->numericColFormats) as $colLetter) {
            $sheet->getStyle("{$colLetter}2:{$colLetter}{$highestRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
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
