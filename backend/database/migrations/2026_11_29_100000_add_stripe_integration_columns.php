<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stripe customer per agency (created lazily on first billing issue).
        Schema::table('agencies', function (Blueprint $table) {
            $table->string('stripe_customer_id', 100)->nullable()->unique();
        });

        // Stripe product per subscription plan (price derived from the plan).
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->string('stripe_product_id', 100)->nullable()->unique();
        });

        // Stripe invoice id per billing invoice (standalone invoicing, issued
        // from the platform via the Invoicing API).
        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->string('stripe_invoice_id', 160)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->dropUnique(['stripe_invoice_id']);
            $table->dropColumn('stripe_invoice_id');
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropUnique(['stripe_product_id']);
            $table->dropColumn('stripe_product_id');
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->dropUnique(['stripe_customer_id']);
            $table->dropColumn('stripe_customer_id');
        });
    }
};
