<?php

namespace Modules\Employee\database\seeders;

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
            'Department View List',
            'Department Create',
            'Department Update',
            'Department Delete',
            'Department View',
            'Employee View List',
            'Employee Create',
            'Employee Update',
            'Employee Delete',
            'Employee View',
            'Employee Profile Request Review',
        ],
        'IT Admin' => [
            'Employee View List',
            'Employee View',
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
                'name' => 'Department View List',
                'guard_name' => 'web',
                'module_name' => 'Department Management',
            ],
            [
                'name' => 'Department Create',
                'guard_name' => 'web',
                'module_name' => 'Department Management',
            ],
            [
                'name' => 'Department Update',
                'guard_name' => 'web',
                'module_name' => 'Department Management',
            ],
            [
                'name' => 'Department Delete',
                'guard_name' => 'web',
                'module_name' => 'Department Management',
            ],
            [
                'name' => 'Department View',
                'guard_name' => 'web',
                'module_name' => 'Department Management',
            ],
            [
                'name' => 'Employee View List',
                'guard_name' => 'web',
                'module_name' => 'Employee Management',
            ],
            [
                'name' => 'Employee Create',
                'guard_name' => 'web',
                'module_name' => 'Employee Management',
            ],
            [
                'name' => 'Employee Update',
                'guard_name' => 'web',
                'module_name' => 'Employee Management',
            ],
            [
                'name' => 'Employee Delete',
                'guard_name' => 'web',
                'module_name' => 'Employee Management',
            ],
            [
                'name' => 'Employee View',
                'guard_name' => 'web',
                'module_name' => 'Employee Management',
            ],
            [
                'name' => 'Employee Profile Request Review',
                'guard_name' => 'web',
                'module_name' => 'Employee Profile Request Management',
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

        // الصلاحيات الافتراضية مرة واحدة لكل مجموعة: إن كان للدور شيء من صلاحيات المجموعة فلا نغيّره
        $groups = collect($permissions)->groupBy('module_name')->map(fn ($group) => $group->pluck('name')->all());

        foreach (self::ROLE_PERMISSIONS as $roleName => $defaults) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            foreach ($groups as $names) {
                $given = array_values(array_intersect($defaults, $names));

                if ($given !== [] && $role->permissions()->whereIn('name', $names)->doesntExist()) {
                    $role->givePermissionTo($given);
                    $this->command?->info("Default permissions assigned to role {$roleName}");
                }
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
