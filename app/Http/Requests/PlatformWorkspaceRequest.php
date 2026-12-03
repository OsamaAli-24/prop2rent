<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlatformWorkspaceRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('platform.workspaces.subscription')) {
            $this->errorBag = 'subscription';
        }
    }

    public function authorize(): bool
    {
        return $this->user()->is_super_admin;
    }

    public function rules(): array
    {
        $email = ['required', 'email', 'max:255'];

        return match ($this->route()->getName()) {
            'platform.workspaces.store' => [
                'name' => ['required', 'string', 'max:255'],
                'email' => $email,
                'provisioning_key' => ['required', 'uuid'],
            ],
            'platform.workspaces.invite' => ['email' => $email],
            'platform.workspaces.status' => ['status' => ['required', 'in:active,suspended']],
            'platform.workspaces.subscription' => [
                'subscription' => ['required', 'array:plan,deployment,interval,price,setup_fee,status,renewal_date'],
                'subscription.plan' => ['required', 'string', 'max:100'],
                'subscription.deployment' => ['required', 'in:hosted,on_premises'],
                'subscription.interval' => ['required', 'in:monthly,yearly,one_time'],
                'subscription.price' => ['required', 'integer', 'min:0', 'max:1000000000'],
                'subscription.setup_fee' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
                'subscription.status' => ['required', 'in:trial,active,cancelled'],
                'subscription.renewal_date' => [
                    Rule::requiredIf(fn (): bool => $this->input('subscription.status') === 'trial'
                        || ($this->input('subscription.status') === 'active' && $this->input('subscription.interval') !== 'one_time')),
                    'nullable', 'date_format:Y-m-d',
                ],
            ],
        };
    }

    public function messages(): array
    {
        return [
            'subscription.renewal_date.required' => 'Enter the trial end or recurring renewal date.',
            'subscription.price.integer' => 'Enter the plan price in whole Pakistani rupees.',
            'subscription.setup_fee.integer' => 'Enter the setup fee in whole Pakistani rupees.',
        ];
    }
}
