<?php

namespace App\Livewire\Admin\Employe;

use App\Models\Branch;
use App\Models\BusinessUnit;
use App\Models\Employe;
use App\Models\User;
use App\Services\AccurateService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin', ['title' => 'Kelola Pegawai - TokoPun'])]
class EmployeManage extends Component
{
    use WithPagination;

    public $search = '';
    public $isLoading = false;

    public $filterBusinessUnitId = '';
    public $filterBranchId = '';

    // State untuk Modal Edit Karyawan (Rolling Cabang, Profil, Status, & Link User POS)
    public $isEditModalOpen = false;
    public $editingEmployee = null;
    public $editName = '';
    public $editEmployeeNo = '';
    public $editEmail = '';
    public $editPhoneNumber = '';
    public $editPosition = '';
    public $editBusinessUnitId = '';
    public $editBranchId = '';
    public $editIsActive = true;
    public $selectedUserId = '';
    public $syncLinkedUserBranch = false;

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingFilterBusinessUnitId()
    {
        $this->filterBranchId = '';
        $this->resetPage();
    }

    public function updatingFilterBranchId()
    {
        $this->resetPage();
    }

    public function updatedEditBusinessUnitId()
    {
        if (!$this->editBranchId) {
            return;
        }

        $belongsToBu = Branch::where('id', $this->editBranchId)
            ->where('business_unit_id', $this->editBusinessUnitId)
            ->exists();

        if (!$belongsToBu) {
            $this->editBranchId = '';
        }
    }

    /**
     * SINKRONISASI KARYAWAN LANGSUNG DARI ACCURATE VIA API
     */
    public function syncEmployees()
    {
        $this->isLoading = true;

        try {
            $service = app(AccurateService::class);

            $sources = [];
            if ($this->filterBusinessUnitId) {
                $bu = BusinessUnit::find($this->filterBusinessUnitId);
                if ($bu) {
                    $sources[] = $bu;
                }
            } else {
                $sources = BusinessUnit::where('is_active', true)->get();
            }

            if (empty($sources)) {
                $this->dispatch('admin-alert', type: 'error', message: 'Tidak ada unit usaha yang dipilih atau aktif.');
                $this->isLoading = false;
                return;
            }

            $syncedCount = 0;

            foreach ($sources as $bu) {
                $response = $service->getEmployees($bu->code);

                if (empty($response)) {
                    continue;
                }

                foreach ($response as $emp) {
                    $localBranchId = null;
                    if (!empty($emp['branchId'])) {
                        $branch = Branch::where('branch_id', $emp['branchId'])
                            ->where('business_unit_id', $bu->id)
                            ->first();
                        if ($branch) {
                            $localBranchId = $branch->id;
                        }
                    }

                    $existing = Employe::where('accurate_employee_id', $emp['id'])
                        ->where('business_unit_id', $bu->id)
                        ->first();

                    $payload = [
                        'employee_no'  => $emp['number'] ?? null,
                        'name'         => $emp['name'],
                        'email'        => $emp['email'] ?? null,
                        'phone_number' => $emp['mobilePhone'] ?? null,
                        'position'     => $emp['workPositionName'] ?? null,
                        'is_active'    => !($emp['suspended'] ?? false), // suspended true = tidak aktif
                    ];

                    // Pertahankan branch_id hasil rolling lokal bila Accurate tidak mengirim branchId
                    if (!$existing || $localBranchId !== null) {
                        $payload['branch_id'] = $localBranchId;
                    }

                    Employe::updateOrCreate(
                        [
                            'accurate_employee_id' => $emp['id'],
                            'business_unit_id'     => $bu->id,
                        ],
                        $payload
                    );
                    $syncedCount++;
                }
            }

            $this->dispatch('admin-alert', type: 'success', message: "Berhasil menyelaraskan $syncedCount data karyawan dengan Accurate.");
        } catch (\Exception $e) {
            Log::error('Gagal Sinkronisasi Karyawan: ' . $e->getMessage());
            $this->dispatch('admin-alert', type: 'error', message: 'Gagal sinkronisasi: ' . $e->getMessage());
        }

        $this->isLoading = false;
    }

    /**
     * OPEN MODAL EDIT KARYAWAN (ROLLING CABANG, PROFIL, & AKUN LOGIN POS)
     */
    public function editUser($employeeId)
    {
        $employee = Employe::with(['user', 'branch', 'businessUnit'])->findOrFail($employeeId);

        $this->editingEmployee = $employee;
        $this->editName = (string) ($employee->name ?? '');
        $this->editEmployeeNo = (string) ($employee->employee_no ?? '');
        $this->editEmail = (string) ($employee->email ?? '');
        $this->editPhoneNumber = (string) ($employee->phone_number ?? '');
        $this->editPosition = (string) ($employee->position ?? '');
        $this->editBusinessUnitId = $employee->business_unit_id ? (string) $employee->business_unit_id : '';
        $this->editBranchId = $employee->branch_id ? (string) $employee->branch_id : '';
        $this->editIsActive = (bool) $employee->is_active;
        $this->selectedUserId = $employee->user_id ? (string) $employee->user_id : '';
        $this->syncLinkedUserBranch = false;

        $this->resetValidation();
        $this->isEditModalOpen = true;
    }

    public function editEmployee($employeeId)
    {
        $this->editUser($employeeId);
    }

    public function closeModal()
    {
        $this->isEditModalOpen = false;
        $this->editingEmployee = null;
        $this->editName = '';
        $this->editEmployeeNo = '';
        $this->editEmail = '';
        $this->editPhoneNumber = '';
        $this->editPosition = '';
        $this->editBusinessUnitId = '';
        $this->editBranchId = '';
        $this->editIsActive = true;
        $this->selectedUserId = '';
        $this->syncLinkedUserBranch = false;
        $this->resetValidation();
    }

    /**
     * SIMPAN PERUBAHAN DATA KARYAWAN & PENEMPATAN CABANG (ROLLING)
     */
    public function saveEmployee()
    {
        if (!$this->editingEmployee) {
            return;
        }

        $this->validate([
            'editName'           => 'required|string|max:255',
            'editEmployeeNo'     => 'nullable|string|max:100',
            'editEmail'          => 'nullable|email|max:255',
            'editPhoneNumber'    => 'nullable|string|max:30',
            'editPosition'       => 'nullable|string|max:100',
            'editBusinessUnitId' => 'required|exists:business_units,id',
            'editBranchId'       => 'nullable|exists:branches,id',
            'editIsActive'       => 'boolean',
            'selectedUserId'     => 'nullable|exists:users,id',
        ], [
            'editName.required'           => 'Nama karyawan wajib diisi.',
            'editEmail.email'             => 'Format email tidak valid.',
            'editBusinessUnitId.required' => 'Unit usaha wajib dipilih.',
            'editBusinessUnitId.exists'   => 'Unit usaha tidak valid.',
            'editBranchId.exists'         => 'Cabang tidak ditemukan.',
            'selectedUserId.exists'       => 'Akun login POS tidak ditemukan.',
        ]);

        if (!empty($this->editBranchId)) {
            $branchValid = Branch::where('id', $this->editBranchId)
                ->where('business_unit_id', $this->editBusinessUnitId)
                ->exists();

            if (!$branchValid) {
                $this->addError('editBranchId', 'Cabang yang dipilih tidak sesuai dengan Unit Usaha karyawan.');
                return;
            }
        }

        $oldBranchId = $this->editingEmployee->branch_id;
        $newBranchId = !empty($this->editBranchId) ? (int) $this->editBranchId : null;
        $newBuId = (int) $this->editBusinessUnitId;
        $newUserId = !empty($this->selectedUserId) ? (int) $this->selectedUserId : null;

        DB::transaction(function () use ($newBranchId, $newBuId, $newUserId) {
            $this->editingEmployee->update([
                'name'             => trim($this->editName),
                'employee_no'      => trim($this->editEmployeeNo) !== '' ? trim($this->editEmployeeNo) : null,
                'email'            => trim($this->editEmail) !== '' ? trim($this->editEmail) : null,
                'phone_number'     => trim($this->editPhoneNumber) !== '' ? trim($this->editPhoneNumber) : null,
                'position'         => trim($this->editPosition) !== '' ? trim($this->editPosition) : null,
                'business_unit_id' => $newBuId,
                'branch_id'        => $newBranchId,
                'is_active'        => (bool) $this->editIsActive,
                'user_id'          => $newUserId,
            ]);

            if ($this->syncLinkedUserBranch && $newUserId) {
                User::where('id', $newUserId)->update([
                    'branch_id'        => $newBranchId,
                    'business_unit_id' => $newBuId,
                ]);
            }
        });

        $empName = trim($this->editName);
        if ($oldBranchId != $newBranchId) {
            $oldBranchName = $oldBranchId ? (Branch::find($oldBranchId)?->name ?? "#{$oldBranchId}") : 'Lintas Cabang';
            $newBranchName = $newBranchId ? (Branch::find($newBranchId)?->name ?? "#{$newBranchId}") : 'Lintas Cabang';
            Log::info("Rolling Cabang Karyawan: Employe #{$this->editingEmployee->id} ({$empName}) dipindah dari {$oldBranchName} ke {$newBranchName} oleh User ID " . Auth::id());
            $alertMessage = "Data {$empName} diperbarui (Cabang: {$oldBranchName} → {$newBranchName}).";
        } else {
            Log::info("Edit Data Karyawan: Employe #{$this->editingEmployee->id} ({$empName}) diperbarui oleh User ID " . Auth::id());
            $alertMessage = "Data karyawan {$empName} berhasil diperbarui.";
        }

        $this->closeModal();
        $this->dispatch('admin-alert', type: 'success', message: $alertMessage);
    }

    public function saveRoles()
    {
        $this->saveEmployee();
    }

    public function render()
    {
        $query = Employe::with(['user', 'businessUnit', 'branch'])->orderBy('name', 'asc');

        if ($this->filterBusinessUnitId) {
            $query->where('business_unit_id', $this->filterBusinessUnitId);
        }

        if ($this->filterBranchId === 'none') {
            $query->whereNull('branch_id');
        } elseif ($this->filterBranchId) {
            $query->where('branch_id', $this->filterBranchId);
        }

        if ($this->search) {
            $searchTerm = '%' . $this->search . '%';
            $query->where(function ($q) use ($searchTerm) {
                $q->where('name', 'like', $searchTerm)
                    ->orWhere('employee_no', 'like', $searchTerm)
                    ->orWhere('position', 'like', $searchTerm)
                    ->orWhere('email', 'like', $searchTerm)
                    ->orWhere('phone_number', 'like', $searchTerm)
                    ->orWhereHas('branch', function ($bq) use ($searchTerm) {
                        $bq->where('name', 'like', $searchTerm);
                    });
            });
        }

        $filterBranches = Branch::with('businessUnit')
            ->when($this->filterBusinessUnitId, fn ($q) => $q->where('business_unit_id', $this->filterBusinessUnitId))
            ->orderBy('name')
            ->get();

        $editBranches = $this->editBusinessUnitId
            ? Branch::where('business_unit_id', $this->editBusinessUnitId)->orderBy('name')->get()
            : collect();

        $linkedOtherUserIds = Employe::whereNotNull('user_id')
            ->when($this->editingEmployee, fn ($q) => $q->where('id', '!=', $this->editingEmployee->id))
            ->pluck('user_id')
            ->all();

        $availableUsers = User::query()
            ->where(function ($q) use ($linkedOtherUserIds) {
                $q->whereDoesntHave('roles', fn ($rq) => $rq->whereIn('name', ['customer', 'user']))
                    ->when(!empty($linkedOtherUserIds), fn ($uq) => $uq->whereNotIn('id', $linkedOtherUserIds));

                if (!empty($this->selectedUserId)) {
                    $q->orWhere('id', $this->selectedUserId);
                }
            })
            ->orderBy('name')
            ->get();

        return view('livewire.admin.employe.employe-manage', [
            'employeesList'  => $query->paginate(10),
            'businessUnits'  => BusinessUnit::where('is_active', true)->get(),
            'filterBranches' => $filterBranches,
            'editBranches'   => $editBranches,
            'availableUsers' => $availableUsers,
        ]);
    }
}
