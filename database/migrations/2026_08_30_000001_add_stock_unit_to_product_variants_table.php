<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            // وحدة قياس المخزون: لتر / كجم / قطعة / عبوة / متر
            $table->string('stock_unit', 50)
                  ->default('قطعة')
                  ->after('units_per_pack')
                  ->comment('وحدة قياس المخزون — لتر، كجم، قطعة، عبوة، متر');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('stock_unit');
        });
    }
};
