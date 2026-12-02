<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* When the provider last called our delivery-report and replies URLs: shows whether the URLs are set up. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channel_providers', function (Blueprint $t): void {
            $t->timestamp('last_dlr_at')->nullable();
            $t->timestamp('last_inbound_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('channel_providers', function (Blueprint $t): void {
            $t->dropColumn(['last_dlr_at', 'last_inbound_at']);
        });
    }
};
