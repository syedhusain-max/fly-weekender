<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_clicks', function (Blueprint $table) {
            $table->id();
            $table->uuid('click_id')->unique();
            $table->foreignId('search_log_id')->nullable()->constrained('search_logs')->nullOnDelete();
            $table->string('partner', 64);
            $table->string('vertical', 32)->index();
            $table->string('origin_iata', 3)->nullable();
            $table->string('destination_iata', 3)->nullable();
            $table->text('target_url');
            $table->string('marker', 64);
            $table->string('sub_id', 128);
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('clicked_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_clicks');
    }
};

