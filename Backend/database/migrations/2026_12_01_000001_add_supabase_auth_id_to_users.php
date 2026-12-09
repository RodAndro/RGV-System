<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'supabase_auth_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->uuid('supabase_auth_id')->nullable();
            });
        }

        if (! Schema::hasIndex('users', ['supabase_auth_id'], 'unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('supabase_auth_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('users', ['supabase_auth_id'], 'unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['supabase_auth_id']);
            });
        }

        if (Schema::hasColumn('users', 'supabase_auth_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('supabase_auth_id');
            });
        }
    }
};
