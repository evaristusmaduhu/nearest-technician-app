<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InitiatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'userId' => ['required_without:user_id', 'integer', 'exists:users,id'],
            'user_id' => ['required_without:userId', 'integer', 'exists:users,id'],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
            'provider' => ['nullable', 'string', 'max:80'],
            'idempotencyKey' => ['nullable', 'string', 'min:8', 'max:120'],
            'idempotency_key' => ['nullable', 'string', 'min:8', 'max:120'],
            'purpose' => ['required', 'string', Rule::in(['SERVICE_PAYMENT', 'SUBSCRIPTION', 'LEAD_PACKAGE', 'PROMOTION', 'VERIFICATION_FEE'])],
            'payableType' => ['nullable', 'string', 'max:120'],
            'payable_type' => ['nullable', 'string', 'max:120'],
            'payableId' => ['nullable', 'integer'],
            'payable_id' => ['nullable', 'integer'],
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['nullable', 'string', 'size:3'],
            'phoneNumber' => ['nullable', 'string', 'max:80'],
            'phone_number' => ['nullable', 'string', 'max:80'],
            'payerPhone' => ['nullable', 'string', 'max:80'],
            'payer_phone' => ['nullable', 'string', 'max:80'],
            'paymentMethod' => ['nullable', 'string', Rule::in(['CARD', 'MOBILE_MONEY'])],
            'network' => ['nullable', 'string', Rule::in(['VODAFONE', 'AIRTEL', 'TIGO', 'HALOPESA'])],
            'customerEmail' => ['nullable', 'email', 'max:254'],
            'customerName' => ['nullable', 'string', 'max:160'],
        ];
    }
}
