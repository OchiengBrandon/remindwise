<?php

declare(strict_types=1);

namespace App\Domain\Records\Http\Requests;

use App\Domain\Records\Models\Person;
use App\Support\Crypto\BlindIndex;
use App\Support\Facades\Settings;
use App\Support\Phone\PhoneNormalizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows($this->route('person') instanceof Person ? 'records.edit' : 'records.create');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone_primary' => PhoneNormalizer::e164($this->string('phone_primary')->toString()) ?? $this->input('phone_primary')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $values = static fn (string $key): array => array_column(Settings::get($key)->array(), 'value');
        $current = $this->route('person');
        $currentId = $current instanceof Person ? $current->id : null;

        return [
            'title' => ['nullable', 'string', 'max:20'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in($values('records.genders'))],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'phone_primary' => ['nullable', 'string', 'regex:/^\+[1-9]\d{7,14}$/', function (string $a, mixed $v, Closure $fail) use ($currentId): void {
                $dup = Person::query()->where('phone_primary_hash', BlindIndex::of((string) $v))
                    ->when($currentId !== null, fn ($q) => $q->whereKeyNot($currentId))->value('number');
                if (is_string($dup) && ! $this->boolean('allow_duplicate_phone')) {
                    $fail(__('This phone number already belongs to :number.', ['number' => $dup]));
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'national_id' => ['nullable', 'string', 'max:40'],
            'preferred_language' => ['nullable', 'string', 'max:5'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'town' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', Rule::in($values('records.sources'))],
            'attributes' => ['nullable', 'array'],
            'attributes.insurance_scheme' => ['nullable', 'string', 'max:60'],
            'attributes.insurance_member_no' => ['nullable', 'string', 'max:60'],
            'attributes.occupation' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone_primary.regex' => __('Enter a valid phone number.')];
    }
}
