<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Human labels for code-registered permissions (platform data, translatable, editable).
        Schema::create('permission_labels', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('permission_name')->unique();
            $table->string('group', 60)->index();
            $table->json('label');
            $table->json('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_customised')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_labels');
    }
};
