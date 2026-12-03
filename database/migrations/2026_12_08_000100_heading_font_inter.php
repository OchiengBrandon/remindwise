<?php

declare(strict_types=1);

use App\Domain\Settings\Contracts\SettingStore;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Cleaner headings: sentence case in Inter instead of capitals in Oswald. Only a default that was never
| changed moves; a font a workspace picked itself is stored as a value and stays.
*/
return new class extends Migration
{
    /** key => [old default, new default] */
    private const array DEFAULTS = [
        'branding.heading_font' => ['Oswald', 'Inter'],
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
