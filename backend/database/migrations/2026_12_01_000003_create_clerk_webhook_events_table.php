<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Store Clerk webhook deliveries for idempotency, retry, and audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('clerk_webhook_events')) {
            Schema::create('clerk_webhook_events', function (Blueprint $table): void {
                $table->id();
                $table->string('svix_id', 191)->unique();
                $table->string('type', 191);
                $table->string('clerk_user_id', 191)->nullable()->index();
                $table->timestamp('event_timestamp')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->string('status', 32)->default('received');
                $table->string('reason', 191)->nullable();
                $table->json('payload')->nullable();
                $table->timestamps();

                $table->index(['clerk_user_id', 'event_timestamp']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clerk_webhook_events');
    }
};
