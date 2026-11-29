<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (! Schema::hasColumn('projects', 'location')) {
                $table->string('location')->nullable()->after('description');
            }
            if (! Schema::hasColumn('projects', 'isFeatured')) {
                $table->boolean('isFeatured')->default(false)->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (Schema::hasColumn('projects', 'isFeatured')) {
                $table->dropColumn('isFeatured');
            }
            if (Schema::hasColumn('projects', 'location')) {
                $table->dropColumn('location');
            }
        });
    }
};
