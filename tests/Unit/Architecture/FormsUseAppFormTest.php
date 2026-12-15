<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Every form goes through AppForm (the error summary, the checks of each field, the warning about
 * unsaved changes), and is checked live unless it is listed here with its reason.
 */
class FormsUseAppFormTest extends TestCase
{
    /** A live check here would say whether an account exists, or answer a guess at a password or a code. */
    private const NOT_LIVE = [
        'resources/js/Pages/Auth/ForgotPassword.vue',
        'resources/js/Pages/Auth/Login.vue',
        'resources/js/Pages/Auth/ResetPassword.vue',
        'resources/js/Pages/Auth/TwoFactorChallenge.vue',
        'Modules/Core/resources/js/Pages/Profile/parts/PasswordForm.vue',
        'Modules/Core/resources/js/Pages/Profile/parts/TwoFactorPasswordForm.vue',
        'Modules/Core/resources/js/Pages/Profile/parts/TwoFactorSetup.vue',
        // Only a file, and files are checked on save.
        'Modules/Employee/resources/js/Pages/Employee/parts/ImportDialog.vue',
    ];

    public function test_no_page_draws_its_own_form(): void
    {
        $found = [];

        foreach ($this->sources() as $path => $source) {
            if (preg_match('/<form\b/', $source) && $path !== 'resources/js/Components/form/AppForm.vue') {
                $found[] = $path;
            }
        }

        $this->assertSame([], $found, 'Use <AppForm> instead of <form>.');
    }

    public function test_every_form_is_checked_live_except_the_listed_ones(): void
    {
        $plain = [];

        foreach ($this->sources() as $path => $source) {
            if (preg_match('/\buseForm\s*[<(]/', $source)) {
                $plain[] = $path;
            }

            if (preg_match('/\buse(App)?Form\s*[<(]/', $source) && str_ends_with($path, '.vue')) {
                $this->assertStringContainsString('<AppForm', $source, "{$path} has a form outside AppForm.");
            }
        }

        sort($plain);
        $listed = self::NOT_LIVE;
        sort($listed);

        $this->assertSame($listed, $plain, 'Use useAppForm, or list the form with the reason it is not checked live.');
    }

    /**
     * A control without a `name` neither finds its error nor is found by the summary.
     */
    public function test_every_control_of_a_form_has_a_name(): void
    {
        $missing = [];

        foreach ($this->sources() as $path => $source) {
            if (! str_contains($path, '/Pages/') && ! str_contains($source, '<AppForm')) {
                continue;
            }

            preg_match_all('/<(TextInput|TextareaInput|SelectInput|ColorInput|IconInput|ImageUpload|MultiSelect|RemoteSelect|RemoteMultiSelect|TagsInput|TreeSelect|Toggle|Repeater|Field)\b(?:"[^"]*"|[^">])*>/s', $source, $tags);

            foreach ($tags[0] as $tag) {
                if (! preg_match('/\s:?name="/', $tag)) {
                    $missing[] = $path.': '.strtok($tag, "\n");
                }
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * @return iterable<string, string> the path from the project's root => the content
     */
    private function sources(): iterable
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 3));
        $files = Finder::create()->files()->name(['*.vue', '*.ts'])->notName(['*.spec.ts', 'useAppForm.ts'])
            ->notPath('test/')
            ->in([$root.'/resources/js', ...glob($root.'/Modules/*/resources/js')]);

        foreach ($files as $file) {
            yield substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1) => $file->getContents();
        }
    }
}
