<?php

namespace Tests\Feature\Signature;

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Company\Enums\CompanyStatus;
use Modules\Core\Support\CurrentCompany;
use Modules\Signature\Entities\Template;
use Tests\Concerns\MakesSignatures;
use Tests\DatabaseTestCase;

/**
 * A template belongs to one company, or to every company (`company_id` null: "shared"). A company
 * sees its own and the shared ones; only a Super Admin writes a shared one.
 */
class TemplateScopeTest extends DatabaseTestCase
{
    use MakesSignatures;

    public function test_company_sees_own_and_shared_templates_only(): void
    {
        $own = $this->makeCompany('Own');
        $second = $this->makeCompany('Second');
        $foreign = $this->makeCompany('Foreign');

        $this->makeTemplate($own, 'Own template');
        $this->makeTemplate($second, 'Second template');
        $this->makeTemplate($foreign, 'Foreign template');
        $shared = $this->makeTemplate(null, 'Shared template');
        $shared->publish($this->superAdmin());

        $names = fn (): array => Template::query()->orderBy('name')->pluck('name')->all();

        // Nobody signed in: nothing, unless the code asks for it on purpose.
        $this->assertSame([], $names());
        $this->assertSame(4, Template::withoutCompanyScope()->count());
        $this->assertSame(['Own template', 'Shared template'], Template::forCompany($own->id)->orderBy('name')->pluck('name')->all());

        $this->actingAs($this->companyAdmin($own, $second));
        $this->assertSame(['Own template', 'Second template', 'Shared template'], $names());

        // Working in one company: the other one's stays out, though the user reaches it.
        app(CurrentCompany::class)->set($own->id);
        $this->assertSame(['Own template', 'Shared template'], $names());

        // A suspended company is out of reach, its templates too.
        $second->update(['status' => CompanyStatus::INACTIVE]);
        app(CurrentCompany::class)->set(null);
        $this->actingAs($this->companyAdmin($own, $second));
        $this->assertSame(['Own template', 'Shared template'], $names());

        $this->actingAs($this->superAdmin());
        $this->assertCount(4, $names());
        app(CurrentCompany::class)->set($foreign->id);
        $this->assertSame(['Foreign template', 'Shared template'], $names());

        // One that was never published is the Super Admin's own work still.
        $this->makeTemplate(null, 'Not ready');
        $this->assertSame(['Foreign template', 'Not ready', 'Shared template'], $names());
        $this->actingAs($this->companyAdmin($foreign));
        $this->assertSame(['Foreign template', 'Shared template'], $names());

        // Taken out of use, it was published all the same.
        $shared->archive();
        $this->assertSame(['Foreign template', 'Shared template'], $names());
    }

    public function test_only_super_admin_writes_shared_templates(): void
    {
        $company = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $own = $this->makeTemplate($company, 'Own template');
        $shared = $this->makeTemplate(null, 'Shared template');
        $other = $this->makeTemplate($foreign, 'Foreign template');

        $admin = $this->companyAdmin($company);
        $super = $this->superAdmin();

        foreach (['update', 'delete', 'publish'] as $ability) {
            $this->assertTrue(Gate::forUser($admin)->allows($ability, $own), $ability);
            $this->assertFalse(Gate::forUser($admin)->allows($ability, $shared), $ability);
            $this->assertFalse(Gate::forUser($admin)->allows($ability, $other), $ability);
            $this->assertTrue(Gate::forUser($super)->allows($ability, $shared), $ability);
        }

        // Everyone may look at a shared one and use it, once it was published.
        foreach (['view', 'assign'] as $ability) {
            $this->assertFalse(Gate::forUser($admin)->allows($ability, $shared), $ability);
            $this->assertTrue(Gate::forUser($super)->allows($ability, $shared), $ability);
        }

        $shared->publish($super);

        foreach (['view', 'assign'] as $ability) {
            $this->assertTrue(Gate::forUser($admin)->allows($ability, $shared), $ability);
            $this->assertFalse(Gate::forUser($admin)->allows($ability, $other), $ability);
        }

        $this->assertFalse(Gate::forUser($admin)->allows('createShared', Template::class));
        $this->assertTrue(Gate::forUser($super)->allows('createShared', Template::class));

        // Whoever saves: code that forgets the policy is stopped by the model.
        $this->actingAs($admin);

        foreach ([null, $foreign] as $target) {
            try {
                $this->makeTemplate($target, 'Sneaky');
                $this->fail('A template outside the own companies must be refused.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('company', $exception->errors());
            }
        }

        // Where it belongs is decided once.
        try {
            $own->forceFill(['company_id' => null])->save();
            $this->fail('A template must not become shared.');
        } catch (ValidationException) {
            $this->assertSame($company->id, $own->fresh()->company_id);
        }
    }
}
