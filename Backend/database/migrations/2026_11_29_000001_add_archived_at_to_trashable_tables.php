<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables that feed the admin trash and can be moved into the archives.
     *
     * @var array<int, string>
     */
    protected array $tables = [
        'bookings',
        'borrow_requests',
        'inventories',
        'inventory_categories',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->timestamp('archived_at')->nullable()->after('deleted_at');
                $blueprint->index('archived_at');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropIndex(['archived_at']);
                $blueprint->dropColumn('archived_at');
            });
        }
    }
};
