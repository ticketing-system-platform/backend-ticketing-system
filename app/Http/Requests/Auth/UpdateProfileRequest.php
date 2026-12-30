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
            'name' => [
                'sometimes', 'required', 'string', 'max:100',
                // Nama akun demo dilihat semua pengunjung
                Rule::when($this->user()->isDemo(), [Rule::in([$this->user()->name])]),
            ],
            'genres' => ['sometimes', 'array', 'list', 'max:8'],
            'genres.*' => ['string', 'distinct', Rule::in(['Jazz', 'Blues', 'Orkestra', 'Keroncong', 'Opera', 'Soul', 'Klasik', 'Lainnya'])],
            'reminders_enabled' => ['sometimes', 'boolean'],
            'favorites' => ['sometimes', 'array', 'list', 'max:100', Rule::exists('events', 'id')->where('status', 'published')],
            'favorites.*' => ['integer', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.in' => 'Nama akun demo tidak bisa diubah.'];
    }
}
