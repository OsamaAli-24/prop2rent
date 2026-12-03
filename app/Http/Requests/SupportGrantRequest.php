<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SupportGrantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_super_admin;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:1000']];
    }
}
