<?php

namespace App\Http\Requests;

use App\Services\GuestOrderAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'guest_name' => ['required', 'string', 'min:2', 'max:120'],
            'guest_phone' => ['required', 'string', 'max:20'],
            'guest_email' => ['nullable', 'email', 'max:190'],
            'guest_city' => ['nullable', 'string', 'max:80'],
            'guest_address' => ['nullable', 'string', 'max:500'],
            'guest_notes' => ['nullable', 'string', 'max:500'],
            'fulfillment_method' => ['required', 'in:pickup,delivery'],
            'shipping_zone' => ['nullable', 'string', 'max:120'],
            'payment_method' => ['required', 'string', 'max:40'],
            'policy_accepted' => ['accepted'],
            'price_change_acknowledged' => ['nullable', 'boolean'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:128'],
            // Client-sent prices/totals are never accepted as input.
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! GuestOrderAccess::isValidSaudiMobile((string) $this->input('guest_phone', ''))) {
                $validator->errors()->add('guest_phone', 'أدخل رقم جوال سعودي صحيح بصيغة 05xxxxxxxx.');
            }
            if ($this->input('fulfillment_method') === 'delivery'
                && trim((string) $this->input('guest_address', '')) === '') {
                $validator->errors()->add('guest_address', 'العنوان مطلوب لطلبات التوصيل.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'policy_accepted.accepted' => 'يجب الموافقة على سياسات المتجر قبل تأكيد الطلب.',
        ];
    }
}
