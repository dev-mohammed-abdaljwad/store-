<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id');
            $table->string('product_name');
            $table->string('variant_name');
            $table->decimal('quantity', 12, 3);   // الكمية المستهلكة من المادة الخام
            $table->decimal('unit_cost', 12, 4);  // سعر الوحدة وقت التصنيع
            $table->decimal('total_cost', 12, 2); // quantity × unit_cost
            $table->timestamps();

            $table->foreign('order_id')->references('id')->on('manufacturing_orders')->onDelete('cascade');
            $table->foreign('variant_id')->references('id')->on('product_variants');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_order_items');
    }
};
