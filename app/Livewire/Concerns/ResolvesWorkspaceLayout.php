<?php

namespace App\Livewire\Concerns;

trait ResolvesWorkspaceLayout
{
    public bool $inAdminWorkspace = false;

    public function mountResolvesWorkspaceLayout(): void
    {
        if (!request()->routeIs('livewire.update')) {
            $this->inAdminWorkspace = request()->is('admin/*') || request()->routeIs('admin.*');
        }
    }

    public function workspaceLayout(): string
    {
        return $this->inAdminWorkspace ? 'layouts.admin' : 'layouts.z';
    }

    public function reportingHubRouteName(): string
    {
        return $this->inAdminWorkspace ? 'admin.reporting.index' : 'zoffline.reporting';
    }

    public function reportingRouteName(string $subName): string
    {
        if ($this->inAdminWorkspace) {
            return 'admin.reporting.' . $subName;
        }

        return match ($subName) {
            'pembelian' => 'zoffline.reporting.pembelian',
            'cek-harga' => 'zoffline.reporting.cek-harga',
            default => 'reporting.' . $subName,
        };
    }
}
