<?php

namespace App\Http\Requests;

use App\Services\InvoiceProofs;
use Illuminate\Foundation\Http\FormRequest;

class LegacyInvoiceRequest extends FormRequest
{
    public function rules(): array
    {
        $charge = ['nullable', 'integer', 'between:0,100000000'];

        return [
            'tenant_id' => $this->routeIs('landlord.bill.store') ? ['required', 'integer'] : ['sometimes', 'integer'],
            'month' => ['required', 'string', 'max:255'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'currency' => ['sometimes', 'required', 'in:USD,PKR,EUR,GBP'],
            'rent' => ['required', 'integer', 'between:0,100000000'],
            'arrears' => ['nullable', 'integer', 'between:-100000000,100000000'],
            'maintenance' => $charge,
            'electricity' => $charge,
            'water' => $charge,
            'gas' => $charge,
            'internet' => $charge,
            'notes' => ['nullable', 'string', 'max:5000'],
            ...array_fill_keys(InvoiceProofs::UTILITIES, ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048']),
        ];
    }
}
