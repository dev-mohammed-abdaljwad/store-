<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_bom_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');

            // المنتج النهائي
            $table->unsignedBigInteger('variant_id'); // variant المنتج النهائي

            // المادة الخام
            $table->unsignedBigInteger('raw_variant_id');
            $table->string('raw_product_name');
            $table->string('raw_variant_name');
            $table->decimal('quantity', 12, 3); // الكمية المطلوبة لإنتاج وحدة واحدة

            $table->timestamps();

            $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
            $table->foreign('variant_id')->references('id')->on('product_variants')->onDelete('cascade');
            $table->foreign('raw_variant_id')->references('id')->on('product_variants')->onDelete('cascade');

            // منع تكرار نفس المادة الخام في نفس الوصفة
            $table->unique(['variant_id', 'raw_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_bom_items');
    }
};
