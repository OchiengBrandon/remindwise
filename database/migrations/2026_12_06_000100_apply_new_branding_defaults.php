<?php

declare(strict_types=1);

use App\Domain\Settings\Contracts\SettingStore;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| New look: light by default with teal and saffron, rounder corners. Only defaults that were never
| changed move; colours a workspace picked itself are stored as values and stay as they are.
*/
return new class extends Migration
{
    /** key => [old default, new default] */
    private const array DEFAULTS = [
        'branding.primary_color' => ['#0EA5E9', '#00897B'],
        'branding.accent_color' => ['#8B5CF6', '#E0A526'],
        'branding.radius' => [12, 16],
        'branding.dark_mode_default' => ['system', 'light'],
    ];

    public function up(): void
    {
        $this->swap(0, 1);
    }

    public function down(): void
    {
        $this->swap(1, 0);
    }

    private function swap(int $from, int $to): void
    {
        foreach (self::DEFAULTS as $key => $values) {
            $current = DB::table('setting_definitions')->where('key', $key)->value('default_value');
            if ($current !== null && json_decode((string) $current, true) === $values[$from]) {
                DB::table('setting_definitions')->where('key', $key)->update(['default_value' => json_encode($values[$to])]);
            }
        }
        resolve(SettingStore::class)->flushDefinitions();
    }
};
