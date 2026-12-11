<?php

namespace App\Http\Controllers\BE;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClaimPolicyShowRequest;
use App\Http\Requests\ClaimPolicyUpdateRequest;
use App\Http\Resources\ClaimPolicyResource;
use App\Models\ClaimPolicy;

class ClaimPolicyController extends Controller
{
    public function show(ClaimPolicyShowRequest $request)
    {
        return self::response(new ClaimPolicyResource(ClaimPolicy::current()));
    }

    public function update(ClaimPolicyUpdateRequest $request, string $uuid)
    {
        $claim_policy = ClaimPolicy::current();

        abort_unless($claim_policy->uuid === $uuid, 404);

        $claim_policy->update([
            'manager_rejection_rule' => $request->manager_rejection_rule,
            'manager_rejection_action' => $request->manager_rejection_action,
            'director_rejection_rule' => $request->director_rejection_rule,
            'notify_applicant_after_director_review' => $request->notify_applicant_after_director_review,
            'notify_accountants_after_director_approval' => $request->notify_accountants_after_director_approval,
            'notify_accountants_after_director_rejection' => $request->notify_accountants_after_director_rejection,
            'updated_by' => self::auth()->uuid,
            'updated_at' => self::currentDateTime(),
        ]);

        return self::response(new ClaimPolicyResource($claim_policy));
    }
}
