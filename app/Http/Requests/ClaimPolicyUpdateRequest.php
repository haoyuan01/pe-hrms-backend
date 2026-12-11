<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClaimPolicyUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $this->merge(['uuid' => $this->route('uuid')]);
    }

    public function rules(): array
    {
        return [
            'uuid' => ['required', 'string', 'uuid'],
            'manager_rejection_rule' => ['required', 'string', Rule::in(['any_rejected', 'all_rejected'])],
            'manager_rejection_action' => ['required', 'string', Rule::in(['reject_claim', 'send_to_director'])],
            'director_rejection_rule' => ['required', 'string', Rule::in(['any_rejected', 'all_rejected'])],
            'notify_applicant_after_director_review' => ['required', 'boolean'],
            'notify_accountants_after_director_approval' => ['required', 'boolean'],
            'notify_accountants_after_director_rejection' => ['required', 'boolean'],
        ];
    }
}
