<?php

declare(strict_types=1);

namespace App\Domain\Email\Http\Requests;

use App\Domain\Email\Models\EmailDomain;
use App\Domain\Email\Models\EmailIdentity;
use App\Domain\Email\Support\EmailAddress;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Facades\Settings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class EmailIdentityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('providers.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $identity = $this->route('identity');
        $ignore = $identity instanceof EmailIdentity ? $identity->id : null;

        return [
            'domain_id' => ['required', 'string', static function (string $attr, mixed $value, Closure $fail): void {
                if (! EmailDomain::query()->whereKey($value)->exists()) {
                    $fail(__('Choose one of your sending domains.'));
                }
            }],
            'branch_id' => ['nullable', 'string', static function (string $attr, mixed $value, Closure $fail): void {
                if ($value !== null && ! Branch::query()->whereKey($value)->exists()) {
                    $fail(__('Choose one of your branches.'));
                }
            }],
            'from_name' => ['required', 'string', 'max:120'],
            'from_email' => ['required', 'email', 'max:191', function (string $attr, mixed $value, Closure $fail) use ($ignore): void {
                $domain = EmailDomain::query()->whereKey($this->input('domain_id'))->value('domain');
                if (is_string($domain) && EmailAddress::domainOf((string) $value) !== mb_strtolower($domain)) {
                    $fail(__('The address must end in @:domain.', ['domain' => $domain]));
                }
                if (EmailIdentity::query()->where('from_email', mb_strtolower((string) $value))->when($ignore !== null, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
                    $fail(__('This address is already set up.'));
                }
            }],
            'reply_to' => ['nullable', 'email', 'max:191'],
            'categories_allowed' => ['nullable', 'array'],
            'categories_allowed.*' => ['string', Rule::in(array_map(strval(...), array_keys(Settings::get('privacy.consent.defaults')->array())))],
            'is_default' => ['required', 'boolean'],
            'signature_html' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array{domain_id: string, branch_id: string|null, from_name: string, from_email: string, reply_to: string|null, categories_allowed: list<string>, is_default: bool, signature_html: string|null} */
    public function payload(): array
    {
        $this->validated();
        $nullable = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->toString() : null;

        return [
            'domain_id' => $this->string('domain_id')->toString(),
            'branch_id' => $nullable('branch_id'),
            'from_name' => $this->string('from_name')->toString(),
            'from_email' => $this->string('from_email')->toString(),
            'reply_to' => $nullable('reply_to'),
            'categories_allowed' => array_values(array_map(strval(...), array_filter((array) $this->input('categories_allowed', []), is_string(...)))),
            'is_default' => $this->boolean('is_default'),
            'signature_html' => $nullable('signature_html'),
        ];
    }
}
