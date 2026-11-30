<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('first_name', 100)->nullable()->after('reference_number');
            $table->string('middle_initial', 10)->nullable()->after('first_name');
            $table->string('surname', 100)->nullable()->after('middle_initial');

            $table->string('street_address', 255)->nullable()->after('address');
            $table->string('street_address_line2', 255)->nullable()->after('street_address');
            $table->string('barangay', 150)->nullable()->after('street_address_line2');
            $table->string('city_municipality', 150)->nullable()->after('barangay');
            $table->string('province', 150)->nullable()->after('city_municipality');
            $table->string('region', 150)->nullable()->after('province');
            $table->string('postal_code', 10)->nullable()->after('region');

            $table->string('region_code', 10)->nullable()->index()->after('postal_code');
            $table->string('province_code', 10)->nullable()->index()->after('region_code');
            $table->string('city_municipality_code', 10)->nullable()->index()->after('province_code');
            $table->string('barangay_code', 10)->nullable()->index()->after('city_municipality_code');

            $table->index('first_name');
            $table->index('surname');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['first_name']);
            $table->dropIndex(['surname']);
            $table->dropIndex(['region_code']);
            $table->dropIndex(['province_code']);
            $table->dropIndex(['city_municipality_code']);
            $table->dropIndex(['barangay_code']);

            $table->dropColumn([
                'first_name',
                'middle_initial',
                'surname',
                'street_address',
                'street_address_line2',
                'barangay',
                'city_municipality',
                'province',
                'region',
                'postal_code',
                'region_code',
                'province_code',
                'city_municipality_code',
                'barangay_code',
            ]);
        });
    }
};
