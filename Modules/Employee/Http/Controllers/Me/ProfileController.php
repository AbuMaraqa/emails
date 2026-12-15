<?php

namespace Modules\Employee\Http\Controllers\Me;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Support\UploadLimits;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\ProfileRequest;
use Modules\Employee\Entities\SocialLink;
use Modules\Employee\Enums\ProfileRequestStatus;
use Modules\Employee\Enums\SocialPlatform;
use Modules\Employee\Http\Requests\Me\ProfileRequest as UpdateRequest;
use Modules\Mail\Entities\Account;
use Modules\Signature\Support\AccountSignatures;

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
            // Their mail accounts: their own and the shared ones they are responsible for.
            'accounts' => $employee->accounts()->get()
                ->map(fn (Account $account) => [
                    'email' => $account->email,
                    'type' => $account->type->value,
                    'type_label' => $account->type->getLabel(),
                    'status' => $account->status->value,
                    'status_label' => $account->status->getLabel(),
                    'quota_mb' => $account->quota_mb,
                ])
                ->all(),
            // No id and no template name: only what they copy.
            'signatures' => $employee->accounts()->with('signatures')->get()->map(fn (Account $account) => AccountSignatures::of($account))->all(),
            ...$this->editForm($employee),
        ]);
    }

    /**
     * Sends the employee's changes to a reviewer, or applies them at once, as the company chose.
     */
    public function update(UpdateRequest $request): RedirectResponse
    {
        $status = $request->user()->employee->submitProfile($request->validated(), $request->file('photo'));

        return back()->with('success', match ($status) {
            ProfileRequestStatus::PENDING => __('Your changes were sent for approval.'),
            ProfileRequestStatus::APPROVED => __('Your details are updated.'),
            default => __('Nothing differs from your current details, so nothing waits for approval.'),
        });
    }

    /**
     * The form of the self-editable fields and the state of the last request. While one waits, the
     * form shows what was asked for: sending it again replaces it.
     *
     * @return array<string, mixed>
     */
    private function editForm(Employee $employee): array
    {
        $lastRequest = $employee->profileRequests()->with('media')->first();
        $waiting = $lastRequest instanceof ProfileRequest && $lastRequest->isPending() ? $lastRequest : null;
        $asked = array_map(fn (array $change) => $change['new'], $waiting?->getAttribute('changes') ?? []);
        $values = $employee->selfEditableValues();

        return [
            'form' => [...$values, ...array_intersect_key($asked, $values)],
            'proposedPhoto' => ($url = $waiting?->photoUrl()) ? [['id' => 'proposed', 'url' => $url]] : [],
            'photoLimits' => UploadLimits::from(UpdateRequest::PHOTO_RULES),
            'approvalRequired' => (bool) $employee->company?->profile_approval_required,
            'lastRequest' => $lastRequest === null ? null : [
                'status' => $lastRequest->status->value,
                'review_note' => $lastRequest->review_note,
                'created_at' => $lastRequest->created_at?->format('Y-m-d H:i'),
                'reviewed_at' => $lastRequest->reviewed_at?->format('Y-m-d H:i'),
            ],
            'platformOptions' => collect(SocialPlatform::cases())
                ->map(fn (SocialPlatform $platform) => ['value' => $platform->value, 'label' => $platform->getLabel()])
                ->values()
                ->all(),
        ];
    }
}
