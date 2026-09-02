<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            // عدد الوحدات في الوحدة الكبيرة — مثال: كرتون = 24 علبة، رزمة = 100 استيكر
            // NULL يعني لا ينطبق (منتج نهائي) | 1 يعني كل وحدة مستقلة
            $table->decimal('units_per_pack', 10, 3)
                  ->nullable()
                  ->default(null)
                  ->after('purchase_price')
                  ->comment('عدد الوحدات داخل الرزمة/الكرتون — للمستلزمات فقط');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('units_per_pack');
        });
    }
};
