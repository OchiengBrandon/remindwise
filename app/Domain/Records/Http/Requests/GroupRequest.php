<?php

declare(strict_types=1);

namespace App\Domain\Records\Http\Requests;

use App\Domain\Messaging\Support\Audience;
use App\Domain\Records\Models\Group;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class GroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('records.edit');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $group = $this->route('group');
        $type = $group instanceof Group ? $group->type : $this->input('type');

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('groups', 'name')->where('tenant_id', resolve(CurrentTenant::class)->id())->ignore($group instanceof Group ? $group->id : null)],
            'description' => ['nullable', 'string', 'max:500'],
            // The type is fixed after creation: members of a static group would be lost otherwise.
            'type' => [$group instanceof Group ? 'prohibited' : 'required', Rule::in([Group::STATIC, Group::DYNAMIC])],
            'rule' => [$type === Group::DYNAMIC ? 'required' : 'prohibited', 'nullable', Rule::in(Audience::ruleKeys())],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }
}
