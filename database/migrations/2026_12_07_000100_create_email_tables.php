<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Email channel (spec 07 §2, §4): sending domains, sender identities and per-message email details. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_domains', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('domain', 191);
            $t->foreignUlid('provider_id')->nullable()->constrained('channel_providers')->nullOnDelete();
            $t->string('spf_status', 20)->default('unknown');
            $t->string('dkim_status', 20)->default('unknown');
            $t->string('dmarc_status', 20)->default('unknown');
            $t->string('return_path_status', 20)->default('unknown');
            $t->string('mx_status', 20)->default('unknown');
            $t->json('verification_records')->nullable();
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'domain']);
        });

        Schema::create('email_identities', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('domain_id')->constrained('email_domains')->cascadeOnDelete();
            $t->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('from_name', 120);
            $t->string('from_email', 191);
            $t->string('reply_to', 191)->nullable();
            $t->json('categories_allowed')->nullable();
            $t->boolean('is_default')->default(false);
            $t->text('signature_html')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'from_email']);
            $t->index(['tenant_id', 'is_default']);
        });

        Schema::create('email_message_details', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('message_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignUlid('identity_id')->nullable()->constrained('email_identities')->nullOnDelete();
            $t->string('from_email', 191);
            $t->string('from_name', 120)->nullable();
            $t->text('to');
            $t->json('cc')->nullable();
            $t->json('bcc')->nullable();
            $t->string('reply_to', 191)->nullable();
            $t->string('subject', 255);
            $t->string('preheader', 255)->nullable();
            $t->string('html_path', 255)->nullable();
            $t->mediumText('text_body')->nullable();
            $t->string('provider_message_id', 191)->nullable();
            $t->string('smtp_message_id', 191)->nullable();
            $t->unsignedInteger('open_count')->default(0);
            $t->timestamp('first_opened_at')->nullable();
            $t->unsignedInteger('click_count')->default(0);
            $t->timestamp('first_clicked_at')->nullable();
            $t->string('bounce_type', 10)->nullable();
            $t->timestamp('complaint_at')->nullable();
            $t->timestamp('unsubscribed_at')->nullable();
            $t->json('attachments')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'provider_message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_message_details');
        Schema::dropIfExists('email_identities');
        Schema::dropIfExists('email_domains');
    }
};
