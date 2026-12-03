<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Data;

/**
 * What a connector offers (spec 13 §1 integration_definitions). Field lists drive the generic
 * connect form: each field is {key, label, type (text|secret|url|number|select|bool|textarea),
 * required?, options?: list<{value, label}>, help?, default?}.
 */
final readonly class Definition
{
    /**
     * @param  list<array<string, mixed>>  $config
     * @param  list<array<string, mixed>>  $credentials
     * @param  array<string, array{label: string}>  $triggers
     * @param  array<string, array{label: string, input: list<array<string, mixed>>}>  $actions
     * @param  array<string, array{label: string, every_minutes: int}>  $syncJobs
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $category,
        public string $description,
        public string $icon,
        public string $authType,
        public array $config = [],
        public array $credentials = [],
        public array $triggers = [],
        public array $actions = [],
        public array $syncJobs = [],
        public ?string $docsUrl = null,
        public bool $isBeta = false,
    ) {}

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'category' => $this->category,
            'description' => $this->description,
            'icon' => $this->icon,
            'auth_type' => $this->authType,
            'config_schema' => $this->config,
            'credentials_schema' => $this->credentials,
            'triggers' => $this->triggers,
            'actions' => $this->actions,
            'sync_jobs' => $this->syncJobs,
            'docs_url' => $this->docsUrl,
            'is_beta' => $this->isBeta,
        ];
    }
}
