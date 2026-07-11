<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales_returns', function (Blueprint $table) {
            $table->date('return_date')->nullable()->after('return_number');
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->date('return_date')->nullable()->after('return_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_returns', function (Blueprint $table) {
            $table->dropColumn('return_date');
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->dropColumn('return_date');
        });
    }
};
