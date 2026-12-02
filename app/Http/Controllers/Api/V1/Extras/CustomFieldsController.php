<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Api\PresentExtras;
use App\Http\Controllers\CustomFieldController;
use App\Models\CustomField;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The workspace's own fields (admins and owners), checked by the screen's own rules. "options" may be sent as a list. */
class CustomFieldsController extends ExtrasController
{
    public function index(): JsonResponse
    {
        return $this->many(CustomField::orderBy('position')->orderBy('id')->get()->map([PresentExtras::class, 'customField']));
    }

    public function store(Request $request, CustomFieldController $screen): JsonResponse
    {
        $this->optionsAsText($request);
        $this->screen(fn () => $screen->store($request));

        return $this->created(PresentExtras::customField(CustomField::orderByDesc('id')->firstOrFail()));
    }

    /** Only the fields sent change. The kind of a field never changes. */
    public function update(Request $request, CustomField $customField, CustomFieldController $screen): JsonResponse
    {
        $request->merge(array_diff_key(['name' => $customField->name, 'options' => $customField->options], $request->all()));
        $this->optionsAsText($request);
        $this->screen(fn () => $screen->update($request, $customField));

        return $this->one(PresentExtras::customField($customField->refresh()));
    }

    public function destroy(Request $request, CustomField $customField, CustomFieldController $screen): JsonResponse
    {
        return $this->done($this->screen(fn () => $screen->destroy($request, $customField)));
    }

    /** The screen takes one option per line. */
    private function optionsAsText(Request $request): void
    {
        $options = $request->input('options');
        if (is_array($options) && $options === array_filter($options, 'is_string')) {
            $request->merge(['options' => implode("\n", $options)]);
        }
    }
}
