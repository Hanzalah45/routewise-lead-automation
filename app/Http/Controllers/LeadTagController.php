<?php

namespace App\Http\Controllers;

use App\Support\Say;
use App\Models\Lead;
use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Putting a tag on a lead and taking it off. Anyone who can work the lead may do it. The history of the lead says who did. */
class LeadTagController extends Controller
{
    public function store(Request $request, Lead $lead): RedirectResponse
    {
        $raw = $request->input('name');
        $name = is_string($raw) ? Tag::clean($raw) : '';   // anything but plain text counts as nothing typed
        if ($name === '' || mb_strlen($name) > 30 || ! preg_match(Tag::PATTERN, $name)) {
            return back()->with('error', __('A tag is 1 to 30 letters, numbers or simple signs (space - _ & . + # /), for example "VIP" or "Quote sent".'));
        }
        if ($lead->tags()->count() >= Tag::MAX_PER_LEAD && ! $lead->tags()->where('tags.slug', Tag::slugOf($name))->exists()) {
            return back()->with('error', __('A lead can have at most :max_per_lead tags. Remove one first.', ['max_per_lead' => Tag::MAX_PER_LEAD]));
        }

        $tag = Tag::where('slug', Tag::slugOf($name))->first();
        if (! $tag) {
            if (Tag::count() >= Tag::MAX_PER_WORKSPACE) {
                return back()->with('error', __('Your workspace has :max_per_workspace tags already. Delete one you no longer use under Settings > Tags, or reuse an existing tag.', ['max_per_workspace' => Tag::MAX_PER_WORKSPACE]));
            }
            $tag = Tag::create(['name' => $name, 'slug' => Tag::slugOf($name)]);
        }
        if ($lead->tags()->where('tags.id', $tag->id)->exists()) {
            return back()->with('status', __('This lead already has the tag ":name".', ['name' => $tag->name]));
        }
        $lead->tags()->attach($tag->id);
        $lead->record('tag_added', Say::t(':user added the tag ":tag".', ['user' => $request->user()->name, 'tag' => (string) $tag->name]));

        return back()->with('status', __('Tag ":name" added.', ['name' => $tag->name]));
    }

    public function destroy(Request $request, Lead $lead, Tag $tag): RedirectResponse
    {
        if ($lead->tags()->detach($tag->id) > 0) {
            $lead->record('tag_removed', Say::t(':user removed the tag ":tag".', ['user' => $request->user()->name, 'tag' => (string) $tag->name]));
        }

        return back()->with('status', __('Tag ":name" removed from this lead.', ['name' => $tag->name]));
    }
}
