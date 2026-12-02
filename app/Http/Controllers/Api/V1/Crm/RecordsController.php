<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Actions\Crm\ToggleTask;
use App\Exceptions\RuleViolation;
use App\Http\Api\PresentCrm;
use App\Http\Controllers\Crm\RecordDetailsController;
use App\Http\Controllers\Crm\RecordTagController;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Tag;
use App\Support\RecordVisibility;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tags, the workspace's own fields and tasks. The rules for tags and fields live in the screens' controllers, so those are called
 * and a refusal they would show on the page becomes an API error.
 */
class RecordsController extends CrmApiController
{
    public function tagContact(Request $request, Contact $contact, RecordTagController $tags, ContactsController $contacts): JsonResponse
    {
        $request->validate(['name' => ['required', 'string']]);
        $this->screen(fn () => $tags->contact($request, $contact));

        return $contacts->show($contact);
    }

    public function untagContact(Request $request, Contact $contact, Tag $tag, RecordTagController $tags, ContactsController $contacts): JsonResponse
    {
        $this->screen(fn () => $tags->removeContact($request, $contact, $tag));

        return $contacts->show($contact);
    }

    public function tagCompany(Request $request, Company $company, RecordTagController $tags, CompaniesController $companies): JsonResponse
    {
        $request->validate(['name' => ['required', 'string']]);
        $this->screen(fn () => $tags->company($request, $company));

        return $companies->show($company);
    }

    public function untagCompany(Request $request, Company $company, Tag $tag, RecordTagController $tags, CompaniesController $companies): JsonResponse
    {
        $this->screen(fn () => $tags->removeCompany($request, $company, $tag));

        return $companies->show($company);
    }

    public function tagDeal(Request $request, Deal $deal, RecordTagController $tags, DealsController $deals): JsonResponse
    {
        $request->validate(['name' => ['required', 'string']]);
        $this->screen(fn () => $tags->deal($request, $deal));

        return $deals->show($deal);
    }

    public function untagDeal(Request $request, Deal $deal, Tag $tag, RecordTagController $tags, DealsController $deals): JsonResponse
    {
        $this->screen(fn () => $tags->removeDeal($request, $deal, $tag));

        return $deals->show($deal);
    }

    public function contactDetails(Request $request, Contact $contact, RecordDetailsController $details, ContactsController $contacts): JsonResponse
    {
        $this->keepUnsent($request, $contact);
        $this->screen(fn () => $details->contact($request, $contact));

        return $contacts->show($contact);
    }

    public function dealDetails(Request $request, Deal $deal, RecordDetailsController $details, DealsController $deals): JsonResponse
    {
        $this->keepUnsent($request, $deal);
        $this->screen(fn () => $details->deal($request, $deal));

        return $deals->show($deal);
    }

    public function toggleTask(Activity $activity, ToggleTask $toggle, RecordVisibility $visibility): JsonResponse
    {
        // A task belongs to a contact or a deal; a person who may not read either may not complete it.
        $readable = ($activity->deal_id && Deal::visible()->whereKey($activity->deal_id)->exists())
            || ($activity->contact_id && Contact::visible()->whereKey($activity->contact_id)->exists())
            || (! $activity->deal_id && ! $activity->contact_id && ! $visibility->restricted());
        abort_unless($readable, 404);

        return $this->one(PresentCrm::activity($toggle->handle($activity)->load('user')));
    }

    /** The screen's form sends every field; here a field that is not sent keeps its value, and an empty one clears it. */
    private function keepUnsent(Request $request, Contact|Deal $record): void
    {
        $data = $request->validate(['custom' => ['required', 'array']]);
        $request->merge(['custom' => $data['custom'] + ($record->custom ?? [])]);
    }

    private function screen(Closure $call): void
    {
        session()->forget(['error', 'status']);
        $call();
        if ($message = session()->pull('error')) {
            throw RuleViolation::because($message);
        }
    }
}
