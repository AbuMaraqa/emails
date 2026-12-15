<?php

namespace Modules\Core\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Entities\User;
use Modules\Core\Support\ActivityLogRows;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Spatie\Activitylog\Models\Activity;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The global activity log, read only: who changed which record, when, and what changed. A viewer
 * sees only entries about records they may list, and secrets never reach the page (ActivityLogRows).
 */
class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        // Only entries about records the viewer may list (a user's entries need User View List...).
        // Entries about no model (settings) go by their log name instead.
        // A user's entries only while that account is visible to the viewer (UserPolicy): another
        // company's people stay out of a Company Admin's log.
        $types = ActivityLogRows::visibleTypes($request->user());
        $logNames = ActivityLogRows::visibleLogNames($request->user());
        $visibleUsers = User::query()->visibleTo($request->user())->select('id');
        $allowed = app(CurrentCompany::class)->allowedIds($request->user());
        $visible = fn () => Activity::query()
            ->when($allowed !== null, fn (Builder $query) => $this->withoutHiddenCompanyChanges($query, $allowed))
            ->where(function (Builder $query) use ($types, $logNames, $visibleUsers): void {
            foreach ($types as $type) {
                $query->orWhere(fn (Builder $query) => $query
                    ->where('subject_type', $type)
                    ->when($type === User::class, fn (Builder $query) => $query->whereIn('subject_id', $visibleUsers)));
            }

            $query->orWhere(fn (Builder $query) => $query->whereNull('subject_type')->whereIn('log_name', $logNames));
        });

        $companyNames = ActivityLogRows::companyNames();

        $causerIds = $visible()
            ->where('causer_type', (new User)->getMorphClass())
            ->whereNotNull('causer_id')
            ->distinct()
            ->pluck('causer_id');

        return Inertia::render('Core/ActivityLog/Index', [
            'table' => AdminTable::for($visible()->with('causer'))
                ->filters(
                    AdminFilter::exact('log_name'),
                    AllowedFilter::callback('causer', function (Builder $query, mixed $value): void {
                        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX]]);

                        if ($id !== false) {
                            $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id);
                        }
                    }),
                    ...AdminFilter::dateRange('date', 'created_at'),
                )
                ->sorts('id', 'created_at')
                ->rows(fn (Activity $activity) => ActivityLogRows::row($activity, $companyNames)),
            'logNames' => ActivityLogRows::logNameOptions($visible()->distinct()->orderBy('log_name')->pluck('log_name')),
            'causers' => User::query()->whereKey($causerIds)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user) => ['value' => $user->id, 'label' => $user->name])
                ->values(),
        ]);
    }

    /**
     * Leaves out a change of an account's companies that gave or took none of $allowed: the entry
     * alone would tell that the account works somewhere else too.
     *
     * @param  list<int>  $allowed
     */
    private function withoutHiddenCompanyChanges(Builder $query, array $allowed): Builder
    {
        return $query->where(function (Builder $query) use ($allowed): void {
            $query->whereNull('event')->orWhere('event', '!=', 'companies-changed');

            foreach ($allowed as $id) {
                $query->orWhereRaw(
                    "COALESCE(JSON_CONTAINS(attribute_changes, ?, '$.attributes.companies'), 0) <> COALESCE(JSON_CONTAINS(attribute_changes, ?, '$.old.companies'), 0)",
                    [(string) $id, (string) $id],
                );
            }
        });
    }
}
