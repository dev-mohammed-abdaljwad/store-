<?php

namespace App\Http\Requests\Api\V1\Manufacturing;

use Illuminate\Foundation\Http\FormRequest;

class StoreManufacturingOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_number'           => ['nullable', 'string', 'max:100'],
            'order_date'             => ['required', 'date'],
            'notes'                  => ['nullable', 'string', 'max:1000'],

            // المنتج المُنتج
            'produced_variant_id'    => ['required', 'integer', 'exists:product_variants,id'],
            'produced_quantity'      => ['required', 'numeric', 'min:0.001'],

            // سعر البيع (اختياري - يُعيَّن على الـ variant)
            'sale_price'             => ['nullable', 'numeric', 'min:0'],

            // المصاريف الإضافية
            'additional_costs'       => ['nullable', 'numeric', 'min:0'],
            'additional_costs_notes' => ['nullable', 'string', 'max:500'],

            // مواد الخام
            'items'                  => ['required', 'array', 'min:1'],
            'items.*.variant_id'     => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity'       => ['required', 'numeric', 'min:0.001'],
            'items.*.unit_cost'      => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_date.required'         => 'يرجى تحديد تاريخ أمر التصنيع.',
            'produced_variant_id.required' => 'يرجى تحديد المنتج النهائي المُنتج.',
            'produced_variant_id.exists'   => 'المنتج النهائي المحدد غير موجود.',
            'produced_quantity.required'   => 'يرجى إدخال الكمية المُنتجة.',
            'produced_quantity.min'        => 'يجب أن تكون الكمية المُنتجة أكبر من صفر.',
            'items.required'               => 'يرجى إضافة مادة خام واحدة على الأقل.',
            'items.min'                    => 'يرجى إضافة مادة خام واحدة على الأقل.',
            'items.*.variant_id.required'  => 'يرجى تحديد المادة الخام.',
            'items.*.variant_id.exists'    => 'إحدى المواد الخام غير موجودة.',
            'items.*.quantity.required'    => 'يرجى إدخال الكمية المستهلكة.',
            'items.*.quantity.min'         => 'يجب أن تكون الكمية أكبر من صفر.',
            'items.*.unit_cost.required'   => 'يرجى إدخال سعر وحدة المادة الخام.',
            'items.*.unit_cost.min'        => 'يجب أن يكون سعر الوحدة صفراً أو أكثر.',
        ];
    }
}
