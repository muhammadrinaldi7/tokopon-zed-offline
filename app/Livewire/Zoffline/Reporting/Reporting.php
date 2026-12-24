<?php

namespace App\Livewire\Zoffline\Reporting;

use Livewire\Component;

class Reporting extends Component
{
    public function navigateToSales()
    {
        return $this->redirectRoute('reporting.sales', navigate: true);
    }

    public function navigateToAccountManager()
    {
        return $this->redirectRoute('reporting.account-manager', navigate: true);
    }

    public function navigateToSalesManagement()
    {
        return $this->redirectRoute('reporting.sales-management', navigate: true);
    }

    public function navigateToSalesProject()
    {
        return $this->redirectRoute('reporting.sales-project', navigate: true);
    }

    public function navigateToBrandCapital()
    {
        return $this->redirectRoute('reporting.brand-capital', navigate: true);
    }

    public function navigateToStock()
    {
        return $this->redirectRoute('reporting.stock', navigate: true);
    }

    public function navigateToPromo()
    {
        return $this->redirectRoute('reporting.promo', navigate: true);
    }

    public function navigateToLaporanPembelian()
    {
        return $this->redirectRoute('zoffline.reporting.pembelian', navigate: true);
    }

    public function navigateToProducts()
    {
        return $this->redirectRoute('reporting.products', navigate: true);
    }

    public function navigateToLaporanStok()
    {
        return $this->redirectRoute('reporting.laporan-stok', navigate: true);
    }

    public function navigateToLaporanUnitHarga()
    {
        return $this->redirectRoute('reporting.laporan-unit-harga', navigate: true);
    }

    public function navigateToStaff()
    {
        return $this->redirectRoute('reporting.staff', navigate: true);
    }

    public function navigateToIncomeStatement()
    {
        return $this->redirectRoute('reporting.income-statement', navigate: true);
    }

    public function navigateToProfitReport()
    {
        return $this->redirectRoute('reporting.profit', navigate: true);
    }

    public function navigateToClosingKasir()
    {
        return $this->redirectRoute('reporting.closing-kasir', navigate: true);
    }

    public function navigateToMonitoringKasirReport()
    {
        return $this->redirectRoute('reporting.monitoring-kasir-report', navigate: true);
    }

    public function navigateToInvoiceReport()
    {
        return $this->redirectRoute('reporting.pembayaran', navigate: true);
    }

    public function navigateToCancellation()
    {
        return $this->redirectRoute('reporting.pembatalan', navigate: true);
    }

    public function navigateToSalesOrder()
    {
        return $this->redirectRoute('reporting.sales-order', navigate: true);
    }

    public function navigateToWarranty()
    {
        return $this->redirectRoute('reporting.warranty', navigate: true);
    }

    public function navigateToReturnReport()
    {
        return $this->redirectRoute('reporting.return-report', navigate: true);
    }

    public function navigateToOrderIssues()
    {
        return $this->redirectRoute('reporting.order-issues', navigate: true);
    }

    public function navigateToSellPhoneIssues()
    {
        return $this->redirectRoute('reporting.sell-phone-issues', navigate: true);
    }

    public function navigateToMessageLogs()
    {
        return $this->redirectRoute('reporting.message-logs', navigate: true);
    }

    public function render()
    {
        $layout = request()->routeIs('admin.*') ? 'layouts.admin' : 'layouts.z';

        return view('livewire.zoffline.reporting.reporting')
            ->layout($layout, ['title' => 'Pusat Laporan']);
    }
}
