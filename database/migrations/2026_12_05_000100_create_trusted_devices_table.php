<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_devices', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->char('user_agent_hash', 64);
            $table->string('label', 120);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'revoked_at']);
        });

        // Trust is now opt-in per browser and shorter: bring an already-seeded definition in line.
        DB::table('setting_definitions')->where('key', 'security.sms_code.trust_days')->update([
            'default_value' => json_encode(7),
            'options' => json_encode(['min' => 0, 'max' => 30]),
            'label' => json_encode(['en' => 'Let staff trust a browser for (days, 0 = ask at every sign-in)', 'sw' => 'Ruhusu kuamini kivinjari kwa (siku, 0 = uliza kila mara)']),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');
    }
};
