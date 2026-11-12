<?php

namespace App\Http\Requests\Team;

use App\Models\CustomRole;
use App\Support\Roles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "role" is a built-in role, or "custom:ID" for one of this workspace's own roles. */
class ChangeRoleRequest extends FormRequest
{
    public function rules(): array
    {
        $custom = CustomRole::pluck('id')->map(fn ($id) => "custom:{$id}")->all();

        return ['role' => ['required', Rule::in([...Roles::assignableBy($this->user()->rank()), ...$custom])]];
    }

    /** The custom role id when one was chosen. */
    public function customRoleId(): ?int
    {
        $role = (string) $this->validated('role');

        return str_starts_with($role, 'custom:') ? (int) substr($role, 7) : null;
    }
}
