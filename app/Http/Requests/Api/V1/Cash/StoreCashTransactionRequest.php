<?php

namespace App\Http\Requests\Api\V1\Cash;

use Illuminate\Foundation\Http\FormRequest;

class StoreCashTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type'             => ['required', 'string', 'in:in,out'],
            'amount'           => ['required', 'numeric', 'gt:0'],
            'description'      => ['required', 'string', 'max:500'],
            'transaction_date' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required'        => 'يرجى تحديد نوع الحركة (إيداع أو سحب/مصروف).',
            'type.in'              => 'نوع الحركة غير صحيح (يجب أن يكون in أو out).',
            'amount.required'      => 'يرجى إدخال المبلغ.',
            'amount.numeric'       => 'يجب أن يكون المبلغ رقمًا.',
            'amount.gt'            => 'يجب أن يكون المبلغ أكبر من صفر.',
            'description.required' => 'يرجى إدخال البيان أو تفاصيل المصروف / الإيداع.',
            'description.max'      => 'يجب ألا يتجاوز البيان 500 حرف.',
            'transaction_date.date' => 'تاريخ الحركة غير صحيح.',
        ];
    }
}
