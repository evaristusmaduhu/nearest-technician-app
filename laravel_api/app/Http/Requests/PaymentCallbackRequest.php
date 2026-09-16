<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PaymentCallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider' => ['nullable', 'string', 'max:80'],
            'reference' => ['nullable', 'string', 'max:120'],
            'providerTransactionId' => ['nullable', 'string', 'max:255'],
            'provider_transaction_id' => ['nullable', 'string', 'max:255'],
            'eventId' => ['nullable', 'string', 'max:255'],
            'provider_event_id' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', 'max:40'],
        ];
    }
}
