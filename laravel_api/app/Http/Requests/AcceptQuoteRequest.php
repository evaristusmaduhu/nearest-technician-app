<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AcceptQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customerId' => ['required_without:customer_id', 'integer', 'exists:users,id'],
            'customer_id' => ['required_without:customerId', 'integer', 'exists:users,id'],
        ];
    }
}
