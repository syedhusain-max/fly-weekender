<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visa_rules', function (Blueprint $table) {
            $table->decimal('official_fee_amount', 8, 2)->nullable()->after('max_stay_days');
            $table->string('official_fee_currency', 3)->nullable()->after('official_fee_amount');
            $table->string('fee_source_url')->nullable()->after('official_fee_currency');
            $table->date('fee_verified_at')->nullable()->after('fee_source_url');
        });
    }

    public function down(): void
    {
        Schema::table('visa_rules', function (Blueprint $table) {
            $table->dropColumn([
                'official_fee_amount',
                'official_fee_currency',
                'fee_source_url',
                'fee_verified_at',
            ]);
        });
    }
};
