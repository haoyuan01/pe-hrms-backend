<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Carbon\Carbon;
use App\Models\ClaimPolicy;

class ClaimHeaderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = null;
        $claim_items = $this->claimItems;
        $claim_policy = $request->attributes->get('claim_policy') ?? ClaimPolicy::current();
        $request->attributes->set('claim_policy', $claim_policy);
        $manager_actions_complete = $claim_items->isNotEmpty() && $claim_items->every(function($item) {
            return $item->manager_action_at !== null && $item->manager_approved !== null;
        });
        $manager_rejected = $claim_policy->managerRejectionThresholdReached($this);
        $manager_claim_rejected = $claim_policy->manager_rejection_action === 'reject_claim' && $manager_rejected;
        $director_actions_complete = $claim_items->isNotEmpty() && $claim_items->every(function($item) {
            return $item->director_action_at !== null && $item->director_approved !== null;
        });

        if ($claim_items->isNotEmpty())
        {
            if ($this->manager_reviewed_at === null && $this->director_reviewed_at === null)
            {
                if (!$manager_actions_complete)
                {
                    $status = 'pending_manager_approval';
                }
                else if ($manager_actions_complete)
                {
                    $status = 'pending_manager_reviewed';
                }
            }
            else if ($this->manager_reviewed_at !== null && $manager_actions_complete)
            {
                if ($manager_claim_rejected)
                {
                    $status = 'manager_rejected';
                }
                else
                {
                    if ($this->director_reviewed_at !== null)
                    {
                        if ($claim_policy->directorRejectionThresholdReached($this))
                        {
                            $status = 'director_rejected';
                        }
                        else if ($claim_policy->directorPartiallyApproved($this))
                        {
                            $status = 'director_partially_approved';
                        }
                        else if ($director_actions_complete)
                        {
                            $status = 'director_approved';
                        }
                    }
                    else if (!$director_actions_complete)
                    {
                        $status = 'pending_director_approval';
                    }
                    else if ($director_actions_complete)
                    {
                        $status = 'pending_director_review';
                    }
                }
            }
        }

        $manager_review_definition = null;
        if ($this->manager_reviewed_at === null && $this->claimItems->isNotEmpty() && !$this->claimItems->containsStrict('manager_approved', null))
        {
            $manager_review_definition = 'manager_pending_review';
        }
        else if ($this->manager_reviewed_at !== null && $manager_claim_rejected)
        {
            $manager_review_definition = 'manager_rejected';
        }
        else if ($this->manager_reviewed_at !== null && $this->claimItems->isNotEmpty())
        {
            $manager_review_definition = 'manager_approved';
        }

        $director_review_definition = null;
        if ($this->director_reviewed_at === null && $this->claimItems->isNotEmpty() && !$this->claimItems->containsStrict('director_approved', null))
        {
            $director_review_definition = 'director_pending_review';
        }
        else if ($this->director_reviewed_at !== null && $claim_policy->directorRejectionThresholdReached($this))
        {
            $director_review_definition = 'director_rejected';
        }
        else if ($this->director_reviewed_at !== null && $claim_policy->directorPartiallyApproved($this))
        {
            $director_review_definition = 'director_partially_approved';
        }
        else if ($this->director_reviewed_at !== null && $this->claimItems->isNotEmpty())
        {
            $director_review_definition = 'director_approved';
        }

        $data = [
            'uuid' => $this->uuid,
            'status' => $status,
            'name' => $this->name,
            'remark' => $this->remark,
            'total_amount' => $this->total_amount,
            'payable_amount' => $this->director_reviewed_at === null
                ? null
                : ($claim_policy->directorRejectionThresholdReached($this)
                    ? 0
                    : $claim_policy->payableAmount($this)),
            'start_date' => $this->start_date ? Carbon::parse($this->start_date)->utc() : null,
            'end_date' => $this->end_date ? Carbon::parse($this->end_date)->utc() : null,
            'is_active' => $this->is_active,
            'created_by' => $this->created_by,
            'created_at' => Carbon::parse($this->created_at)->utc(),
            'updated_by' => $this->updated_by,
            'updated_at' => Carbon::parse($this->updated_at)->utc(),
            'manager_reviewed_by' => new UserResource($this->whenLoaded('managerReviewedBy')),
            'manager_reviewed_at' => $this->manager_reviewed_at ? Carbon::parse($this->manager_reviewed_at)->utc() : null,
            'manager_review_definition' => $manager_review_definition,
            'director_reviewed_by' => new UserResource($this->whenLoaded('directorReviewedBy')),
            'director_reviewed_at' => $this->director_reviewed_at ? Carbon::parse($this->director_reviewed_at)->utc() : null,
            'director_review_definition' => $director_review_definition,
            'user' => new UserResource($this->whenLoaded('user')),
            'manager_approver' => new UserResource($this->whenLoaded('managerApprover')),
            'claim_items' => ClaimItemResource::collection($this->whenLoaded('claimItems')),
        ];

        return $data;
    }
}
