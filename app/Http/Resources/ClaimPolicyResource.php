<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Carbon\Carbon;

class ClaimPolicyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'manager_rejection_rule' => $this->manager_rejection_rule,
            'manager_rejection_action' => $this->manager_rejection_action,
            'director_rejection_rule' => $this->director_rejection_rule,
            'notify_applicant_after_director_review' => $this->notify_applicant_after_director_review,
            'notify_accountants_after_director_approval' => $this->notify_accountants_after_director_approval,
            'notify_accountants_after_director_rejection' => $this->notify_accountants_after_director_rejection,
            'is_active' => $this->is_active,
            'created_by' => $this->created_by,
            'created_at' => Carbon::parse($this->created_at)->utc(),
            'updated_by' => $this->updated_by,
            'updated_at' => Carbon::parse($this->updated_at)->utc(),
        ];
    }
}
