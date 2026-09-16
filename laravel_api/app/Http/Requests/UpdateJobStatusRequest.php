<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in([
                'FUNDI_ON_THE_WAY',
                'ON_THE_WAY',
                'ARRIVED',
                'IN_PROGRESS',
                'AWAITING_COMPLETION_CONFIRMATION',
                'COMPLETED',
                'CANCELLED',
                'DISPUTED',
            ])],
            'actorRole' => ['required_without:actor_role', Rule::in(['fundi', 'customer', 'admin'])],
            'actor_role' => ['required_without:actorRole', Rule::in(['fundi', 'customer', 'admin'])],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
            'customerId' => ['nullable', 'integer', 'exists:users,id'],
            'customer_id' => ['nullable', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
