<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ImportUsersCcCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));

        foreach ([
            'role_has_permissions',
            'model_has_roles',
            'model_has_permissions',
            'roles',
            'permissions',
            'user_profiles',
            'users',
            'warehouses',
            'branches',
            'business_units',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('business_units', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('business_unit_id')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('business_unit_id')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->unsignedBigInteger('business_unit_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->timestamps();
        });

        Schema::create('user_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('full_name');
            $table->string('phone_number')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        BusinessUnit::firstOrCreate(
            ['code' => 'syihab'],
            ['name' => 'Syihab', 'is_active' => true]
        );
    }

    public function test_dry_run_default_csv_succeeds_without_inserting_users(): void
    {
        Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $initialCount = User::count();

        $this->artisan('users:import-cc', [
            '--role' => 'cs',
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('Mode --dry-run selesai. Tidak ada perubahan pada database.')
            ->assertExitCode(0);

        $this->assertSame($initialCount, User::count());
    }

    public function test_live_import_creates_all_five_users_from_default_csv(): void
    {
        Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $bu = BusinessUnit::where('code', 'syihab')->firstOrFail();

        $this->artisan('users:import-cc', [
            '--role' => 'cs',
            '--business-unit' => (string) $bu->id,
            '--force' => true,
        ])
            ->expectsOutputToContain('Import selesai. Dibuat: 5, Di-update: 0, Dilewati: 0.')
            ->assertExitCode(0);

        $expectedUsers = [
            ['name' => 'SYARIFAH NUR LAILA', 'email' => 'syrfhlaila1310@gmail.com', 'phone' => '083849471225'],
            ['name' => 'Dhea Azzahra', 'email' => 'dheaazzahra122@gmail.com', 'phone' => '083890996990'],
            ['name' => 'MUHAMMAD ALI', 'email' => 'm.ali270900@gmail.com', 'phone' => '081528482353'],
            ['name' => 'MUHAMMAD RIDHA', 'email' => 'ridhamuhammad488@gmail.com', 'phone' => '0895336533440'],
            ['name' => 'Oktika sekar ayu ramadania', 'email' => 'chaadhn@gmail.com', 'phone' => '083866500329'],
        ];

        foreach ($expectedUsers as $expected) {
            $user = User::where('email', $expected['email'])->first();
            $this->assertNotNull($user, "User {$expected['email']} harus terbuat.");
            $this->assertSame($expected['name'], $user->name);
            $this->assertSame($bu->id, $user->business_unit_id);
            $this->assertTrue(Hash::check('password123', $user->password));
            $this->assertTrue($user->hasRole('cs'));
            $this->assertNotNull($user->profile);
            $this->assertSame($expected['name'], $user->profile->full_name);
            $this->assertSame($expected['phone'], $user->profile->phone_number);
        }
    }

    public function test_missing_role_fails_without_flag_and_creates_with_flag_except_dry_run(): void
    {
        $roleName = 'cc_agent_custom';

        // Without --create-role -> fail
        $this->artisan('users:import-cc', [
            '--role' => $roleName,
            '--force' => true,
        ])
            ->expectsOutputToContain('Role berikut belum terdaftar')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('roles', ['name' => $roleName, 'guard_name' => 'web']);

        // With --create-role and --dry-run -> succeed, do NOT create role or users
        $this->artisan('users:import-cc', [
            '--role' => $roleName,
            '--create-role' => true,
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseMissing('roles', ['name' => $roleName, 'guard_name' => 'web']);
        $this->assertDatabaseMissing('users', ['email' => 'syrfhlaila1310@gmail.com']);

        // With --create-role live -> creates role and assigns to users
        $this->artisan('users:import-cc', [
            '--role' => $roleName,
            '--create-role' => true,
            '--force' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('roles', ['name' => $roleName, 'guard_name' => 'web']);
        $user = User::where('email', 'syrfhlaila1310@gmail.com')->firstOrFail();
        $this->assertTrue($user->hasRole($roleName));
    }

    public function test_rerun_skips_by_default_and_update_existing_adds_role_preserving_password(): void
    {
        Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'marketing', 'guard_name' => 'web']);

        // First run
        $this->artisan('users:import-cc', [
            '--role' => 'cs',
            '--password' => 'secret12345',
            '--force' => true,
        ])->assertExitCode(0);

        // Second run without --update-existing -> skips all 5
        $this->artisan('users:import-cc', [
            '--role' => 'marketing',
            '--password' => 'different999',
            '--force' => true,
        ])
            ->expectsOutputToContain('Tidak ada user baru untuk dibuat atau diperbarui.')
            ->assertExitCode(0);

        $user = User::where('email', 'dheaazzahra122@gmail.com')->firstOrFail();
        $this->assertTrue($user->hasRole('cs'));
        $this->assertFalse($user->hasRole('marketing'));
        $this->assertTrue(Hash::check('secret12345', $user->password));

        // Update existing -> adds marketing role without changing password
        $this->artisan('users:import-cc', [
            '--role' => 'marketing',
            '--password' => 'different999',
            '--update-existing' => true,
            '--force' => true,
        ])
            ->expectsOutputToContain('Import selesai. Dibuat: 0, Di-update: 5, Dilewati: 0.')
            ->assertExitCode(0);

        $user->refresh();
        $this->assertTrue($user->hasRole('cs'));
        $this->assertTrue($user->hasRole('marketing'));
        $this->assertTrue(Hash::check('secret12345', $user->password));
        $this->assertFalse(Hash::check('different999', $user->password));
    }

    public function test_custom_csv_normalizes_phone_fixes_gmail_typo_and_skips_duplicates_and_invalid_emails(): void
    {
        Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);

        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_cc_users_' . uniqid() . '.csv';
        $csvContent = implode("\n", [
            'Cap waktu,NAMA LENGKAP,EMAIL,NO HP',
            '23/12/2026 10:00:00,User  Satu,usersatu.gmail.com,62812-3456-7890',
            '23/12/2026 10:01:00,User Satu Dup,USERSATU@gmail.com,081234567890',
            '23/12/2026 10:02:00,User Invalid,bukan-email,81398765432',
            '23/12/2026 10:03:00,User Dua,userdua@example.com,813-9876-5432',
        ]);
        file_put_contents($tmpPath, $csvContent);

        try {
            $this->artisan('users:import-cc', [
                'file' => $tmpPath,
                '--role' => 'cs',
                '--force' => true,
            ])
                ->expectsOutputToContain('Import selesai. Dibuat: 2, Di-update: 0, Dilewati: 0.')
                ->assertExitCode(0);

            $user1 = User::where('email', 'usersatu@gmail.com')->firstOrFail();
            $this->assertSame('User Satu', $user1->name);
            $this->assertSame('081234567890', $user1->profile?->phone_number);

            $user2 = User::where('email', 'userdua@example.com')->firstOrFail();
            $this->assertSame('User Dua', $user2->name);
            $this->assertSame('081398765432', $user2->profile?->phone_number);

            $this->assertDatabaseMissing('users', ['name' => 'User Invalid']);
            $this->assertSame(2, UserProfile::whereIn('user_id', [$user1->id, $user2->id])->count());
        } finally {
            @unlink($tmpPath);
        }
    }
}
