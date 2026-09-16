<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadRequestAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'uploadedByRole' => ['required_without:uploaded_by_role', Rule::in(['customer', 'fundi'])],
            'uploaded_by_role' => ['required_without:uploadedByRole', Rule::in(['customer', 'fundi'])],
            'userId' => ['nullable', 'integer', 'exists:users,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
            'attachments' => ['required', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf,mp4,mov'],
        ];
    }
}
