<?php

namespace App\Http\Requests\Api\V1\Cash;

use Illuminate\Foundation\Http\FormRequest;

class ListCashTransactionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type'      => ['nullable', 'string', 'in:in,out'],
            'search'    => ['nullable', 'string', 'max:255'],
            'from_date' => ['nullable', 'date'],
            'to_date'   => ['nullable', 'date', 'after_or_equal:from_date'],
            'page'      => ['nullable', 'integer', 'min:1'],
            'per_page'  => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in'                 => 'نوع الحركة غير صحيح (يجب أن يكون in أو out).',
            'from_date.date'          => 'تاريخ البداية غير صحيح.',
            'to_date.date'            => 'تاريخ النهاية غير صحيح.',
            'to_date.after_or_equal'  => 'تاريخ النهاية يجب أن يكون مساوياً أو بعد تاريخ البداية.',
        ];
    }
}
