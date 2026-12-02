<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Groups (spec 04 §3): static groups hold explicit members; dynamic groups store a named audience rule
| and are evaluated at use time. Members are polymorphic so contacts can join later.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('description', 500)->nullable();
            $t->string('type', 20);
            $t->string('entity_scope', 20);
            $t->string('rule', 60)->nullable();
            $t->string('color', 7)->nullable();
            $t->unsignedInteger('member_count_cached')->default(0);
            $t->json('remote_sync')->nullable();
            $t->boolean('is_archived')->default(false);
            $t->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'is_archived', 'name']);
        });

        Schema::create('group_members', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $t->string('member_type', 30);
            $t->ulid('member_id');
            $t->foreignUlid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('source', 30);
            $t->timestamp('added_at');
            $t->unique(['group_id', 'member_type', 'member_id']);
            $t->index(['tenant_id', 'member_type', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_members');
        Schema::dropIfExists('groups');
    }
};
