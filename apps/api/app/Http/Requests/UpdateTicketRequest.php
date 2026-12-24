<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'status' => ['sometimes', 'required', Rule::in(['open', 'in_progress', 'resolved'])],
            'priority' => ['sometimes', 'required', Rule::in(['low', 'normal', 'high'])],
            'customer_id' => ['missing'],
            'subject' => ['missing'],
            'description' => ['missing'],
        ];
    }
}
