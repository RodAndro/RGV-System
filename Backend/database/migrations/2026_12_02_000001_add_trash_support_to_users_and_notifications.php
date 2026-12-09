<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
            $table->timestamp('archived_at')->nullable()->index();
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->softDeletes();
            $table->timestamp('archived_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['archived_at']);
            $table->dropColumn(['deleted_at', 'archived_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['archived_at']);
            $table->dropColumn(['deleted_at', 'archived_at']);
        });
    }
};
