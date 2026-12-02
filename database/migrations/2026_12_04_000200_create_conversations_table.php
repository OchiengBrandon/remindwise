<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Inbox (spec 08 §1 conversations, §5.5): one conversation per channel address. The thread is every
| message to or from that address, so messages are indexed by address hash.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 10);
            $t->text('address');
            $t->char('address_hash', 64);
            $t->string('party_type', 20)->nullable();
            $t->string('party_id', 26)->nullable();
            $t->string('status', 20);
            $t->foreignUlid('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('last_inbound_at')->nullable();
            $t->unsignedInteger('unread_count')->default(0);
            $t->timestamp('snoozed_until')->nullable();
            $t->json('labels')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'channel', 'address_hash']);
            $t->index(['tenant_id', 'status', 'last_message_at']);
        });

        Schema::table('messages', function (Blueprint $t): void {
            $t->index(['tenant_id', 'channel', 'to_address_hash', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $t): void {
            $t->dropIndex(['tenant_id', 'channel', 'to_address_hash', 'created_at']);
        });
        Schema::dropIfExists('conversations');
    }
};
