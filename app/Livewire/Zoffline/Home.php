<?php

namespace App\Livewire\Zoffline;

use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.z')]
class Home extends Component
{
    public function navigateToMonitoringKasir()
    {
        return $this->redirectRoute('zoffline.monitoring-kasir', navigate: true);
    }

    public function navigateToStockOpname()
    {
        return $this->redirectRoute('zoffline.stock-opname.index', navigate: true);
    }

    public function navigateToTradeIn()
    {
        return $this->redirectRoute('zoffline.trade-in', navigate: true);
    }
    public function navigateToCekStock()
    {
        return $this->redirectRoute('zoffline.cek-stock', navigate: true);
    }

    public function navigateToCekLokasiSN()
    {
        return $this->redirectRoute('zoffline.check-serial-number', navigate: true);
    }

    public function navigateToUnitPricing()
    {
        return $this->redirectRoute('zoffline.unit-pricing', navigate: true);
    }

    public function navigateToPemakaianInventaris()
    {
        return $this->redirectRoute('zoffline.pemakaian-inventaris', navigate: true);
    }

    public function navigateToInbound()
    {
        return $this->redirectRoute('zoffline.inbound.index', navigate: true);
    }

    public function navigateToShift()
    {
        return $this->redirectRoute('zoffline.riwayat-kasir', navigate: true);
    }
    public function navigateToSellPhone()
    {
        return $this->redirectRoute('zoffline.sell-phone', navigate: true);
    }

    public function navigateToEstimasiHargaBeli()
    {
        return $this->redirectRoute('zoffline.estimasi-harga-beli', navigate: true);
    }

    public function navigateToWarrantyActivation()
    {
        return $this->redirectRoute('zoffline.warranty-activation', navigate: true);
    }

    public function navigateToKlaimGaransi()
    {
        return $this->redirectRoute('zoffline.warranty-claim', navigate: true);
    }

    public function navigateToAddOnGaransi()
    {
        $this->dispatch('alert', [
            'type' => 'info',
            'message' => 'Fitur Add On Garansi akan segera hadir!'
        ]);
    }


    public function navigateToClosingKasir()
    {
        return $this->redirectRoute('zoffline.pos.closing-kasir', navigate: true);
    }

    public function navigateToClaimManagement()
    {
        return $this->redirectRoute('admin.warranty.claims', navigate: true);
    }
    public function navigateToSellManagement()
    {
        return $this->redirectRoute('admin.sell-phones.index', navigate: true);
    }
    public function navigateToFinanceWarrantyReturn()
    {
        return $this->redirectRoute('admin.finance.warranty-return', navigate: true);
    }
    public function navigateToRiwayatPenjualan()
    {
        return $this->redirectRoute('zoffline.pos.riwayat', navigate: true);
    }

    public function navigateToRiwayatPembelian()
    {
        return $this->redirectRoute('zoffline.sell-phone-history', navigate: true);
    }

    public function navigateToTarikDataLaporan()
    {
        return $this->redirectRoute('zoffline.reporting', navigate: true);
    }

    public function navigateToCheckPrice()
    {
        return $this->redirectRoute('zoffline.reporting.cek-harga', navigate: true);
    }

    public function navigateToZPos()
    {
        return $this->redirectRoute('zoffline.pos', navigate: true);
    }

    public function navigateToSalesOrderCreate()
    {
        return $this->redirectRoute('admin.sales-orders.create', navigate: true);
    }

    public function navigateToSalesOrderIndex()
    {
        return $this->redirectRoute('admin.sales-orders.index', navigate: true);
    }

    public function navigateToApprovals()
    {
        return $this->redirectRoute('zoffline.approvals.index', navigate: true);
    }

    public function navigateToApprovalRules()
    {
        return $this->redirectRoute('zoffline.approval-rules.index', navigate: true);
    }
    public function navigateToActivationList()
    {
        return $this->redirectRoute('zoffline.qc.list-activation', navigate: true);
    }

    public function navigateToDashboardBM()
    {
        return $this->redirectRoute('reporting.dashboard-bm', navigate: true);
    }

    public function navigateToCsChat()
    {
        return $this->redirectRoute('zoffline.cs-chat', navigate: true);
    }

    public function navigateToFlashSale()
    {
        return $this->redirectRoute('zoffline.ecommerce.flash-sale', navigate: true);
    }

    public function navigateToBanners()
    {
        return $this->redirectRoute('zoffline.ecommerce.banners', navigate: true);
    }

    public function navigateToProductCuration()
    {
        return $this->redirectRoute('zoffline.ecommerce.products', navigate: true);
    }

    public function navigateToClosingAnalytics()
    {
        return $this->redirectRoute('zoffline.ecommerce.closing-analytics', navigate: true);
    }

    public function navigateToEcommerceSettings()
    {
        return $this->redirectRoute('zoffline.ecommerce.settings', navigate: true);
    }

    public function navigateToPaymentMethods()
    {
        return $this->redirectRoute('zoffline.ecommerce.payment-methods', navigate: true);
    }
    public function render()
    {
        return view('livewire.zoffline.home');
    }
}
