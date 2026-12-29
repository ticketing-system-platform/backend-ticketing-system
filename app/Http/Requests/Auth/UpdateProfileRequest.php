<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'genres' => ['sometimes', 'array', 'list', 'max:8'],
            'genres.*' => ['string', 'distinct', Rule::in(['Jazz', 'Blues', 'Orkestra', 'Keroncong', 'Opera', 'Soul', 'Klasik', 'Lainnya'])],
            'reminders_enabled' => ['sometimes', 'boolean'],
            'favorites' => ['sometimes', 'array', 'list', 'max:100', Rule::exists('events', 'id')->where('status', 'published')],
            'favorites.*' => ['integer', 'distinct'],
        ];
    }
}
