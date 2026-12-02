<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Models\Model;

/**
 * @property string $id
 * @property string $permission_name
 * @property string $group
 * @property array<string, string> $label
 * @property array<string, string>|null $description
 * @property int $sort_order
 * @property bool $is_customised
 */
class PermissionLabel extends Model
{
    protected $fillable = ['permission_name', 'group', 'label', 'description', 'sort_order', 'is_customised'];

    protected function casts(): array
    {
        return [
            'label' => 'array',
            'description' => 'array',
            'is_customised' => 'boolean',
        ];
    }

    public function labelFor(string $locale): string
    {
        return $this->label[$locale] ?? $this->label['en'] ?? $this->permission_name;
    }
}
