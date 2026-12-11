<?php

namespace App\Exports;

use App\Exports\Sheets\AccountManagerSummarySheet;
use App\Exports\Sheets\AccountManagerVariantsSheet;
use App\Models\MarketingPromo;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AccountManagerPromoExport implements WithMultipleSheets
{
    use Exportable;

    public function __construct(
        private readonly MarketingPromo $promo,
        private readonly array $analysis
    ) {}

    public function sheets(): array
    {
        return [
            new AccountManagerSummarySheet($this->promo, $this->analysis),
            new AccountManagerVariantsSheet($this->analysis),
        ];
    }
}
