<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add Clerk identity foundation to the users table and create supporting
 * tables. Additive only: existing columns are never dropped or overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (!Schema::hasColumn('users', 'clerk_user_id')) {
                $table->string('clerk_user_id', 191)->nullable()->unique('users_clerk_user_id_unique');
            }
            if (!Schema::hasColumn('users', 'clerk_linked_at')) {
                $table->timestamp('clerk_linked_at')->nullable();
            }
        });

        if (!Schema::hasTable('clerk_identity_links')) {
            Schema::create('clerk_identity_links', function (Blueprint $table): void {
                $table->id();
                $table->string('clerk_user_id', 191);
                $table->string('email', 191)->nullable();
                $table->foreignId('local_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 32); // pending_review|linked|rejected|conflict
                $table->string('reason', 191)->nullable();
                $table->string('idempotency_key', 191)->unique();
                $table->json('metadata')->nullable();
                $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['clerk_user_id', 'status']);
                $table->index(['email', 'status']);
                $table->index(['local_user_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clerk_identity_links');

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'clerk_linked_at')) {
                $table->dropColumn('clerk_linked_at');
            }
            if (Schema::hasColumn('users', 'clerk_user_id')) {
                $table->dropUnique('users_clerk_user_id_unique');
                $table->dropColumn('clerk_user_id');
            }
        });
    }
};
