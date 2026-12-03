<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catalogue row for a connector type, written from code by ConnectorRegistry::sync().
 *
 * @property string $key
 * @property string $name
 * @property string $category
 * @property string $description
 * @property string $icon
 * @property string $auth_type
 * @property list<array<string, mixed>> $config_schema
 * @property list<array<string, mixed>> $credentials_schema
 * @property array<string, mixed> $triggers
 * @property array<string, mixed> $actions
 * @property array<string, mixed> $sync_jobs
 * @property string|null $docs_url
 * @property bool $is_beta
 */
class IntegrationDefinition extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'name', 'category', 'description', 'icon', 'auth_type', 'config_schema', 'credentials_schema', 'triggers', 'actions', 'sync_jobs', 'docs_url', 'is_beta'];

    protected function casts(): array
    {
        return [
            'config_schema' => 'array',
            'credentials_schema' => 'array',
            'triggers' => 'array',
            'actions' => 'array',
            'sync_jobs' => 'array',
            'is_beta' => 'boolean',
        ];
    }
}
