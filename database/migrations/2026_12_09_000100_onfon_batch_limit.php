<?php

declare(strict_types=1);

use App\Domain\Messaging\Drivers\OnfonDriver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Onfon accounts refuse requests with more than 20 numbers ("Max Number of Messages under
 * message_parameters is set to 20"). Existing Onfon providers saved with a bigger batch size get the
 * driver's default and the pattern that lets the batch size follow the account's limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        $defaults = resolve(OnfonDriver::class)->defaultConfig();

        DB::table('channel_providers')->where('driver_key', 'onfon')->orderBy('id')->each(function (object $row) use ($defaults): void {
            $config = json_decode((string) ($row->config ?? '[]'), true);
            $config = is_array($config) ? $config : [];
            if ((int) ($config['batch_size'] ?? PHP_INT_MAX) > (int) $defaults['batch_size']) {
                $config['batch_size'] = $defaults['batch_size'];
            }
            $config['batch_limit_pattern'] ??= $defaults['batch_limit_pattern'];

            DB::table('channel_providers')->where('id', $row->id)->update(['config' => json_encode($config)]);
        });
    }
};
