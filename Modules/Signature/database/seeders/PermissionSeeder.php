<?php

namespace Modules\Signature\database\seeders;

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
            'Signature Template View List',
            'Signature Template Create',
            'Signature Template Update',
            'Signature Template Delete',
            'Signature Template View',
            'Signature Template Publish',
            'Signature View List',
        ],
        'IT Admin' => [
            'Signature View List',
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
                'name' => 'Signature Template View List',
                'guard_name' => 'web',
                'module_name' => 'Signature Template Management',
            ],
            [
                'name' => 'Signature Template Create',
                'guard_name' => 'web',
                'module_name' => 'Signature Template Management',
            ],
            [
                'name' => 'Signature Template Update',
                'guard_name' => 'web',
                'module_name' => 'Signature Template Management',
            ],
            [
                'name' => 'Signature Template Delete',
                'guard_name' => 'web',
                'module_name' => 'Signature Template Management',
            ],
            [
                'name' => 'Signature Template View',
                'guard_name' => 'web',
                'module_name' => 'Signature Template Management',
            ],
            [
                'name' => 'Signature Template Publish',
                'guard_name' => 'web',
                'module_name' => 'Signature Template Management',
            ],
            [
                'name' => 'Signature View List',
                'guard_name' => 'web',
                'module_name' => 'Signature Management',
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
