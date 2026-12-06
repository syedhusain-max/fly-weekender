<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('airports', function (Blueprint $table) {
            $table->decimal('lat', 8, 4)->nullable();
            $table->decimal('lon', 8, 4)->nullable();
            $table->string('airport_type', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('airports', function (Blueprint $table) {
            $table->dropColumn(['lat', 'lon', 'airport_type']);
        });
    }
};
