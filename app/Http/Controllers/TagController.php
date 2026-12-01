<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Settings > Tags: every tag in the workspace, with how many leads carry it; rename or delete. */
class TagController extends Controller
{
    public function index(): View
    {
        return view('tags.index', [
            'tags' => Tag::withCount(['leads', 'contacts', 'companies', 'deals'])->orderBy('name')->paginate(\App\Support\Paging::size())->withQueryString(),
            'total' => Tag::count(),
        ]);
    }

    public function update(Request $request, Tag $tag): RedirectResponse
    {
        $raw = $request->input('name');
        $name = is_string($raw) ? Tag::clean($raw) : '';   // anything but plain text counts as nothing typed
        if ($name === '' || mb_strlen($name) > 30 || ! preg_match(Tag::PATTERN, $name)) {
            throw ValidationException::withMessages(['name' => 'A tag is 1 to 30 letters, numbers or simple signs (space - _ & . + # /).']);
        }
        if (Tag::where('slug', Tag::slugOf($name))->where('id', '!=', $tag->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'You already have a tag with this name. Delete or rename that one first.']);
        }
        $old = $tag->name;
        $tag->update(['name' => $name, 'slug' => Tag::slugOf($name)]);
        AuditLog::record('tag.renamed', $request->user(), null, ['from' => $old, 'to' => $name]);

        return redirect()->route('tags.index')->with('status', __('Tag ":old" is now ":name" on every lead that had it.', ['old' => $old, 'name' => $name]));
    }

    public function destroy(Request $request, Tag $tag): RedirectResponse
    {
        $count = $tag->leads()->count();
        AuditLog::record('tag.deleted', $request->user(), null, ['name' => $tag->name, 'leads' => $count]);
        $tag->delete();   // the links to leads go with it; the leads stay

        return redirect()->route('tags.index')->with('status', trans_choice('{1} Tag ":name" deleted. :count lead kept, without it.|[0,*] Tag ":name" deleted. :count leads kept, without it.', $count, ['count' => $count, 'name' => $tag->name]));
    }
}
