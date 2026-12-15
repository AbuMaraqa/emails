<?php

namespace Tests\Feature\Core;

use Modules\Core\Support\PermissionLabels;
use Spatie\Permission\Models\Permission;
use Tests\DatabaseTestCase;

/**
 * The role form shows every permission of every module in Arabic: its group and what it allows.
 */
class ArabicPermissionsTest extends DatabaseTestCase
{
    public function test_every_permission_and_its_group_has_an_arabic_name(): void
    {
        app()->setLocale('ar');

        $english = [];

        foreach (PermissionLabels::groups(Permission::all()) as $group) {
            foreach ([$group['label'], ...array_column($group['permissions'], 'label')] as $label) {
                if (! preg_match('/\p{Arabic}/u', $label)) {
                    $english[] = $label;
                }
            }
        }

        $this->assertSame([], $english, 'Missing from Lang/ar.json');
    }
}
