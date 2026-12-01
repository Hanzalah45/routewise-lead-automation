<?php

namespace App\Http\Controllers\Crm;

use App\Actions\Crm\DeleteCrmRecord;
use App\Actions\Crm\SaveContact;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ContactRequest;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Owner;
use App\Queries\ContactList;
use App\Support\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function index(Request $request, ContactList $list): View
    {
        return view('crm.contacts.index', [
            'contacts' => $list->page($request->only(['q', 'owner', 'sort', 'tag'])),
            'owners' => Owner::orderBy('name')->get(),
            'total' => Contact::visible()->count(),
        ]);
    }

    public function show(Contact $contact): View
    {
        $contact->load(['company', 'owner', 'deals' => fn ($q) => $q->visible()->with('stage'), 'activities.user']);

        return view('crm.contacts.show', ['contact' => $contact]);
    }

    public function create(): View
    {
        return view('crm.contacts.form', $this->formData(new Contact()));
    }

    public function store(ContactRequest $request, SaveContact $save): RedirectResponse
    {
        $contact = $save->handle($request->validated(), $request->user());

        return redirect()->route('contacts.show', $contact)->with('status', __('Contact saved.'));
    }

    public function edit(Contact $contact): View
    {
        return view('crm.contacts.form', $this->formData($contact));
    }

    public function update(ContactRequest $request, Contact $contact, SaveContact $save): RedirectResponse
    {
        $save->handle($request->validated(), $request->user(), $contact);

        return redirect()->route('contacts.show', $contact)->with('status', __('Contact updated.'));
    }

    public function destroy(Request $request, Contact $contact, DeleteCrmRecord $delete): RedirectResponse
    {
        $item = $delete->handle($contact, $request->user());

        return redirect()->route('contacts.index')->with('status', __('Contact deleted. Their deals were kept. It stays in the trash for 30 days.'))->with('undo_item', $item->id);
    }

    /** @return array<string,mixed> */
    private function formData(Contact $contact): array
    {
        return ['contact' => $contact, 'owners' => Owner::where(fn ($q) => $q->where('active', true)->orWhere('id', $contact->owner_id))->orderBy('name')->get(), 'companies' => Company::visible()->orderBy('name')->limit(500)->pluck('name'), 'countries' => Countries::all()];
    }
}
