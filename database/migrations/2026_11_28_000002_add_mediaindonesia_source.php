<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE scrape_targets MODIFY source ENUM('detik','kumparan','merdeka','mediaindonesia') NOT NULL");
            DB::statement("ALTER TABLE news MODIFY source ENUM('detik','kumparan','merdeka','mediaindonesia') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE scrape_targets MODIFY source VARCHAR(30) NOT NULL");
            DB::statement("ALTER TABLE news MODIFY source VARCHAR(30) NOT NULL");
        }
    }
};
