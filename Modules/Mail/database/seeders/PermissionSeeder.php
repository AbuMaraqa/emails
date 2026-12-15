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
            'Mail Account View List',
            'Mail Account Create',
            'Mail Account Update',
            'Mail Account View',
        ],
        'IT Admin' => [
            'Mail Account View List',
            'Mail Account Create',
            'Mail Account Update',
            'Mail Account View',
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
            [
                'name' => 'Mail Account View List',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
            ],
            [
                'name' => 'Mail Account Create',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
            ],
            [
                'name' => 'Mail Account Update',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
            ],
            [
                'name' => 'Mail Account Delete',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
            ],
            [
                'name' => 'Mail Account View',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
            ],
            [
                'name' => 'Mail Account Create On Server',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
            ],
            [
                'name' => 'Mail Account Suspend',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
            ],
            [
                'name' => 'Mail Account Reset Password',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
            ],
            [
                'name' => 'Mail Account Delete On Server',
                'guard_name' => 'web',
                'module_name' => 'Mail Account Management',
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
