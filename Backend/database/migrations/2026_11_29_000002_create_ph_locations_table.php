<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ph_locations', function (Blueprint $table) {
            $table->id();
            $table->string('psgc_id', 10)->unique();
            $table->string('name');
            $table->string('type', 32);
            $table->string('parent_psgc_id', 10)->nullable()->index();
            $table->string('region_psgc_id', 10)->nullable()->index();
            $table->string('province_psgc_id', 10)->nullable()->index();
            $table->string('city_psgc_id', 10)->nullable()->index();
            $table->string('postal_code', 10)->nullable();
            $table->timestamps();

            $table->index(['type', 'name']);
            $table->index(['region_psgc_id', 'type']);
            $table->index(['province_psgc_id', 'type']);
            $table->index(['city_psgc_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ph_locations');
    }
};
