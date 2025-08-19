<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_ceilings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('external_id')->index();          // Keycloak sub
            $table->string('agency_id')->nullable()->index();
            $table->char('currency', 3)->default('XAF');

            $table->decimal('daily_limit',   15, 2)->default(0);
            $table->decimal('weekly_limit',  15, 2)->default(0);
            $table->decimal('monthly_limit', 15, 2)->default(0);

            $table->timestamp('effective_from')->index();  // version effective

            // Audit
            $table->string('created_by')->nullable();
            $table->string('created_via')->nullable();     // backoffice|system

            $table->timestamps();

            $table->index(['external_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_ceilings');
    }
};
