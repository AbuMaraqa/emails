<?php

namespace Modules\Company\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Support\CurrentCompany;

class CurrentCompanyController extends Controller
{
    /**
     * The header's company switcher. Anyone but a Super Admin picks only one of their own companies
     * (another is a 403 and the session stays as it was); only a Super Admin may pick "All companies".
     */
    public function update(Request $request, CurrentCompany $current): RedirectResponse
    {
        $allowed = $current->allowedIds($request->user());

        $data = $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $id = isset($data['company_id']) ? (int) $data['company_id'] : null;

        if ($allowed !== null) {
            abort_unless($id !== null && in_array($id, $allowed, true), 403);
        } elseif ($id !== null) {
            $request->validate([
                'company_id' => [Rule::exists(config('company.table_prefix') . 'companies', 'id')->withoutTrashed()],
            ]);
        }

        $current->set($id);

        return back();
    }
}
