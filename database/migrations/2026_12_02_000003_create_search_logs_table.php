<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_logs', function (Blueprint $table) {
            $table->id();
            $table->text('raw_query');
            $table->string('parser_used', 64);
            $table->json('ai_parsed_json')->nullable();
            $table->json('validated_json')->nullable();
            $table->unsignedInteger('latency_ms')->default(0);
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->string('provider_used', 64);
            $table->unsignedInteger('results_count')->default(0);
            $table->boolean('had_fallback')->default(false)->index();
            $table->string('error_code', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_logs');
    }
};

