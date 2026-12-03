<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agency storage quota + atomic reservations.
 *
 * No destructive SQL. Existing file tables already track logical `size_bytes`.
 * `documents` / `document_versions` / `media_files` remain the source of actual
 * stored metadata. `agency_storage_quotas` stores only admin overrides; absent
 * row = 2GB default. `agency_storage_reservations` serializes concurrent uploads.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('agency_storage_quotas')) {
            Schema::create('agency_storage_quotas', function (Blueprint $table) {
                $table->string('agency_id', 64)->primary();
                // null => fall back to plan/default; 0 => no storage; NOT unlimited.
                $table->unsignedBigInteger('limit_bytes')->nullable();
                // explicit super-admin unlimited override; never default.
                $table->boolean('is_unlimited')->default(false);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->foreign('agency_id')->references('id')->on('agencies')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('agency_storage_reservations')) {
            Schema::create('agency_storage_reservations', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('agency_id', 64)->index();
                $table->string('token', 128);
                $table->unsignedBigInteger('bytes');
                $table->string('category', 32)->default('document');
                $table->string('status', 20)->default('active');
                $table->string('source', 64)->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('released_at')->nullable();
                $table->timestamp('committed_at')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->unique('token');
                $table->index(['agency_id', 'status', 'expires_at']);
                $table->index(['agency_id', 'status']);
                $table->foreign('agency_id')->references('id')->on('agencies')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive; no DROP. Rollback would require an
        // explicitly authorized, backed-up separate recovery procedure.
    }
};
