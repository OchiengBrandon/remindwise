<?php

declare(strict_types=1);

use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Enums\SettingScope;
use App\Domain\Settings\Support\Scope;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| The owner asked for the SMS code at every sign-in: trusting a browser is now off by default,
| earlier per-workspace overrides are removed and every trusted browser is revoked.
*/
return new class extends Migration
{
    private const string KEY = 'security.sms_code.trust_days';

    public function up(): void
    {
        DB::table('setting_definitions')->where('key', self::KEY)->update(['default_value' => json_encode(0)]);

        $store = resolve(SettingStore::class);
        foreach (DB::table('setting_values')->where('definition_key', self::KEY)->get(['scope_type', 'scope_id']) as $row) {
            $store->forget(self::KEY, new Scope(SettingScope::from((string) $row->scope_type), $row->scope_id !== null ? (string) $row->scope_id : null));
        }
        $store->flushDefinitions();

        DB::table('trusted_devices')->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function down(): void
    {
        DB::table('setting_definitions')->where('key', self::KEY)->update(['default_value' => json_encode(7)]);
    }
};
