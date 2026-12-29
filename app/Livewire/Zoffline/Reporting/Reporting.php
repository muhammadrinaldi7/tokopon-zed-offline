<?php

namespace App\Livewire\Zoffline\Reporting;

use App\Livewire\Concerns\ResolvesWorkspaceLayout;
use Livewire\Component;

class Reporting extends Component
{
    use ResolvesWorkspaceLayout;

    public function navigateToSales()
    {
        return $this->redirectRoute($this->reportingRouteName('sales'), navigate: true);
    }

    public function navigateToAccountManager()
    {
        return $this->redirectRoute($this->reportingRouteName('account-manager'), navigate: true);
    }

    public function navigateToSalesManagement()
    {
        return $this->redirectRoute($this->reportingRouteName('sales-management'), navigate: true);
    }

    public function navigateToSalesProject()
    {
        return $this->redirectRoute($this->reportingRouteName('sales-project'), navigate: true);
    }

    public function navigateToBrandCapital()
    {
        return $this->redirectRoute($this->reportingRouteName('brand-capital'), navigate: true);
    }

    public function navigateToStock()
    {
        return $this->redirectRoute($this->reportingRouteName('stock'), navigate: true);
    }

    public function navigateToPromo()
    {
        return $this->redirectRoute($this->reportingRouteName('promo'), navigate: true);
    }

    public function navigateToLaporanPembelian()
    {
        return $this->redirectRoute($this->reportingRouteName('pembelian'), navigate: true);
    }

    public function navigateToProducts()
    {
        return $this->redirectRoute($this->reportingRouteName('products'), navigate: true);
    }

    public function navigateToLaporanStok()
    {
        return $this->redirectRoute($this->reportingRouteName('laporan-stok'), navigate: true);
    }

    public function navigateToLaporanUnitHarga()
    {
        return $this->redirectRoute($this->reportingRouteName('laporan-unit-harga'), navigate: true);
    }

    public function navigateToKoreksiMinusUnit()
    {
        return $this->redirectRoute($this->reportingRouteName('koreksi-minus-unit'), navigate: true);
    }

    public function navigateToStaff()
    {
        return $this->redirectRoute($this->reportingRouteName('staff'), navigate: true);
    }

    public function navigateToIncomeStatement()
    {
        return $this->redirectRoute($this->reportingRouteName('income-statement'), navigate: true);
    }

    public function navigateToProfitReport()
    {
        return $this->redirectRoute($this->reportingRouteName('profit'), navigate: true);
    }

    public function navigateToClosingKasir()
    {
        return $this->redirectRoute($this->reportingRouteName('closing-kasir'), navigate: true);
    }

    public function navigateToMonitoringKasirReport()
    {
        return $this->redirectRoute($this->reportingRouteName('monitoring-kasir-report'), navigate: true);
    }

    public function navigateToInvoiceReport()
    {
        return $this->redirectRoute($this->reportingRouteName('pembayaran'), navigate: true);
    }

    public function navigateToCancellation()
    {
        return $this->redirectRoute($this->reportingRouteName('pembatalan'), navigate: true);
    }

    public function navigateToSalesOrder()
    {
        return $this->redirectRoute($this->reportingRouteName('sales-order'), navigate: true);
    }

    public function navigateToWarranty()
    {
        return $this->redirectRoute($this->reportingRouteName('warranty'), navigate: true);
    }

    public function navigateToReturnReport()
    {
        return $this->redirectRoute($this->reportingRouteName('return-report'), navigate: true);
    }

    public function navigateToOrderIssues()
    {
        return $this->redirectRoute($this->reportingRouteName('order-issues'), navigate: true);
    }

    public function navigateToSellPhoneIssues()
    {
        return $this->redirectRoute($this->reportingRouteName('sell-phone-issues'), navigate: true);
    }

    public function navigateToMessageLogs()
    {
        return $this->redirectRoute($this->reportingRouteName('message-logs'), navigate: true);
    }

    public function render()
    {
        return view('livewire.zoffline.reporting.reporting')
            ->layout($this->workspaceLayout(), ['title' => 'Pusat Laporan']);
    }
}
