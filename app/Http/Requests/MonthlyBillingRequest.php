<?php

namespace App\Http\Requests;

use App\Models\Building;
use App\Services\MonthlyBilling;
use App\Services\WorkspaceAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class MonthlyBillingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $building = $this->route('building');

        return $building instanceof Building && app(WorkspaceAccess::class)->manages($this, $building);
    }

    public function rules(): array
    {
        $money = ['required', 'integer', 'min:0', 'max:100000000'];
        $charges = MonthlyBilling::CHARGES;
        $draftMoney = $this->routeIs('landlord.billing.save') ? ['nullable', ...array_slice($money, 1)] : $money;

        return match ($this->route()->getName()) {
            'landlord.billing.tenant' => [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users'],
                'phone' => ['nullable', 'string', 'max:20'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ],
            'landlord.billing.units.store', 'landlord.billing.units.update' => [
                'name' => ['required', 'string', 'max:255'],
            ],
            'landlord.billing.invites.store' => ['email' => ['required', 'email', 'max:255']],
            'landlord.billing.invites.revoke' => [],
            'landlord.billing.lease' => [
                'tenant_id' => ['required', 'integer'],
                'floor' => ['required', 'string', 'max:255'],
                'unit' => ['nullable', 'string', 'max:255'],
                'starts_on' => ['required', 'date_format:Y-m-d'],
                'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
                'rent' => $money,
                'due_day' => ['required', 'integer', 'between:1,31'],
            ],
            'landlord.billing.end' => ['ends_on' => ['required', 'date_format:Y-m-d']],
            'landlord.billing.prepare' => ['month' => ['required', 'date_format:Y-m']],
            'landlord.billing.save', 'landlord.billing.publish' => [
                'lift_total' => $draftMoney,
                'rent' => ['required', 'array'],
                'rent.*' => $draftMoney,
                'charges' => ['required', 'array'],
                'charges.*' => ['required', 'array:'.implode(',', $charges)],
                ...array_fill_keys(array_map(fn ($charge) => 'charges.*.'.$charge, array_diff($charges, ['electricity'])), $draftMoney),
                'charges.*.electricity' => ['nullable', 'integer', 'min:0', 'max:100000000'],
                ...$this->readingRules('electricity_readings'),
                ...$this->readingRules('solar_readings'),
            ],
            'landlord.billing.payment' => [
                'amount' => ['required', 'integer', 'min:1', 'max:2000000000'],
                'reference' => ['required', 'string', 'max:255'],
                'proof_version' => ['nullable', 'string', 'size:64'],
            ],
            'landlord.billing.proof.reject' => [
                'reason' => ['required', 'string', 'min:5', 'max:1000'],
                'proof_version' => ['required', 'string', 'size:64'],
            ],
            'landlord.billing.payment.reverse', 'landlord.billing.disputes.resolve' => [
                'reason' => ['required', 'string', 'min:5', 'max:1000'],
            ],
            'landlord.billing.adjust' => [
                'amount' => ['required', 'integer', 'between:-100000000,100000000', 'not_in:0'],
                'reference' => ['required', 'string', 'max:255'],
                'reason' => ['required', 'string', 'min:5', 'max:1000'],
            ],
        };
    }

    private function readingRules(string $input): array
    {
        return [
            $input => ['nullable', 'array'],
            "{$input}.*" => ['nullable', 'array:opening,closing,rate'],
            "{$input}.*.opening" => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:10000000'],
            "{$input}.*.closing" => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:10000000'],
            "{$input}.*.rate" => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000'],
        ];
    }
}
