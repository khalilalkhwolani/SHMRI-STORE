<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'message' => ['nullable', 'string', 'max:3000'],
            'website' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'يرجى إدخال الاسم.',
            'phone.required' => 'يرجى إدخال رقم التواصل.',
            'email.email' => 'يرجى إدخال بريد إلكتروني صحيح.',
            'quantity.min' => 'الكمية يجب أن تكون واحدًا على الأقل.',
            'website.prohibited' => 'تعذر إرسال الطلب.',
        ];
    }
}
