<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Records (spec 04 §1), scheduling (spec 05 §1), orders, channel providers (spec 06 §2), templates and
| outbox (spec 08 §1–2), reminder rules and recurring schedules (spec 09). Lists, stages and wording
| live in settings; PII columns are encrypted with blind-index hashes for lookup.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_sequences', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('entity_key', 40);
            $t->string('period', 10)->default('');
            $t->unsignedInteger('next_value')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'entity_key', 'period']);
        });

        Schema::create('people', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('number', 40);
            $t->string('title', 20)->nullable();
            $t->string('first_name', 100);
            $t->string('middle_name', 100)->nullable();
            $t->string('last_name', 100)->nullable();
            $t->string('display_name', 255);
            $t->string('gender', 20)->nullable();
            $t->date('date_of_birth')->nullable();
            $t->text('phone_primary')->nullable();
            $t->char('phone_primary_hash', 64)->nullable();
            $t->text('email')->nullable();
            $t->char('email_hash', 64)->nullable();
            $t->text('national_id')->nullable();
            $t->char('national_id_hash', 64)->nullable();
            $t->string('preferred_language', 5)->nullable();
            $t->string('address_line')->nullable();
            $t->string('town', 100)->nullable();
            $t->string('source', 30)->default('walk_in');
            $t->string('status', 20)->default('active');
            $t->timestamp('last_visit_at')->nullable();
            $t->timestamp('next_appointment_at')->nullable();
            $t->date('recall_due_at')->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->unsignedInteger('lifetime_visits')->default(0);
            $t->unsignedInteger('no_show_count')->default(0);
            $t->json('attributes')->nullable();
            $t->text('notes')->nullable();
            $t->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['tenant_id', 'number']);
            $t->index(['tenant_id', 'phone_primary_hash']);
            $t->index(['tenant_id', 'display_name']);
            $t->index(['tenant_id', 'recall_due_at']);
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('consents', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('person_id')->constrained('people')->cascadeOnDelete();
            $t->string('channel', 10);
            $t->string('category', 20);
            $t->string('status', 10);
            $t->string('source', 20);
            $t->json('evidence')->nullable();
            $t->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('recorded_at');
            $t->index(['tenant_id', 'person_id', 'channel', 'category', 'recorded_at'], 'consents_latest');
        });

        Schema::create('appointment_types', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('key', 60);
            $t->json('name');
            $t->unsignedSmallInteger('duration_minutes')->default(30);
            $t->string('color', 7);
            $t->json('prep_instructions')->nullable();
            $t->string('recall_interval', 10)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->unique(['tenant_id', 'key']);
        });

        Schema::create('appointments', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignUlid('person_id')->constrained('people')->cascadeOnDelete();
            $t->foreignUlid('appointment_type_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignUlid('primary_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('status', 30);
            $t->string('confirmation_status', 20)->default('pending');
            $t->string('source', 20)->default('staff');
            $t->foreignUlid('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->ulid('rescheduled_from_id')->nullable();
            $t->string('cancellation_reason', 60)->nullable();
            $t->text('notes')->nullable();
            $t->timestamp('checked_in_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('no_show_marked_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['tenant_id', 'starts_at']);
            $t->index(['tenant_id', 'person_id', 'starts_at']);
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('visits', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignUlid('person_id')->constrained('people')->cascadeOnDelete();
            $t->foreignUlid('appointment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('visit_type_key', 60)->nullable();
            $t->timestamp('visited_at');
            $t->foreignUlid('primary_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('outcome_key', 60)->nullable();
            $t->string('recall_interval', 10)->nullable();
            $t->date('recall_due_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'person_id', 'visited_at']);
        });

        Schema::create('orders', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignUlid('person_id')->constrained('people')->cascadeOnDelete();
            $t->string('number', 40);
            $t->string('stage', 40);
            $t->json('attributes')->nullable();
            $t->date('promised_date')->nullable();
            $t->unsignedBigInteger('total_minor')->default(0);
            $t->unsignedBigInteger('paid_minor')->default(0);
            $t->string('currency', 3);
            $t->text('notes')->nullable();
            $t->timestamp('stage_changed_at')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('collected_at')->nullable();
            $t->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['tenant_id', 'number']);
            $t->index(['tenant_id', 'stage']);
        });

        Schema::create('channel_providers', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('channel', 10);
            $t->string('driver_key', 40);
            $t->string('name', 100);
            $t->text('credentials')->nullable();
            $t->json('config')->nullable();
            $t->string('default_sender_id', 20)->nullable();
            $t->string('dlr_secret', 64);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_default')->default(false);
            $t->string('health_status', 20)->default('healthy');
            $t->timestamp('health_checked_at')->nullable();
            $t->json('last_balance')->nullable();
            $t->timestamp('last_balance_at')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'channel', 'is_default']);
        });

        Schema::create('sms_templates', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('key', 60);
            $t->string('language', 5);
            $t->string('name', 120);
            $t->string('category', 20);
            $t->text('body');
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'key', 'language']);
        });

        Schema::create('messages', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('channel', 10);
            $t->string('direction', 10)->default('outbound');
            $t->string('idempotency_key', 191);
            $t->string('recipient_type', 20)->default('raw');
            $t->string('recipient_id', 26)->nullable();
            $t->text('to_address');
            $t->char('to_address_hash', 64);
            $t->string('category', 20);
            $t->string('source_type', 30);
            $t->string('source_id', 26)->nullable();
            $t->string('subject_type', 30)->nullable();
            $t->string('subject_id', 26)->nullable();
            $t->string('template_key', 60)->nullable();
            $t->text('body_rendered');
            $t->string('encoding', 5)->nullable();
            $t->unsignedTinyInteger('segments')->default(1);
            $t->foreignUlid('provider_id')->nullable()->constrained('channel_providers')->nullOnDelete();
            $t->string('sender_id', 20)->nullable();
            $t->string('status', 20);
            $t->string('skip_reason', 40)->nullable();
            $t->timestamp('scheduled_for');
            $t->timestamp('deferred_from')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('last_error_code', 40)->nullable();
            $t->string('last_error_message', 500)->nullable();
            $t->string('provider_message_id', 100)->nullable();
            $t->string('provider_status_raw', 100)->nullable();
            $t->string('batch_id', 26)->nullable();
            $t->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['tenant_id', 'idempotency_key']);
            $t->index(['status', 'scheduled_for']);
            $t->index(['tenant_id', 'created_at']);
            $t->index(['tenant_id', 'subject_type', 'subject_id', 'status']);
            $t->index(['tenant_id', 'recipient_type', 'recipient_id']);
            $t->index('provider_message_id');
        });

        Schema::create('message_events', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('message_id')->constrained()->cascadeOnDelete();
            $t->string('type', 30);
            $t->timestamp('at');
            $t->json('data')->nullable();
            $t->index(['message_id', 'at']);
        });

        Schema::create('reminder_rules', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('trigger', 40);
            $t->integer('offset_minutes')->default(0);
            $t->string('send_time', 5)->nullable();
            $t->string('template_key', 60);
            $t->string('category', 20);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->index(['tenant_id', 'trigger', 'is_active']);
        });

        Schema::create('recurring_schedules', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('rrule', 255);
            $t->string('send_time', 5);
            $t->string('audience', 40);
            $t->string('template_key', 60);
            $t->string('category', 20);
            $t->timestamp('next_run_at')->nullable();
            $t->timestamp('last_run_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['is_active', 'next_run_at']);
        });
    }

    public function down(): void
    {
        foreach (['recurring_schedules', 'reminder_rules', 'message_events', 'messages', 'sms_templates', 'channel_providers', 'orders', 'visits', 'appointments', 'appointment_types', 'consents', 'people', 'number_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
