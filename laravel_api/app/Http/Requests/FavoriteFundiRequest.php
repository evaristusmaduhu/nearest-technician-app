<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FavoriteFundiRequest extends FormRequest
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
            'fundiId' => ['required_without:fundi_id', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['required_without:fundiId', 'integer', 'exists:technicians,id'],
        ];
    }
}
