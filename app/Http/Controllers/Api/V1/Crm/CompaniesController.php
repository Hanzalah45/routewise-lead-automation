<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Actions\Crm\DeleteCrmRecord;
use App\Actions\Crm\SaveCompany;
use App\Http\Api\PresentCrm;
use App\Models\Company;
use App\Queries\CompanyList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompaniesController extends CrmApiController
{
    private const LINKS = 100;

    public function index(Request $request, CompanyList $list): JsonResponse
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'tag' => ['nullable', 'string', 'max:60']]);
        $page = $this->listed($request, fn (int $perPage) => $list->page($filters, $perPage));
        collect($page->items())->each->load('tags');

        return $this->paged($page, [PresentCrm::class, 'company']);
    }

    public function show(Company $company): JsonResponse
    {
        return $this->one($this->full($company));
    }

    public function store(ApiCompanyRequest $request, SaveCompany $save): JsonResponse
    {
        return $this->created($this->full($save->handle($request->validated(), $request->user())));
    }

    public function update(ApiCompanyRequest $request, Company $company, SaveCompany $save): JsonResponse
    {
        return $this->show($save->handle($request->validated(), $request->user(), $company));
    }

    public function destroy(Request $request, Company $company, DeleteCrmRecord $delete): JsonResponse
    {
        $item = $delete->handle($company, $request->user());

        return $this->one(['ok' => true, 'message' => 'Company deleted. Its contacts and deals were kept. It stays in the trash for 30 days.', 'trash_id' => $item->id]);
    }

    /** One company with its newest contacts and deals (the counts cover all of them). */
    private function full(Company $company): array
    {
        $company->refresh()->load(['owner', 'tags'])->loadCount(['contacts' => fn ($q) => $q->visible(), 'deals' => fn ($q) => $q->visible()]);

        return PresentCrm::company($company) + [
            'contacts' => $company->contacts()->visible()->orderByDesc('id')->limit(self::LINKS)->get()->map([PresentCrm::class, 'link'])->all(),
            'deals' => $company->deals()->visible()->orderByDesc('id')->limit(self::LINKS)->get()->map([PresentCrm::class, 'link'])->all(),
        ];
    }
}
