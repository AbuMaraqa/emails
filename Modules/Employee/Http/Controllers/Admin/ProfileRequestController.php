<?php

namespace Modules\Employee\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\ProfileRequest;
use Modules\Employee\Enums\ProfileRequestStatus;
use Modules\Employee\Enums\SocialPlatform;
use Spatie\QueryBuilder\AllowedFilter;

class ProfileRequestController extends Controller
{
    /**
     * The requests of the current company's employees, those still waiting first. A deleted
     * employee's requests are left out.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Employee/ProfileRequest/Index', [
            'table' => AdminTable::for(ProfileRequest::query()
                ->whereHas('employee')
                ->with(['employee.translations', 'employee.socialLinks', 'employee.media', 'company.translations', 'reviewedBy', 'media']))
                ->filters(
                    $this->employeeFilter('search'),
                    $this->employeeFilter('employee'),
                    AdminFilter::exact('status'),
                    ...AdminFilter::dateRange('created_at'),
                    ...AdminFilter::dateRange('reviewed_at'),
                )
                ->sorts('status', 'created_at', 'reviewed_at', 'id')
                ->defaultSort('status,-id')
                ->rows(fn (ProfileRequest $profileRequest) => [
                    'id' => $profileRequest->id,
                    'employee' => $profileRequest->employee->fullName(),
                    'company' => $profileRequest->company?->name,
                    'changes' => $this->changes($profileRequest),
                    'photo' => $this->photo($profileRequest),
                    'status' => $profileRequest->status->value,
                    'status_label' => $profileRequest->status->getLabel(),
                    'reviewer' => $profileRequest->reviewedBy?->name,
                    'reviewed_at' => $profileRequest->reviewed_at?->format('Y-m-d H:i'),
                    'review_note' => $profileRequest->review_note,
                    'created_at' => $profileRequest->created_at?->format('Y-m-d H:i'),
                    'can_review' => $profileRequest->isPending() && $request->user()->can('review', $profileRequest),
                ]),
            'statusOptions' => collect(ProfileRequestStatus::cases())
                ->map(fn (ProfileRequestStatus $status) => ['value' => $status->value, 'label' => $status->getLabel()])
                ->values()
                ->all(),
            'allCompanies' => app(CurrentCompany::class)->id() === null,
        ]);
    }

    public function approve(Request $request, ProfileRequest $profileRequest): RedirectResponse
    {
        $this->authorize('review', $profileRequest);

        return $this->review(
            fn () => $profileRequest->approve($request->user()),
            __('Request approved. The employee\'s details are updated.'),
        );
    }

    public function reject(Request $request, ProfileRequest $profileRequest): RedirectResponse
    {
        $this->authorize('review', $profileRequest);

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['note' => __('Note to the employee')]);

        return $this->review(
            fn () => $profileRequest->reject($request->user(), $data['note'] ?? null),
            __('Request rejected.'),
        );
    }

    /**
     * A refused review (someone else was faster) is said on the reloaded list.
     */
    private function review(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $success);
    }

    /**
     * Matches the employee's first or last name in any language.
     */
    private function employeeFilter(string $name): AllowedFilter
    {
        return AllowedFilter::callback($name, function (Builder $query, mixed $value): void {
            $term = AdminFilter::likeTerm($value);

            $query->whereHas('employee.translations', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('first_name', $term)
                ->orWhereLike('last_name', $term)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$term])));
        });
    }

    /**
     * Old → new for each field but the photo. While it waits, "old" is what the employee's record
     * says now, not when the request was sent.
     *
     * @return list<array{field: string, label: string, old: list<array{platform: ?string, text: string}>, new: list<array{platform: ?string, text: string}>}>
     */
    private function changes(ProfileRequest $profileRequest): array
    {
        $labels = [
            'work_phone' => __('Work phone'),
            'mobile_phone' => __('Mobile phone'),
            'extension' => __('Extension'),
            'social_links' => __('Links'),
        ];
        $changes = $profileRequest->getAttribute('changes');
        $current = $profileRequest->isPending() ? $profileRequest->employee->selfEditableValues() : [];
        $rows = [];

        foreach ($labels as $field => $label) {
            if (isset($changes[$field])) {
                $rows[] = [
                    'field' => $field,
                    'label' => $label,
                    'old' => $this->values(array_key_exists($field, $current) ? $current[$field] : $changes[$field]['old']),
                    'new' => $this->values($changes[$field]['new']),
                ];
            }
        }

        return $rows;
    }

    /**
     * A phone as one line, links as one line each with their platform.
     *
     * @return list<array{platform: ?string, text: string}>
     */
    private function values(string|array|null $value): array
    {
        if (is_array($value)) {
            return array_map(fn (array $link) => [
                'platform' => SocialPlatform::tryFrom((int) $link['platform'])?->getLabel(),
                'text' => $link['url'],
            ], array_values($value));
        }

        return $value === null ? [] : [['platform' => null, 'text' => $value]];
    }

    /**
     * Null when no photo was sent. Once approved the photo is the employee's, so the request has
     * none to show.
     *
     * @return array{old: ?string, new: ?string}|null
     */
    private function photo(ProfileRequest $profileRequest): ?array
    {
        if (! isset($profileRequest->getAttribute('changes')['photo'])) {
            return null;
        }

        return [
            'old' => $profileRequest->isPending() ? $profileRequest->employee->photoUrl('avatar') : null,
            'new' => $profileRequest->photoUrl(),
        ];
    }
}
