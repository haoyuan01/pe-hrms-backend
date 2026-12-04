<?php

namespace App\Http\Requests;

use App\Constants\RegexConstants;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LeaveRequestIndexRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'show_all' => ['nullable', 'boolean'],
            'month_year' => ['nullable', 'date_format:m-Y'],
            'name' => ['nullable', 'string', 'regex:' . RegexConstants::DYNAMIC_SEARCH_INJECTION_PROTECTED],
            'status' => ['nullable', 'string', 'in:pending_handover_approved,handover_rejected,pending_manager_approved,manager_rejected,pending_director_approved,director_rejected,director_approved'],
            'uuid' => ['nullable', 'string', 'uuid'],
            // 'user_uuid' => ['nullable', 'string', 'uuid'],
            // 'manager_approver_uuid' => ['nullable', 'string', 'uuid'],
            'leave_entitlement_policy' => ['nullable', 'string', 'regex:' . RegexConstants::INJECTION_PROTECTED],
            // 'relevant_to_me' => ['nullable', 'boolean'],
            // 'is_director' => ['nullable', 'integer', 'between:0,1'],
            'created_at_from' => ['nullable', 'date_format:Y-m-d'],
            'created_at_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_at_from'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date'],
            'is_active' => ['nullable', 'integer', 'between:0,1'],
            'search_words' => ['nullable', 'array'],
            'search_words.*' => ['nullable', 'string', 'regex:' . RegexConstants::DYNAMIC_SEARCH_INJECTION_PROTECTED],
            'page' => ['nullable', 'integer', 'min:1'],
            'size' => ['nullable', 'integer', 'min:1'],
            'sortBy' => ['nullable', 'string', 'alpha_dash'],
            'orderBy' => ['nullable', 'string', 'in:asc,desc'],
        ];
    }
}
