<?php

namespace Modules\Company\database\seeders;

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
            'Company View List',
            'Company View',
            'Company Update',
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
                'name' => 'Company View List',
                'guard_name' => 'web',
                'module_name' => 'Company Management',
            ],
            [
                'name' => 'Company Create',
                'guard_name' => 'web',
                'module_name' => 'Company Management',
            ],
            [
                'name' => 'Company Update',
                'guard_name' => 'web',
                'module_name' => 'Company Management',
            ],
            [
                'name' => 'Company Delete',
                'guard_name' => 'web',
                'module_name' => 'Company Management',
            ],
            [
                'name' => 'Company View',
                'guard_name' => 'web',
                'module_name' => 'Company Management',
            ],
            [
                'name' => 'Company Manage Admins',
                'guard_name' => 'web',
                'module_name' => 'Company Management',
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
