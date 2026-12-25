<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class InvoiceReportExport implements FromArray, WithHeadings, WithColumnWidths, WithStyles, WithTitle
{
    protected array $data;
    protected array $uniqueProjects = [];

    public function __construct(array $data)
    {
        $this->data = $data;

        $projects = [];
        foreach ($this->data as $item) {
            if (!empty($item['proyek'])) {
                foreach (array_keys($item['proyek']) as $p) {
                    $projects[$p] = true;
                }
            }
        }
        $this->uniqueProjects = array_keys($projects);
        sort($this->uniqueProjects);
        
        \Illuminate\Support\Facades\Log::info("EXPORT_EXCEL_DEBUG: Unique Projects Found: " . json_encode($this->uniqueProjects));
    }

    public function array(): array
    {
        $formatted = [];
        foreach ($this->data as $item) {
            $rowValues = [
                $item['created_at'] ?? '-',
                $item['nama_kasir'] ?? '-',
                $item['jam'] ?? '-',
                $item['nama_toko'] ?? '-',
                $item['accurate_invoice_no'] ?? '-',
                $item['order_number'] ?? '-',
                $item['catatan'] ?? '-',
                $item['no_kontrak'] ?? '-',
                $item['tipe_pembayaran'] ?? '-',
                $item['bankName'] ?? '-',
                $item['paymentMethod'] ?? '-',
                $item['variantMethod'] ?? '-',
                $item['amount'] !== null ? round($item['amount']) : null,
                $item['mdr'] !== null ? round($item['mdr']) : null,
            ];

            // Tambahkan nilai per proyek
            foreach ($this->uniqueProjects as $p) {
                $rowValues[] = isset($item['proyek'][$p]) ? round($item['proyek'][$p]) : 0;
            }

            $formatted[] = $rowValues;
        }
        return $formatted;
    }

    public function headings(): array
    {
        $headers = [
            'TANGGAL',
            'NAMA KASIR',
            'JAM',
            'NAMA TOKO',
            'ACCURATE INVOICE NO',
            'ORDER NUMBER',
            'CATATAN',
            'NO KONTRAK',
            'TIPE PEMBAYARAN',
            'BANK NAME',
            'PAYMENT METHOD',
            'VARIANT METHOD',
            'AMOUNT (Rp)',
            'MDR (Rp)',
        ];

        // Tambahkan header per proyek
        foreach ($this->uniqueProjects as $p) {
            $headers[] = strtoupper($p) . ' (Rp)';
        }

        return $headers;
    }

    public function title(): string
    {
        return 'Laporan Pembayaran';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 13, 'B' => 18, 'C' => 10, 'D' => 18, 'E' => 20,
            'F' => 20, 'G' => 26, 'H' => 18, 'I' => 16, 'J' => 18,
            'K' => 18, 'L' => 18, 'M' => 16, 'N' => 14,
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
                    'startColor' => ['argb' => 'FF1C69D4'], // Brand Blue
                ],
                'alignment' => [
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }
}
