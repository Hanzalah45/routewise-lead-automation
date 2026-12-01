<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Putting a workspace tag on a contact, company or deal and taking it off. Anyone who can work CRM records may do it; the audit log says who. */
class RecordTagController extends Controller
{
    public function contact(Request $request, Contact $contact): RedirectResponse
    {
        return $this->add($request, $contact, 'contact', $contact->fullName());
    }

    public function company(Request $request, Company $company): RedirectResponse
    {
        return $this->add($request, $company, 'company', $company->name);
    }

    public function deal(Request $request, Deal $deal): RedirectResponse
    {
        return $this->add($request, $deal, 'deal', $deal->name);
    }

    public function removeContact(Request $request, Contact $contact, Tag $tag): RedirectResponse
    {
        return $this->remove($request, $contact, $tag, 'contact', $contact->fullName());
    }

    public function removeCompany(Request $request, Company $company, Tag $tag): RedirectResponse
    {
        return $this->remove($request, $company, $tag, 'company', $company->name);
    }

    public function removeDeal(Request $request, Deal $deal, Tag $tag): RedirectResponse
    {
        return $this->remove($request, $deal, $tag, 'deal', $deal->name);
    }

    private function add(Request $request, Contact|Company|Deal $record, string $kind, string $title): RedirectResponse
    {
        $raw = $request->input('name');
        $name = is_string($raw) ? Tag::clean($raw) : '';   // anything but plain text counts as nothing typed
        if ($name === '' || mb_strlen($name) > 30 || ! preg_match(Tag::PATTERN, $name)) {
            return back()->with('error', __('A tag is 1 to 30 letters, numbers or simple signs (space - _ & . + # /), for example "VIP" or "Quote sent".'));
        }
        if ($record->tags()->count() >= Tag::MAX_PER_LEAD && ! $record->tags()->where('tags.slug', Tag::slugOf($name))->exists()) {
            return back()->with('error', 'A '.$kind.' can have at most '.Tag::MAX_PER_LEAD.' tags. Remove one first.');
        }
        $tag = Tag::where('slug', Tag::slugOf($name))->first();
        if (! $tag) {
            if (Tag::count() >= Tag::MAX_PER_WORKSPACE) {
                return back()->with('error', __('Your workspace has :max_per_workspace tags already. Delete one you no longer use under Settings > Tags, or reuse an existing tag.', ['max_per_workspace' => Tag::MAX_PER_WORKSPACE]));
            }
            $tag = Tag::create(['name' => $name, 'slug' => Tag::slugOf($name)]);
        }
        if ($record->tags()->where('tags.id', $tag->id)->exists()) {
            return back()->with('status', "This {$kind} already has the tag \"{$tag->name}\".");
        }
        $record->tags()->attach($tag->id);
        AuditLog::record("crm.{$kind}_tag_added", $request->user(), null, ['record' => $title, 'tag' => $tag->name]);

        return back()->with('status', __('Tag ":name" added.', ['name' => $tag->name]));
    }

    private function remove(Request $request, Contact|Company|Deal $record, Tag $tag, string $kind, string $title): RedirectResponse
    {
        if ($record->tags()->detach($tag->id) > 0) {
            AuditLog::record("crm.{$kind}_tag_removed", $request->user(), null, ['record' => $title, 'tag' => $tag->name]);
        }

        return back()->with('status', "Tag \"{$tag->name}\" removed from this {$kind}.");
    }
}
