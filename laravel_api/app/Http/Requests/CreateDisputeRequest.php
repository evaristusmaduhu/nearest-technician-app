<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateDisputeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'serviceRequestId' => ['required_without:service_request_id', 'integer', 'exists:service_requests,id'],
            'service_request_id' => ['required_without:serviceRequestId', 'integer', 'exists:service_requests,id'],
            'openedBy' => ['required_without:opened_by', 'integer', 'exists:users,id'],
            'opened_by' => ['required_without:openedBy', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
