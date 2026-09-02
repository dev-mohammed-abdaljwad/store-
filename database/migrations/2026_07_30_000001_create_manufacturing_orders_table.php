<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('order_number')->nullable();
            $table->date('order_date');
            $table->text('notes')->nullable();
            $table->string('status')->default('confirmed'); // confirmed | cancelled

            // المنتج النهائي المُنتج
            $table->unsignedBigInteger('produced_product_id');
            $table->unsignedBigInteger('produced_variant_id');
            $table->string('produced_product_name');
            $table->string('produced_variant_name');
            $table->decimal('produced_quantity', 12, 3);

            // التكاليف
            $table->decimal('materials_cost', 12, 2)->default(0);        // إجمالي تكلفة المواد الخام
            $table->decimal('additional_costs', 12, 2)->default(0);      // مصاريف إضافية (عمالة، كهرباء...)
            $table->string('additional_costs_notes')->nullable();         // وصف المصاريف الإضافية
            $table->decimal('production_cost', 12, 2)->default(0);       // إجمالي التكلفة = مواد + مصاريف
            $table->decimal('unit_cost', 12, 4)->default(0);             // تكلفة الوحدة = production_cost / produced_qty
            $table->decimal('sale_price', 12, 2)->nullable();            // سعر البيع الذي يحدده المستخدم

            // الإلغاء
            $table->string('cancel_reason')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
            $table->foreign('produced_variant_id')->references('id')->on('product_variants');
            $table->foreign('created_by')->references('id')->on('users');

            $table->index(['store_id', 'order_date']);
            $table->index(['store_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_orders');
    }
};
