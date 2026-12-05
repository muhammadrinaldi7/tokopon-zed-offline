<?php

namespace App\Livewire\Zoffline;

use App\Services\EscposReceiptService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class PrinterSettingsModal extends Component
{
    public bool $isOpen = false;

    public string $print_method = 'auto';
    public string $printer_name = 'PrinterKasir';
    public string $preset = 'dotmatrix_76';
    public string $font = 'B';
    public int $columns = 40;
    public bool $auto_cut = false;
    public int $feed_lines = 5;
    public bool $android_auto_58mm = true;

    #[On('open-printer-settings')]
    public function open(): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }

        $settings = $user->getPrinterSettings();

        $this->print_method = $settings['print_method'];
        $this->printer_name = $settings['printer_name'];
        $this->preset = $settings['preset'];
        $this->font = $settings['font'];
        $this->columns = (int) $settings['columns'];
        $this->auto_cut = (bool) $settings['auto_cut'];
        $this->feed_lines = (int) $settings['feed_lines'];
        $this->android_auto_58mm = (bool) $settings['android_auto_58mm'];

        $this->resetValidation();
        $this->isOpen = true;
    }

    public function close(): void
    {
        $this->isOpen = false;
    }

    public function selectPreset(string $presetKey): void
    {
        $presets = EscposReceiptService::presets();
        if (!array_key_exists($presetKey, $presets)) {
            return;
        }

        $this->preset = $presetKey;

        if ($presetKey !== 'custom') {
            $p = $presets[$presetKey];
            $this->font = $p['font'];
            $this->columns = (int) $p['columns'];
            $this->auto_cut = (bool) $p['auto_cut'];
            $this->feed_lines = (int) $p['feed_lines'];
        }
    }

    public function updatedFont(): void
    {
        $this->preset = 'custom';
    }

    public function updatedColumns(): void
    {
        $this->preset = 'custom';
    }

    public function updatedAutoCut(): void
    {
        $this->preset = 'custom';
    }

    public function updatedFeedLines(): void
    {
        $this->preset = 'custom';
    }

    public function testPrint(): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }

        $this->validate([
            'print_method' => 'required|in:auto,rawbt,qz',
            'printer_name' => 'required|string|max:120',
            'columns' => 'required|integer|min:28|max:64',
            'feed_lines' => 'required|integer|min:0|max:8',
            'font' => 'required|in:A,B',
        ]);

        try {
            $isAndroid = $this->print_method === 'qz'
                ? false
                : ($this->print_method === 'rawbt' || EscposReceiptService::isAndroidRequest());
            $normalized = EscposReceiptService::normalizeSettings([
                'print_method' => $this->print_method,
                'printer_name' => $this->printer_name,
                'preset' => $this->preset,
                'font' => $this->font,
                'columns' => $this->columns,
                'auto_cut' => $this->auto_cut,
                'feed_lines' => $this->feed_lines,
                'android_auto_58mm' => $this->android_auto_58mm,
            ], $isAndroid);

            $base64 = app(EscposReceiptService::class)->buildTestPrintBase64(
                $normalized,
                $user->name,
                $isAndroid
            );

            $this->dispatch(
                'print-receipt',
                base64Data: $base64,
                orderNumber: 'TEST-PRINT',
                printerName: $normalized['printer_name'],
                printMethod: $normalized['print_method']
            );
        } catch (\Throwable $e) {
            $this->dispatch('toast', title: 'Gagal Test Print', message: $e->getMessage(), type: 'error');
        }
    }

    public function save(): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }

        $this->validate([
            'print_method' => 'required|in:auto,rawbt,qz',
            'printer_name' => 'required|string|max:120',
            'columns' => 'required|integer|min:28|max:64',
            'feed_lines' => 'required|integer|min:0|max:8',
            'font' => 'required|in:A,B',
        ]);

        $normalized = EscposReceiptService::normalizeSettings([
            'print_method' => $this->print_method,
            'printer_name' => $this->printer_name,
            'preset' => $this->preset,
            'font' => $this->font,
            'columns' => $this->columns,
            'auto_cut' => $this->auto_cut,
            'feed_lines' => $this->feed_lines,
            'android_auto_58mm' => $this->android_auto_58mm,
        ]);

        $user->update([
            'printer_settings' => $normalized,
        ]);

        $this->print_method = $normalized['print_method'];
        $this->printer_name = $normalized['printer_name'];
        $this->preset = $normalized['preset'];
        $this->font = $normalized['font'];
        $this->columns = (int) $normalized['columns'];
        $this->auto_cut = (bool) $normalized['auto_cut'];
        $this->feed_lines = (int) $normalized['feed_lines'];
        $this->android_auto_58mm = (bool) $normalized['android_auto_58mm'];

        $this->dispatch('toast', title: 'Pengaturan Tersimpan', message: 'Profil printer akun Anda berhasil diperbarui.', type: 'success');
        $this->isOpen = false;
    }

    public function render()
    {
        return view('livewire.zoffline.printer-settings-modal', [
            'presets' => EscposReceiptService::presets(),
            'printMethods' => EscposReceiptService::printMethods(),
        ]);
    }
}
