<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // نوع المنتج: منتج نهائي | مادة خام | مستلزمات (عبوات/كراتين/استيكرات)
            $table->enum('product_type', ['finished_product', 'raw_material', 'supply'])
                  ->default('finished_product')
                  ->after('category_id');

            $table->index(['store_id', 'product_type']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'product_type']);
            $table->dropColumn('product_type');
        });
    }
};
