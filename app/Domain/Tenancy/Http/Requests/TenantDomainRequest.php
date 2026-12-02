<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Http\Requests;

use App\Domain\Tenancy\Contracts\TenancyResolutionSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class TenantDomainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('settings.manage');
    }

    protected function prepareForValidation(): void
    {
        $domain = strtolower(trim((string) $this->input('domain'), " .\t\n"));
        $domain = (string) preg_replace('#^https?://#', '', $domain);
        $this->merge(['domain' => explode('/', $domain)[0]]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'domain' => [
                'required', 'string', 'max:253',
                'regex:/^(?=.{1,253}$)(?!-)([a-z0-9-]{1,63}(?<!-)\.)+[a-z]{2,63}$/',
                Rule::unique('tenant_domains', 'domain'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $root = resolve(TenancyResolutionSettings::class)->rootDomain();
                    $appHost = parse_url(config()->string('app.url'), PHP_URL_HOST);
                    foreach (array_filter([$root, is_string($appHost) ? $appHost : null]) as $platformHost) {
                        if ($value === $platformHost || str_ends_with((string) $value, '.'.$platformHost)) {
                            $fail(__('Use your own domain; platform addresses are assigned automatically.'));
                        }
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['domain.regex' => __('Enter a domain name such as book.example.com.')];
    }
}
