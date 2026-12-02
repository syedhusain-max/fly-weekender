<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visa_rules', function (Blueprint $table) {
            $table->id();
            $table->string('passport_country', 2)->index();
            $table->string('destination_country', 2)->index();
            $table->string('destination_iata', 3)->index();
            $table->string('status', 32)->index();
            $table->unsignedSmallInteger('max_stay_days')->nullable();
            $table->string('notes')->nullable();
            $table->string('source_url');
            $table->date('verified_at');
            $table->timestamps();

            $table->unique(['passport_country', 'destination_country']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visa_rules');
    }
};

