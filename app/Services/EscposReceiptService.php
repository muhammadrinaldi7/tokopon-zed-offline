<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductAccurate;
use App\Models\SellPhone;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;

class EscposReceiptService
{
    public const PRESETS = [
        'thermal_80' => [
            'label' => 'Thermal 80mm (Standar - 48 Kolom)',
            'paper' => '80mm',
            'font' => 'A',
            'columns' => 48,
            'auto_cut' => true,
            'feed_lines' => 2,
            'description' => 'Epson TM-T82, Xprinter XP-80, Eppos 80mm (Tegas & Penuh)',
        ],
        'thermal_80_compact' => [
            'label' => 'Thermal 80mm (Padat - 64 Kolom)',
            'paper' => '80mm',
            'font' => 'B',
            'columns' => 64,
            'auto_cut' => true,
            'feed_lines' => 2,
            'description' => 'Thermal 80mm teks kecil/hemat kertas',
        ],
        'thermal_58' => [
            'label' => 'Thermal 58mm / Bluetooth (32 Kolom)',
            'paper' => '58mm',
            'font' => 'A',
            'columns' => 32,
            'auto_cut' => false,
            'feed_lines' => 4,
            'description' => 'Printer mini 58mm USB / Bluetooth Android (RawBT)',
        ],
        'dotmatrix_76' => [
            'label' => 'Dot-Matrix 76mm TM-U220D (40 Kolom)',
            'paper' => '76mm',
            'font' => 'B',
            'columns' => 40,
            'auto_cut' => false,
            'feed_lines' => 5,
            'description' => 'Epson TM-U220D pita/kertas rangkap sobek manual',
        ],
        'custom' => [
            'label' => 'Custom (Atur Manual)',
            'paper' => 'Custom',
            'font' => 'A',
            'columns' => 48,
            'auto_cut' => true,
            'feed_lines' => 2,
            'description' => 'Atur font, kolom, feed, dan auto-cut sendiri',
        ],
    ];

    public const PRINT_METHODS = [
        'auto' => [
            'label' => 'Otomatis (Sesuai Perangkat)',
            'short' => 'Otomatis',
            'description' => 'HP / Tablet Android otomatis ke RawBT, PC / Laptop ke QZ Tray',
        ],
        'rawbt' => [
            'label' => 'RawBT (Android / Bluetooth)',
            'short' => 'RawBT',
            'description' => 'Selalu arahkan ke aplikasi RawBT (aman walau mode Situs Desktop aktif)',
        ],
        'qz' => [
            'label' => 'QZ Tray (PC / Desktop)',
            'short' => 'QZ Tray',
            'description' => 'Selalu cetak lewat aplikasi QZ Tray di komputer kasir',
        ],
    ];

    public static function presets(): array
    {
        return self::PRESETS;
    }

    public static function printMethods(): array
    {
        return self::PRINT_METHODS;
    }

    public static function defaultSettings(): array
    {
        return [
            'print_method' => 'auto',
            'printer_name' => 'PrinterKasir',
            'preset' => 'dotmatrix_76',
            'font' => 'B',
            'columns' => 40,
            'auto_cut' => false,
            'feed_lines' => 5,
            'android_auto_58mm' => true,
        ];
    }

    public static function normalizeSettings(?array $input, bool $isAndroid = false): array
    {
        $defaults = self::defaultSettings();
        $merged = array_merge($defaults, is_array($input) ? $input : []);

        $printMethod = strtolower(trim((string) ($merged['print_method'] ?? $defaults['print_method'])));
        if (!array_key_exists($printMethod, self::PRINT_METHODS)) {
            $printMethod = $defaults['print_method'];
        }

        $preset = (string) ($merged['preset'] ?? $defaults['preset']);
        if (!array_key_exists($preset, self::PRESETS)) {
            $preset = $defaults['preset'];
        }

        $printerName = trim((string) ($merged['printer_name'] ?? ''));
        if ($printerName === '') {
            $printerName = $defaults['printer_name'];
        }

        $font = strtoupper((string) ($merged['font'] ?? $defaults['font']));
        if (!in_array($font, ['A', 'B'], true)) {
            $font = $defaults['font'];
        }

        $columns = (int) ($merged['columns'] ?? $defaults['columns']);
        $columns = max(28, min(64, $columns));

        $feedLines = (int) ($merged['feed_lines'] ?? $defaults['feed_lines']);
        $feedLines = max(0, min(8, $feedLines));

        $autoCut = filter_var($merged['auto_cut'] ?? $defaults['auto_cut'], FILTER_VALIDATE_BOOLEAN);
        $androidAuto58mm = filter_var($merged['android_auto_58mm'] ?? $defaults['android_auto_58mm'], FILTER_VALIDATE_BOOLEAN);

        $settings = [
            'print_method' => $printMethod,
            'printer_name' => $printerName,
            'preset' => $preset,
            'font' => $font,
            'columns' => $columns,
            'auto_cut' => $autoCut,
            'feed_lines' => $feedLines,
            'android_auto_58mm' => $androidAuto58mm,
        ];

        if ($isAndroid && $androidAuto58mm) {
            $settings['preset'] = 'thermal_58';
            $settings['font'] = 'A';
            $settings['columns'] = 32;
            $settings['auto_cut'] = false;
            $settings['feed_lines'] = 4;
        }

        return $settings;
    }

    public static function isAndroidRequest(): bool
    {
        $req = request();
        if (!$req) {
            return false;
        }

        $ua = (string) $req->header('User-Agent', '');
        if (preg_match('/Android/i', $ua)) {
            return true;
        }

        $chPlatform = (string) $req->header('Sec-CH-UA-Platform', '');
        if (stripos($chPlatform, 'Android') !== false) {
            return true;
        }

        return false;
    }

    public static function resolveUserSettings(?\App\Models\User $user = null): array
    {
        $raw = $user?->printer_settings;
        $method = is_array($raw) ? strtolower(trim((string) ($raw['print_method'] ?? 'auto'))) : 'auto';

        $isAndroid = $method === 'qz'
            ? false
            : ($method === 'rawbt' || self::isAndroidRequest());

        return $user ? $user->getPrinterSettings($isAndroid) : self::normalizeSettings(null, $isAndroid);
    }

    public function buildOrderReceiptBase64(Order $order, ?array $settings = null, bool $isAndroid = false): string
    {
        $resolved = self::normalizeSettings($settings, $isAndroid);
        $connector = new DummyPrintConnector();
        $printer = new Printer($connector);

        try {
            $printer->initialize();
            $this->writeOrderContent($printer, $order, $resolved);
            $this->finishPaper($printer, $resolved);

            return base64_encode($connector->getData());
        } finally {
            $printer->close();
        }
    }

    public function printOrderToWindowsConnector(Order $order, ?array $settings = null): string
    {
        $resolved = self::normalizeSettings($settings, false);
        $connector = new WindowsPrintConnector($resolved['printer_name']);
        $printer = new Printer($connector);

        try {
            $printer->initialize();
            $this->writeOrderContent($printer, $order, $resolved);
            $this->finishPaper($printer, $resolved);
        } finally {
            $printer->close();
        }

        return $resolved['printer_name'];
    }

    public function buildSellPhoneReceiptBase64(SellPhone $sellPhone, ?array $settings = null, bool $isAndroid = false): string
    {
        $resolved = self::normalizeSettings($settings, $isAndroid);
        $connector = new DummyPrintConnector();
        $printer = new Printer($connector);

        try {
            $printer->initialize();
            $this->writeSellPhoneContent($printer, $sellPhone, $resolved);
            $this->finishPaper($printer, $resolved);

            return base64_encode($connector->getData());
        } finally {
            $printer->close();
        }
    }

    public function buildTestPrintBase64(?array $settings = null, ?string $accountName = null, bool $isAndroid = false): string
    {
        $resolved = self::normalizeSettings($settings, $isAndroid);
        $connector = new DummyPrintConnector();
        $printer = new Printer($connector);

        try {
            $printer->initialize();
            $columns = $resolved['columns'];
            $fontMode = $this->fontMode($resolved['font']);
            $separator = str_repeat('-', $columns) . "\n";

            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->selectPrintMode($fontMode | Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
            $printer->text("TEST PRINT STRUK\n");

            $printer->selectPrintMode($fontMode);
            $printer->text(now()->format('d/m/Y H:i:s') . "\n");
            $printer->text($separator);

            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->text($this->formatLine('Akun', $accountName ?: '-', $columns) . "\n");
            $methodShort = self::PRINT_METHODS[$resolved['print_method']]['short'] ?? strtoupper($resolved['print_method']);
            $printer->text($this->formatLine('Jalur Cetak', $methodShort, $columns) . "\n");
            $printer->text($this->formatLine('Printer', $resolved['printer_name'], $columns) . "\n");
            $printer->text($this->formatLine('Preset', self::PRESETS[$resolved['preset']]['paper'] ?? $resolved['preset'], $columns) . "\n");
            $printer->text($this->formatLine('Font / Kolom', 'Font ' . $resolved['font'] . ' / ' . $columns . ' kol', $columns) . "\n");
            $printer->text($this->formatLine('Auto-Cut', $resolved['auto_cut'] ? 'Aktif' : 'Nonaktif', $columns) . "\n");
            $printer->text($this->formatLine('Feed Bawah', $resolved['feed_lines'] . ' baris', $columns) . "\n");
            $printer->text($separator);

            $ruler = substr(str_repeat('1234567890', (int) ceil($columns / 10)), 0, $columns);
            $printer->text("Penggaris Lebar Kertas ({$columns} kol):\n");
            $printer->text($ruler . "\n");
            $printer->text($this->formatLine('Kiri (Start)', 'Kanan (End)', $columns) . "\n");
            $printer->text($separator);

            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->text("Jika garis penuh dari ujung kiri\n");
            $printer->text("ke kanan, ukuran sudah pas!\n");

            $this->finishPaper($printer, $resolved);

            return base64_encode($connector->getData());
        } finally {
            $printer->close();
        }
    }

    private function writeOrderContent(Printer $printer, Order $order, array $settings): void
    {
        $maxColumns = $settings['columns'];
        $fontMode = $this->fontMode($settings['font']);
        $separator = str_repeat('-', $maxColumns) . "\n";

        // Store Title (Center, Large)
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->selectPrintMode($fontMode | Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
        $storeTitle = optional($order->businessUnit)->store_title ?? 'Z-POS STORE';
        $printer->text($storeTitle . "\n");

        // Normal font mode based on printer profile
        $printer->selectPrintMode($fontMode);

        $storeName = $order->shipping_address_snapshot['store'] ?? 'Toko';
        $printer->text($storeName . "\n");
        $printer->text($order->receipt_date_formatted . "\n");
        $printer->text($separator);

        // Info (Left)
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text($this->formatLine('No. Transaksi', (string) $order->order_number, $maxColumns) . "\n");
        if ($order->so_created_date_label) {
            $printer->text($this->formatLine('Tgl. SO', (string) $order->so_created_date_label, $maxColumns) . "\n");
        }
        $printer->text($this->formatLine('Kasir', $order->handledBy->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine('Sales', $order->salesBy->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine('Customer', $order->user->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine('Customer No', $order->user->profile->phone_number ?? '-', $maxColumns) . "\n");
        $printer->text($separator);

        // Items List
        foreach ($order->items as $item) {
            $v = $item->variant;

            if ($v instanceof ProductAccurate) {
                $itemName = $v->name ?? '-';
                $ram = '';
                $storage = '';
                $color = '';
            } else {
                $itemName = $v ? $v->product->name ?? ($v->secondProduct->name ?? '-') : '-';
                $ram = $v ? $v->ram ?? '' : '';
                $storage = $v ? $v->storage ?? '' : '';
                $color = $v ? $v->color ?? '' : '';
            }

            // Bersihkan awalan nama
            $itemName = preg_replace('/^(?:DS\s*-\s*HP\s*|DS\s*-\s*|HP\s*-\s*|HP\s*)/i', '', trim((string) $itemName));

            if ($v && !($v instanceof ProductAccurate)) {
                $variantDetails = '';
                if ($ram != null && $ram !== '') {
                    $variantDetails .= $ram . '/';
                }
                $variantDetails .= $storage;
                if ($color != null && $color !== '') {
                    $variantDetails .= ' ' . $color;
                }
                if (trim($variantDetails) !== '') {
                    $itemName .= ' ' . trim($variantDetails);
                }
            }

            $printer->text($this->wrapText($itemName, $maxColumns) . "\n");

            $qtyAndPrice = $item->qty . 'x Rp ' . number_format($item->price_at_checkout, 0, ',', '.');
            $subtotal = 'Rp ' . number_format($item->subtotal, 0, ',', '.');

            $printer->text($this->formatLine(' ' . $qtyAndPrice, $subtotal, $maxColumns) . "\n");

            if ($item->serial_number) {
                $printer->text(' SN: ' . $item->serial_number . "\n");
            }
        }
        $printer->text($separator);

        // Total Section
        $showDiscount = optional($order->businessUnit)->receipt_show_discount;
        if ($showDiscount) {
            $printer->text($this->formatLine('Subtotal', 'Rp ' . number_format($order->total_amount, 0, ',', '.'), $maxColumns) . "\n");
            if ($order->discount_amount > 0) {
                $printer->text($this->formatLine('Diskon', '-Rp ' . number_format($order->discount_amount, 0, ',', '.'), $maxColumns) . "\n");
            }
            $printer->text($this->formatLine('TOTAL', 'Rp ' . number_format($order->grand_total, 0, ',', '.'), $maxColumns) . "\n");
        } else {
            $printer->text($this->formatLine('Total', 'Rp ' . number_format($order->total_amount, 0, ',', '.'), $maxColumns) . "\n");
        }
        $printer->text($separator);

        if ($order->accurate_invoice_no) {
            $printer->text($this->formatLine('No. SI', (string) $order->accurate_invoice_no, $maxColumns) . "\n");
        }
        $printer->text($separator);

        // Footer (Center)
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("\nTerima kasih telah berbelanja!\n");
        $printer->text("Call Center : 0811-5600-6464\n");
    }

    private function writeSellPhoneContent(Printer $printer, SellPhone $sellPhone, array $settings): void
    {
        $maxColumns = $settings['columns'];
        $fontMode = $this->fontMode($settings['font']);
        $separator = str_repeat('-', $maxColumns) . "\n";

        // Store Title (Center, Large)
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->selectPrintMode($fontMode | Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
        $storeTitle = optional($sellPhone->businessUnit)->store_title ?? 'Z-POS STORE';
        $printer->text($storeTitle . "\n");

        // Normal font mode based on printer profile
        $printer->selectPrintMode($fontMode);
        $storeAddress = optional($sellPhone->businessUnit)->address ?? ($sellPhone->branch->name ?? 'Toko');
        $printer->text($storeAddress . "\n");
        $printer->text($sellPhone->created_at->format('d/m/Y H:i') . "\n");
        $printer->text($separator);

        // Transaction Info (Left)
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text($this->formatLine('No. Transaksi', 'SPL-' . $sellPhone->id, $maxColumns) . "\n");
        if (!empty($sellPhone->invoice_number)) {
            $printer->text($this->formatLine('No. Invoice', (string) $sellPhone->invoice_number, $maxColumns) . "\n");
        }
        $printer->text($this->formatLine('Frontliner', optional($sellPhone->handledBy)->name ?? '-', $maxColumns) . "\n");
        if ($sellPhone->salesBy) {
            $printer->text($this->formatLine('Sales', (string) $sellPhone->salesBy->name, $maxColumns) . "\n");
        }
        $printer->text($this->formatLine('Pelanggan', optional($sellPhone->user)->name ?? '-', $maxColumns) . "\n");
        $printer->text($this->formatLine('No. HP', optional(optional($sellPhone->user)->profile)->phone_number ?? '-', $maxColumns) . "\n");
        $printer->text($separator);

        // Device Data Section
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text("DATA PERANGKAT\n");
        $printer->setEmphasis(false);
        $printer->setJustification(Printer::JUSTIFY_LEFT);

        $brandModel = trim((string) ($sellPhone->phone_model ?? ''));
        $printer->text($this->wrapText($brandModel !== '' ? $brandModel : '-', $maxColumns) . "\n");

        $imei = (string) ($sellPhone->imei ?? '-');
        $printer->text($this->formatLine('IMEI/SN', $imei, $maxColumns) . "\n");
        $printer->text($separator);

        // Transaction Value & Status
        $printer->setEmphasis(true);
        $printer->text($this->formatLine('NILAI KESEPAKATAN', 'Rp ' . number_format($sellPhone->appraised_value ?? 0, 0, ',', '.'), $maxColumns) . "\n");
        $printer->setEmphasis(false);
        $printer->text($this->formatLine('STATUS TRANSAKSI', strtoupper(str_replace('_', ' ', (string) ($sellPhone->status ?? ''))), $maxColumns) . "\n");
        $printer->text($separator);

        // Guarantee & Bank Info (Center)
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text("** JAMINAN PENYERAHAN UNIT **\n");
        $printer->setEmphasis(false);
        $printer->text("Struk ini adalah bukti sah\n");
        $printer->text("penyerahan perangkat ke toko.\n");
        $printer->text("Pembayaran akan ditransfer ke rekening:\n");

        $fallbackBank = $sellPhone->user
            ? ($sellPhone->user->bankAccounts->where('is_primary', true)->first() ?? $sellPhone->user->bankAccounts->sortByDesc('id')->first())
            : null;
        $userBankName = $sellPhone->bank_name ?: ($fallbackBank?->bank_name);
        $userBankNumber = $sellPhone->bank_account_number ?: ($fallbackBank?->account_number);
        $userBankAccountName = $sellPhone->bank_account_name ?: ($fallbackBank?->account_name);

        if ($userBankName || $userBankNumber) {
            $printer->setEmphasis(true);
            $printer->text(($userBankName ?? '-') . ' - ' . ($userBankNumber ?? '-') . "\n");
            $printer->text('A/N: ' . ($userBankAccountName ?? '-') . "\n");
            $printer->setEmphasis(false);
        } else {
            $printer->setEmphasis(true);
            $printer->text("Rekening Belum Diinput\n");
            $printer->setEmphasis(false);
        }

        $printer->text("Simpan struk ini sampai dana berhasil masuk.\n");
        $printer->text("Terima kasih telah menjual HP Anda di\n");
        $printer->text($storeTitle . ".\n");
        $printer->text($separator);
        $printer->text("*** TANDA TERIMA ***\n");
    }

    private function fontMode(string $font): int
    {
        return strtoupper($font) === 'B' ? Printer::MODE_FONT_B : Printer::MODE_FONT_A;
    }

    private function finishPaper(Printer $printer, array $settings): void
    {
        $feedLines = (int) ($settings['feed_lines'] ?? 0);
        if ($feedLines > 0) {
            $printer->text(str_repeat("\n", $feedLines));
        }

        if (!empty($settings['auto_cut'])) {
            $printer->cut();
        }
    }

    private function formatLine(string $left, string $right, int $width): string
    {
        $leftLen = strlen($left);
        $rightLen = strlen($right);
        $spaces = $width - $leftLen - $rightLen;

        if ($spaces >= 1) {
            return $left . str_repeat(' ', $spaces) . $right;
        }

        if ($rightLen <= $width) {
            return $this->wrapText($left, $width) . "\n" . str_pad($right, $width, ' ', STR_PAD_LEFT);
        }

        return $left . ' ' . $right;
    }

    private function wrapText(string $text, int $width): string
    {
        $trimmed = trim($text);
        if ($trimmed === '' || strlen($trimmed) <= $width) {
            return $text;
        }

        return wordwrap($trimmed, $width, "\n", true);
    }
}
