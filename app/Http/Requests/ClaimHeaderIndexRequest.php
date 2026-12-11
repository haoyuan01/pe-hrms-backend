<?php

namespace App\Http\Requests;

use App\Constants\RegexConstants;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ClaimHeaderIndexRequest extends FormRequest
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
            'status' => ['nullable', 'string', 'in:pending_manager_approval,manager_rejected,pending_manager_reviewed,pending_director_approval,director_rejected,director_partially_approved,director_approved,pending_director_review'],
            'uuid' => ['nullable', 'string', 'uuid'],
            // 'user_uuid' => ['nullable', 'string', 'uuid'],
            // 'manager_approver_uuid' => ['nullable', 'string', 'uuid'],
            // 'user_department_uuid' => ['nullable', 'string', 'uuid'],
            // 'user_office_uuid' => ['nullable', 'string', 'uuid'],
            // 'user_position_uuid' => ['nullable', 'string', 'uuid'],
            'name' => ['nullable', 'string', 'regex:' . RegexConstants::INJECTION_PROTECTED],
            // 'relevant_to_me' => ['nullable', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'end_date'   => ['nullable', 'date', 'after_or_equal:start_date'],
            'created_at_from' => ['nullable', 'date_format:Y-m-d'],
            'created_at_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_at_start'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date'],
            'is_director' => ['nullable', 'integer', 'between:0,1'],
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
