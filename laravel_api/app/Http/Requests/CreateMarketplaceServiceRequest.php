<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateMarketplaceServiceRequest extends FormRequest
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
            'serviceId' => ['required_without:service_id', 'integer', 'exists:services,id'],
            'service_id' => ['required_without:serviceId', 'integer', 'exists:services,id'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'lat' => ['required_without:latitude', 'numeric'],
            'latitude' => ['required_without:lat', 'numeric'],
            'lon' => ['required_without:longitude', 'numeric'],
            'longitude' => ['required_without:lon', 'numeric'],
            'address' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:80'],
            'region' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'ward' => ['nullable', 'string', 'max:120'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'preferredDate' => ['nullable', 'date', 'after_or_equal:today'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'preferredTime' => ['nullable', 'date_format:H:i'],
            'preferred_time' => ['nullable', 'date_format:H:i'],
            'urgency' => ['nullable', Rule::in(['NORMAL', 'URGENT', 'normal', 'urgent'])],
            'budgetMin' => ['nullable', 'integer', 'min:0'],
            'budget_min' => ['nullable', 'integer', 'min:0'],
            'budgetMax' => ['nullable', 'integer', 'min:0'],
            'budget_max' => ['nullable', 'integer', 'min:0'],
            'radiusKm' => ['nullable', 'numeric', 'min:1'],
            'radius_km' => ['nullable', 'numeric', 'min:1'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf,mp4,mov'],
        ];
    }
}
