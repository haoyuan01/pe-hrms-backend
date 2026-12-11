<?php

namespace App\Http\Requests;

use App\Models\LeaveEntitlement;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LeaveEntitlementUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $this->merge(['uuid' => $this->route('uuid')]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $entitlement = LeaveEntitlement::with('leavePolicy')
            ->where('uuid', $this->input('uuid'))->active()->firstOrFail();
        $minimumBalance = -max(0, (float) ($entitlement->leavePolicy?->allowed_negative_days ?? 0));

        return [
            'uuid' => ['required', 'string', 'uuid'],
            'used_days' => ['required', 'numeric', 'min:0'],
            'balance_days' => ['required', 'numeric', 'min:' . $minimumBalance],

            // 'available_at' => ['required', 'date'],
            // 'expired_at' => ['required', 'date'],
        ];
    }
}
