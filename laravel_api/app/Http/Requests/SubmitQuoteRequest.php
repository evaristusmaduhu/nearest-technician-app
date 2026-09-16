<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fundiId' => ['required_without:fundi_id', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['required_without:fundiId', 'integer', 'exists:technicians,id'],
            'laborAmount' => ['nullable', 'integer', 'min:0'],
            'labor_amount' => ['nullable', 'integer', 'min:0'],
            'materialsAmount' => ['nullable', 'integer', 'min:0'],
            'materials_amount' => ['nullable', 'integer', 'min:0'],
            'transportAmount' => ['nullable', 'integer', 'min:0'],
            'transport_amount' => ['nullable', 'integer', 'min:0'],
            'otherAmount' => ['nullable', 'integer', 'min:0'],
            'other_amount' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:3000'],
            'estimatedDuration' => ['nullable', 'string', 'max:120'],
            'estimated_duration' => ['nullable', 'string', 'max:120'],
            'validUntil' => ['nullable', 'date', 'after:now'],
            'valid_until' => ['nullable', 'date', 'after:now'],
        ];
    }
}
