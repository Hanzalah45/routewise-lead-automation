<?php

namespace App\Http\Controllers\Crm;

use App\Actions\Crm\DeleteCrmRecord;
use App\Actions\Crm\SaveCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CompanyRequest;
use App\Models\Company;
use App\Models\Owner;
use App\Queries\CompanyList;
use App\Support\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function index(Request $request, CompanyList $list): View
    {
        return view('crm.companies.index', ['companies' => $list->page($request->only(['q', 'tag'])), 'total' => Company::visible()->count()]);
    }

    public function show(Company $company): View
    {
        $company->load(['owner', 'contacts' => fn ($q) => $q->visible(), 'deals' => fn ($q) => $q->visible()->with('stage')]);

        return view('crm.companies.show', ['company' => $company]);
    }

    public function create(): View
    {
        return view('crm.companies.form', $this->formData(new Company()));
    }

    public function store(CompanyRequest $request, SaveCompany $save): RedirectResponse
    {
        $company = $save->handle($request->validated(), $request->user());

        return redirect()->route('companies.show', $company)->with('status', __('Company saved.'));
    }

    public function edit(Company $company): View
    {
        return view('crm.companies.form', $this->formData($company));
    }

    public function update(CompanyRequest $request, Company $company, SaveCompany $save): RedirectResponse
    {
        $save->handle($request->validated(), $request->user(), $company);

        return redirect()->route('companies.show', $company)->with('status', __('Company updated.'));
    }

    public function destroy(Request $request, Company $company, DeleteCrmRecord $delete): RedirectResponse
    {
        $item = $delete->handle($company, $request->user());

        return redirect()->route('companies.index')->with('status', __('Company deleted. Its contacts and deals were kept. It stays in the trash for 30 days.'))->with('undo_item', $item->id);
    }

    /** @return array<string,mixed> */
    private function formData(Company $company): array
    {
        return ['company' => $company, 'owners' => Owner::where(fn ($q) => $q->where('active', true)->orWhere('id', $company->owner_id))->orderBy('name')->get(), 'countries' => Countries::all()];
    }
}
