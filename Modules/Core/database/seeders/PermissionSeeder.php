<?php

namespace Modules\Core\database\seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Enums\UserRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    /**
     * What each system role gets on a fresh platform. Super Admin gets every permission of every module.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_PERMISSIONS = [
        'Company Admin' => [
            'User View List',
            'User Create',
            'User Update',
            'User Delete',
            'User View',
            'Activity Log View List',
        ],
        'IT Admin' => [
            'Activity Log View List',
        ],
        'Employee' => [],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            [
                'name' => 'User View List',
                'guard_name' => 'web',
                'module_name' => 'User Management',
            ],
            [
                'name' => 'User Create',
                'guard_name' => 'web',
                'module_name' => 'User Management',
            ],
            [
                'name' => 'User Update',
                'guard_name' => 'web',
                'module_name' => 'User Management',
            ],
            [
                'name' => 'User Delete',
                'guard_name' => 'web',
                'module_name' => 'User Management',
            ],
            [
                'name' => 'User View',
                'guard_name' => 'web',
                'module_name' => 'User Management',
            ],

            [
                'name' => 'Roles And Permissions View List',
                'guard_name' => 'web',
                'module_name' => 'Roles And Permissions',
            ],
            [
                'name' => 'Roles And Permissions Create',
                'guard_name' => 'web',
                'module_name' => 'Roles And Permissions',
            ],
            [
                'name' => 'Roles And Permissions Update',
                'guard_name' => 'web',
                'module_name' => 'Roles And Permissions',
            ],
            [
                'name' => 'Roles And Permissions Delete',
                'guard_name' => 'web',
                'module_name' => 'Roles And Permissions',
            ],
            [
                'name' => 'Roles And Permissions View',
                'guard_name' => 'web',
                'module_name' => 'Roles And Permissions',
            ],

            [
                'name' => 'Setting View List',
                'guard_name' => 'web',
                'module_name' => 'Settings',
            ],
            [
                'name' => 'Setting Update',
                'guard_name' => 'web',
                'module_name' => 'Settings',
            ],

            [
                'name' => 'Activity Log View List',
                'guard_name' => 'web',
                'module_name' => 'Activity Log',
            ],
        ];

        foreach (UserRole::system() as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $superAdmin = Role::findByName(UserRole::SUPER_ADMIN->value, 'web');

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(
                ['name' => $perm['name'], 'guard_name' => 'web'],
                ['module_name' => $perm['module_name']]
            );
            $this->command?->info("Permission created: {$perm['name']}");

            $superAdmin->givePermissionTo($perm['name']);
            $this->command?->info("Permission {$perm['name']} assigned to role Super Admin");
        }

        // الأدوار الأخرى تأخذ صلاحياتها الافتراضية مرة واحدة: لا نلغي ما غيّره المدير بعد ذلك
        foreach (self::ROLE_PERMISSIONS as $roleName => $names) {
            $role = Role::findByName($roleName, 'web');

            if ($role->permissions()->doesntExist() && $names !== []) {
                $role->givePermissionTo($names);
                $this->command?->info("Default permissions assigned to role {$roleName}");
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
