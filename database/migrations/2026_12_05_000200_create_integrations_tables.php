<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Integrations hub (spec 13 §1). Connector types are code, synced to integration_definitions;
| connections, mappings, sync runs, logs and inbound endpoints are tenant data.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_definitions', function (Blueprint $t): void {
            $t->string('key', 60)->primary();
            $t->string('name', 120);
            $t->string('category', 30);
            $t->text('description');
            $t->string('icon', 40);
            $t->string('auth_type', 20);
            $t->json('config_schema');
            $t->json('credentials_schema');
            $t->json('triggers');
            $t->json('actions');
            $t->json('sync_jobs');
            $t->string('docs_url')->nullable();
            $t->boolean('is_beta')->default(false);
            $t->timestamps();
        });

        Schema::create('integration_connections', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('definition_key', 60);
            $t->string('name', 120);
            $t->string('status', 20);
            $t->text('credentials')->nullable();
            $t->json('config')->nullable();
            $t->text('oauth_tokens')->nullable();
            $t->string('webhook_secret', 64);
            $t->timestamp('last_success_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamp('last_error_at')->nullable();
            $t->unsignedInteger('consecutive_failures')->default(0);
            $t->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'definition_key']);
        });

        Schema::create('integration_mappings', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('connection_id')->constrained('integration_connections')->cascadeOnDelete();
            $t->string('direction', 3);
            $t->string('source_path');
            $t->string('target');
            $t->json('transform')->nullable();
            $t->boolean('is_key')->default(false);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->index(['tenant_id', 'connection_id', 'direction'], 'integration_mappings_lookup');
        });

        Schema::create('integration_sync_runs', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('connection_id')->constrained('integration_connections')->cascadeOnDelete();
            $t->string('job_key', 60);
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->string('status', 20);
            $t->json('stats')->nullable();
            $t->text('error')->nullable();
            $t->json('cursor')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'connection_id', 'job_key', 'started_at'], 'integration_runs_lookup');
        });

        Schema::create('integration_logs', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('connection_id')->nullable()->constrained('integration_connections')->cascadeOnDelete();
            $t->string('direction', 3);
            $t->string('method', 10);
            $t->text('url');
            $t->unsignedSmallInteger('status_code')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->json('request')->nullable();
            $t->json('response')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('created_at');
            $t->index(['tenant_id', 'connection_id', 'created_at'], 'integration_logs_lookup');
        });

        Schema::create('integration_links', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('connection_id')->constrained('integration_connections')->cascadeOnDelete();
            $t->string('local_type', 40);
            $t->string('local_id', 26);
            $t->string('remote_id');
            $t->string('remote_version')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['connection_id', 'local_type', 'local_id'], 'integration_links_local');
            $t->index(['tenant_id', 'connection_id', 'remote_id'], 'integration_links_remote');
        });
    }

    public function down(): void
    {
        foreach (['integration_links', 'integration_logs', 'integration_sync_runs', 'integration_mappings', 'integration_connections', 'integration_definitions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
