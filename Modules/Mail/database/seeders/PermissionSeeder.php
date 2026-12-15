<?php

namespace Modules\Mail\database\seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Enums\UserRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    /**
     * What each system role gets from this module on a fresh platform. Super Admin gets them all.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_PERMISSIONS = [
        'Company Admin' => [
            'Domain View List',
            'Domain View',
            'Domain Check DNS',
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            [
                'name' => 'Domain View List',
                'guard_name' => 'web',
                'module_name' => 'Domain Management',
            ],
            [
                'name' => 'Domain Create',
                'guard_name' => 'web',
                'module_name' => 'Domain Management',
            ],
            [
                'name' => 'Domain Update',
                'guard_name' => 'web',
                'module_name' => 'Domain Management',
            ],
            [
                'name' => 'Domain Delete',
                'guard_name' => 'web',
                'module_name' => 'Domain Management',
            ],
            [
                'name' => 'Domain View',
                'guard_name' => 'web',
                'module_name' => 'Domain Management',
            ],
            [
                'name' => 'Domain Check DNS',
                'guard_name' => 'web',
                'module_name' => 'Domain Management',
            ],
        ];

        $superAdmin = Role::firstOrCreate(['name' => UserRole::SUPER_ADMIN->value, 'guard_name' => 'web']);

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(
                ['name' => $perm['name'], 'guard_name' => 'web'],
                ['module_name' => $perm['module_name']]
            );
            $this->command?->info("Permission created: {$perm['name']}");

            $superAdmin->givePermissionTo($perm['name']);
            $this->command?->info("Permission {$perm['name']} assigned to role Super Admin");
        }

        // الصلاحيات الافتراضية مرة واحدة: إن كان للدور شيء من صلاحيات هذه الوحدة فلا نغيّره
        $names = array_column($permissions, 'name');

        foreach (self::ROLE_PERMISSIONS as $roleName => $defaults) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            if ($role->permissions()->whereIn('name', $names)->doesntExist()) {
                $role->givePermissionTo($defaults);
                $this->command?->info("Default permissions assigned to role {$roleName}");
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
