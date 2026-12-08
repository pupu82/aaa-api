<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('grr_evaluations') && ! Schema::hasTable('aaa_evaluations')) {
            Schema::rename('grr_evaluations', 'aaa_evaluations');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('aaa_evaluations') && ! Schema::hasTable('grr_evaluations')) {
            Schema::rename('aaa_evaluations', 'grr_evaluations');
        }
    }
};
