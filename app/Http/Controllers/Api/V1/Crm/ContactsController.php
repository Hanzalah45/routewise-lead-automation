<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Actions\Crm\AddActivity;
use App\Actions\Crm\DeleteCrmRecord;
use App\Actions\Crm\SaveContact;
use App\Http\Api\PresentCrm;
use App\Models\Contact;
use App\Models\CustomField;
use App\Queries\ContactList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Contacts. A person limited to their own records gets 404 for the others, as on screen. */
class ContactsController extends CrmApiController
{
    public function index(Request $request, ContactList $list): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'owner' => ['nullable', 'string', 'max:20'], 'tag' => ['nullable', 'string', 'max:60'], 'sort' => ['nullable', Rule::in(['name', 'newest'])],
        ]);
        $page = $this->listed($request, fn (int $perPage) => $list->page($filters, $perPage));
        collect($page->items())->each->load('tags');

        return $this->paged($page, [PresentCrm::class, 'contact']);
    }

    public function show(Contact $contact): JsonResponse
    {
        return $this->one($this->full($contact));
    }

    public function store(ApiContactRequest $request, SaveContact $save): JsonResponse
    {
        return $this->created($this->full($save->handle($request->validated(), $request->user())));
    }

    public function update(ApiContactRequest $request, Contact $contact, SaveContact $save): JsonResponse
    {
        // A company name that was not sent leaves the link as it is.
        $data = $request->validated() + ($request->has('company') ? [] : ['company_id' => $contact->company_id]);

        return $this->show($save->handle($data, $request->user(), $contact));
    }

    public function destroy(Request $request, Contact $contact, DeleteCrmRecord $delete): JsonResponse
    {
        $item = $delete->handle($contact, $request->user());

        return $this->one(['ok' => true, 'message' => 'Contact deleted. Their deals were kept. It stays in the trash for 30 days.', 'trash_id' => $item->id]);
    }

    public function activities(Request $request, Contact $contact): JsonResponse
    {
        return $this->page($request, $contact->activities()->with('user'), [PresentCrm::class, 'activity']);
    }

    public function addActivity(ApiActivityRequest $request, Contact $contact, AddActivity $add): JsonResponse
    {
        return $this->created(PresentCrm::activity($add->handle($contact, $request->user(), $request->validated())->refresh()->load('user')));
    }

    /** One contact with its deals and the workspace's own fields. */
    private function full(Contact $contact): array
    {
        $contact->refresh()->load(['company', 'owner', 'tags', 'deals' => fn ($q) => $q->visible()->orderByDesc('id')]);

        return PresentCrm::contact($contact) + [
            'deals' => $contact->deals->map([PresentCrm::class, 'link'])->all(),
            'details' => PresentCrm::details(CustomField::orderBy('position')->orderBy('id')->get(), $contact->custom),
        ];
    }
}
