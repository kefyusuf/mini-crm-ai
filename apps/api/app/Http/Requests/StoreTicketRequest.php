<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The API route already requires an authenticated web-session operator.
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'subject' => ['required', 'string', 'min:1', 'max:200'],
            'description' => ['required', 'string', 'min:1', 'max:5000'],
            'status' => ['sometimes', 'required', Rule::in(['open', 'in_progress', 'resolved'])],
            'priority' => ['sometimes', 'required', Rule::in(['low', 'normal', 'high'])],
        ];
    }
}
