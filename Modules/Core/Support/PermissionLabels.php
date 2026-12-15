<?php

namespace Modules\Core\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

/**
 * Turns the permissions into groups and labels for the roles page. A group is the permission's
 * `module_name` (`User Management`); inside it a permission reads as its action (`View List`).
 * Both are translated from Lang/ar.json.
 */
final class PermissionLabels
{
    /** Longest first: `User View List` must not end up as `User View` + `List`. */
    private const ACTIONS = ['View List', 'Create', 'Update', 'Delete', 'View', 'Info'];

    private const ACTION_WEIGHTS = ['View List' => 10, 'Create' => 20, 'View' => 30, 'Info' => 40, 'Update' => 60, 'Delete' => 70];

    /**
     * Every permission grouped by module, for the role form.
     *
     * @param  Collection<int, Permission>  $permissions
     * @return list<array{key: string, label: string, permissions: list<array{id: int, label: string}>}>
     */
    public static function groups(Collection $permissions): array
    {
        return $permissions
            ->groupBy(fn (Permission $permission) => self::module($permission))
            ->map(fn (Collection $group, string $module) => [
                'key' => Str::slug($module, '_'),
                'label' => __($module),
                'permissions' => self::sorted($group)
                    ->map(fn (Permission $permission) => ['id' => $permission->id, 'label' => self::action($permission->name)])
                    ->values()
                    ->all(),
            ])
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * What a role can do, by module.
     *
     * @param  Collection<int, Permission>  $permissions
     * @return array{total: int, group_count: int, groups: list<array{label: string, count: int, actions: list<string>}>}
     */
    public static function summary(Collection $permissions): array
    {
        $groups = $permissions
            ->groupBy(fn (Permission $permission) => self::module($permission))
            ->map(fn (Collection $group, string $module) => [
                'label' => __($module),
                'count' => $group->count(),
                'actions' => self::sorted($group)
                    ->map(fn (Permission $permission) => self::action($permission->name))
                    ->values()
                    ->all(),
            ])
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return [
            'total' => $permissions->count(),
            'group_count' => $groups->count(),
            'groups' => $groups->all(),
        ];
    }

    /**
     * A permission on its own, with its module: `User Management - View List`.
     */
    public static function label(Permission $permission): string
    {
        return __(self::module($permission)).' - '.self::action($permission->name);
    }

    /**
     * @param  Collection<int, Permission>  $permissions
     * @return Collection<int, Permission>
     */
    private static function sorted(Collection $permissions): Collection
    {
        return $permissions->sortBy(fn (Permission $permission) => sprintf(
            '%03d-%s',
            self::ACTION_WEIGHTS[self::split($permission->name)] ?? 999,
            $permission->name,
        ));
    }

    private static function module(Permission $permission): string
    {
        return $permission->module_name ?: 'Other';
    }

    private static function action(string $permission): string
    {
        return __(self::split($permission) ?? $permission);
    }

    /**
     * The action a permission name ends with, or null.
     */
    private static function split(string $permission): ?string
    {
        foreach (self::ACTIONS as $action) {
            if (Str::endsWith($permission, ' '.$action)) {
                return $action;
            }
        }

        return null;
    }
}
