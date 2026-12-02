<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Settings (spec 02 §2). Platform-scope values store scope_id = '' (not NULL) so the
| (definition_key, scope_type, scope_id) unique index holds on MySQL, MariaDB and PostgreSQL.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setting_definitions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('key', 150)->unique();
            $table->string('group', 40);
            $table->string('section', 60)->nullable();
            $table->json('label');
            $table->json('description')->nullable();
            $table->string('type', 30);
            $table->json('options')->nullable();
            $table->json('default_value')->nullable();
            $table->json('scopes_allowed');
            $table->boolean('is_secret')->default(false);
            $table->boolean('is_public')->default(false);
            $table->string('requires_permission', 100)->default('settings.manage');
            $table->string('requires_feature', 100)->nullable();
            $table->json('validation')->nullable();
            $table->json('ui_hint')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['group', 'section', 'sort_order']);
        });

        Schema::create('setting_values', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('definition_key', 150);
            $table->string('scope_type', 10);
            $table->string('scope_id', 26)->default('');
            $table->json('value')->nullable();
            $table->ulid('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['definition_key', 'scope_type', 'scope_id']);
            $table->index(['scope_type', 'scope_id']);
            $table->foreign('definition_key')->references('key')->on('setting_definitions')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('setting_value_history', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('definition_key', 150);
            $table->string('scope_type', 10);
            $table->string('scope_id', 26)->default('');
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->string('changed_by_type', 20)->nullable();
            $table->ulid('changed_by')->nullable();
            $table->timestamp('changed_at');
            $table->string('reason', 500)->nullable();

            $table->index(['definition_key', 'scope_type', 'scope_id', 'changed_at'], 'setting_history_lookup');
            $table->index(['scope_type', 'scope_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setting_value_history');
        Schema::dropIfExists('setting_values');
        Schema::dropIfExists('setting_definitions');
    }
};
