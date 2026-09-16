<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'senderRole' => ['required_without:sender_role', Rule::in(['customer', 'fundi'])],
            'sender_role' => ['required_without:senderRole', Rule::in(['customer', 'fundi'])],
            'userId' => ['nullable', 'integer', 'exists:users,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
            'type' => ['nullable', Rule::in(['text', 'image', 'location', 'system'])],
            'body' => ['required_if:type,text', 'nullable', 'string', 'max:5000'],
            'data' => ['nullable', 'array'],
        ];
    }
}
