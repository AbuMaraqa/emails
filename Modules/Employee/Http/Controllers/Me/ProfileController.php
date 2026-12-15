<?php

namespace Modules\Employee\Http\Controllers\Me;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Employee\Entities\SocialLink;

/**
 * The employee's own area. Everything is read from the signed-in user's employee: no id ever
 * comes from the URL (the `employee` middleware already made sure there is one).
 */
class ProfileController extends Controller
{
    public function index(Request $request): Response
    {
        $employee = $request->user()->employee;
        $employee->load(['translations', 'department.translations', 'company.translations', 'socialLinks', 'media']);

        return Inertia::render('Employee/Me/Index', [
            'employee' => [
                'name' => $employee->fullName(),
                'names' => collect(config('app.locales'))
                    ->map(fn (array $locale, string $code) => [
                        'code' => $code,
                        'native' => $locale['native'],
                        'dir' => $locale['dir'],
                        'name' => $employee->translate($code, false) ? $employee->fullName($code) : '',
                    ])
                    ->values()
                    ->all(),
                // رابط موقّع قصير العمر، كما في لوحة الإدارة
                'photo_url' => $employee->photoUrl('avatar'),
                'job_title' => $employee->job_title,
                'work_location' => $employee->work_location,
                'department' => $employee->department?->name,
                'company' => $employee->company?->name,
                'email' => $request->user()->email,
                'work_phone' => $employee->work_phone,
                'mobile_phone' => $employee->mobile_phone,
                'extension' => $employee->extension,
                'website' => $employee->website,
                'social_links' => $employee->socialLinks
                    ->map(fn (SocialLink $link) => ['platform' => $link->platform->value, 'label' => $link->platform->getLabel(), 'url' => $link->url])
                    ->values()
                    ->all(),
            ],
        ]);
    }
}
