<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * There is no in-app messaging yet, so buyers and sellers share a social
     * profile link (Facebook, Instagram, ...) to reach each other.
     */
    public function up(): void
    {
        foreach (['artists', 'buyers'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('contactLink', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['artists', 'buyers'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('contactLink');
            });
        }
    }
};
