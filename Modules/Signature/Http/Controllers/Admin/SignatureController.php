<?php

namespace Modules\Signature\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Company\Entities\Company;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Signature\Entities\Signature;
use Modules\Signature\Jobs\RenderSignatures;
use Modules\Signature\Support\AccountSignatures;
use Spatie\QueryBuilder\AllowedFilter;
use Throwable;

/**
 * Every mail account with its finished signature, ready to be copied. The signatures are drawn by
 * the RenderSignatures job.
 */
class SignatureController extends Controller
{
    /**
     * The company scope keeps everyone to the current company's accounts (a Super Admin in
     * "All companies" sees every company's, and may choose one).
     */
    public function index(Request $request): Response
    {
        $allCompanies = app(CurrentCompany::class)->id() === null;
        $signatures = [];

        return Inertia::render('Signature/Signature/Index', [
            'table' => AdminTable::for(Account::query()->with(['employee.translations', 'company.translations', 'signatures']))
                ->filters(
                    AllowedFilter::callback('search', fn (Builder $query, mixed $value) => $query->search(AdminFilter::likeTerm($value))),
                    AllowedFilter::callback('ready', fn (Builder $query, mixed $value) => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->whereHas('signatures')
                        : $query->whereDoesntHave('signatures')),
                    AdminFilter::exact('company', 'company_id'),
                    AdminFilter::exact('domain', 'domain_id'),
                    AdminFilter::text('email'),
                )
                ->sorts('email', 'id')
                ->defaultSort('email')
                ->prepare(function (Collection $accounts) use (&$signatures, $request): void {
                    $signatures = AccountSignatures::all($accounts, $request->user());
                })
                ->rows(function (Account $account) use (&$signatures): array {
                    return [
                        'id' => $account->id,
                        'employee' => $account->employee?->fullName(),
                        'company' => $account->company?->name,
                        ...$signatures[$account->id],
                        'delivered_at' => $this->deliveredAt($account),
                    ];
                }),
            'domainOptions' => Domain::query()->orderBy('name')->get()
                ->map(fn (Domain $domain) => ['value' => $domain->id, 'label' => $domain->name])
                ->all(),
            'companyOptions' => $allCompanies
                ? Company::query()->with('translations')->orderBy('id')->get()
                    ->map(fn (Company $company) => ['value' => $company->id, 'label' => (string) $company->name])
                    ->all()
                : [],
            'allCompanies' => $allCompanies,
            // Before the plugin is set up nothing can arrive: the list says nothing about it.
            'roundcube' => filled(config('services.roundcube.secret')),
        ]);
    }

    /**
     * When Roundcube was given the account's signatures as they are now; null while one of them has
     * not reached it.
     */
    private function deliveredAt(Account $account): ?string
    {
        return $account->signatures->every(fn (Signature $signature) => $signature->isDelivered())
            ? $account->signatures->max('roundcube_synced_at')?->format('Y-m-d H:i')
            : null;
    }

    /**
     * Draws the signature of one account again, after it could not be drawn. Whether it may have one
     * is the job's to say: then the page gives the reason.
     */
    public function render(Account $account): RedirectResponse
    {
        try {
            RenderSignatures::dispatchSync($account->id);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', __('The signature could not be prepared. Try again later.'));
        }

        return $account->signatures()->exists() ? back()->with('success', __('The signature is ready.')) : back();
    }
}
