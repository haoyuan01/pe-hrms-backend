<?php

namespace App\Http\Controllers\FE;

use App\Constants\StatusCodeConstants;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClaimHeaderApproveItemFE;
use App\Http\Requests\ClaimHeaderReviewActionFE;
use App\Mail\ClaimApplicationMail;
use App\Models\ClaimHeader;
use App\Models\ClaimItem;
use App\Models\ClaimPolicy;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\PersonalEmailMailer;
use Illuminate\Support\Facades\Password;

class ClaimHeaderControllerFE extends Controller
{
    public function __construct()
    {
    }

    public function reviewClaim(Request $request)
    {
        $token = $request->query('token');
        $email = $request->query('email');

        if (!$token || !$email)
        {
            return view('claims.review-invalid');
        }

        $user = User::findByEmail($email, false);

        if (!$user || !Password::tokenExists($user, $token))
        {
            return view('claims.review-invalid');
        }

        $claim_header_uuid = $request->query('claim_header_uuid');
        $type = $request->query('type', 'manager');
        if ($type === 'manager' && !$user->isManager())
        {
            return view('claims.review-invalid');
        }
        $claim_header = ClaimHeader::findByUuid($claim_header_uuid, false);

        if (!$claim_header)
        {
            return view('claims.review-invalid');
        }

        return view('claims.review', [
            'title' => $type == 'manager' ? 'Manager Claim Review' : 'Director Claim Review',
            'token' => $token,
            'email' => $email,
            'claim_header_uuid' => $claim_header_uuid,
            'type' => $type,
            'name' => trim(($user->personal?->first_name ?? '') . ' ' . ($user->personal?->last_name ?? '')) ?: $user->email,
            'claim_header' => $claim_header,
            'claim_items' => $claim_header->claimItems()->get(),
            'action_url' => url('/claim-header-review'),
            'approve_item_url' => url('/claim-header-review/item'),
            'pending_item_count' => $this->pendingItemCount($claim_header, $type),
        ]);
    }

    public function approveItem(ClaimHeaderApproveItemFE $request)
    {
        $user = User::findByEmail($request->email, false);

        if (!$user || !Password::tokenExists($user, $request->token))
        {
            return view('claims.review-invalid');
        }

        $claim_header = ClaimHeader::findByUuid($request->claim_header_uuid, false);
        $claim_item = ClaimItem::findByUuid($request->claim_item_uuid, false);

        if (!$claim_header || !$claim_item || $claim_item->claim_header_id != $claim_header->id)
        {
            return view('claims.review-invalid');
        }

        $type = $request->type ?? 'manager';
        if ($type === 'manager' && !$user->isManager())
        {
            return view('claims.review-invalid');
        }

        if (
            ($type == 'manager' && $claim_header->manager_reviewed_at) ||
            ($type == 'director' && ($claim_header->manager_reviewed_at == null || $claim_header->director_reviewed_at || $claim_item->manager_action_at == null))
        )
        {
            return view('claims.review-invalid');
        }

        if ($type === 'director')
        {
            $claim_policy = ClaimPolicy::current();
            $claim_header->load('claimItems');
            if ($claim_policy->manager_rejection_action === 'reject_claim' && $claim_policy->managerRejectionThresholdReached($claim_header))
            {
                return view('claims.review-invalid');
            }
        }

        DB::beginTransaction();

        try {
            if ($type == 'manager')
            {
                $claim_item->update([
                    'manager_action_by' => $user->id,
                    'manager_action_at' => self::currentDateTime(),
                    'manager_approved' => $request->approve ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
                    'updated_by' => $user->uuid,
                    'updated_at' => self::currentDateTime(),
                ]);
            }
            else
            {
                $claim_item->update([
                    'director_action_by' => $user->id,
                    'director_action_at' => self::currentDateTime(),
                    'director_approved' => $request->approve ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
                    'updated_by' => $user->uuid,
                    'updated_at' => self::currentDateTime(),
                ]);
            }

            DB::commit();

            return redirect('/claim-header-review?token=' . $request->token . '&email=' . urlencode($request->email) . '&claim_header_uuid=' . $claim_header->uuid . '&type=' . $type);

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function reviewClaimAction(ClaimHeaderReviewActionFE $request)
    {
        $user = User::findByEmail($request->email, false);

        if (!$user || !Password::tokenExists($user, $request->token))
        {
            return view('claims.review-invalid');
        }

        $claim_header = ClaimHeader::findByUuid($request->claim_header_uuid, false);

        if (!$claim_header)
        {
            return view('claims.review-invalid');
        }

        $type = $request->type ?? 'manager';
        if ($type === 'manager' && !$user->isManager())
        {
            return view('claims.review-invalid');
        }

        if ( ($type == 'manager' && $claim_header->manager_reviewed_at) || ($type == 'director' && ($claim_header->manager_reviewed_at == null || $claim_header->director_reviewed_at)))
        {
            return view('claims.review-invalid');
        }

        if ($type === 'director')
        {
            $claim_policy = ClaimPolicy::current();
            $claim_header->load('claimItems');
            if ($claim_policy->manager_rejection_action === 'reject_claim' && $claim_policy->managerRejectionThresholdReached($claim_header))
            {
                return view('claims.review-invalid');
            }
        }

        if ($this->pendingItemCount($claim_header, $type) > 0)
        {
            return view('claims.review-invalid');
        }

        DB::beginTransaction();

        try {
            if ($type == 'manager')
            {
                $claim_header->update([
                    'manager_reviewed_by' => $user->id,
                    'manager_reviewed_at' => self::currentDateTime(),
                    'updated_by' => $user->uuid,
                    'updated_at' => self::currentDateTime(),
                ]);

                Password::deleteToken($user);

                $claim_policy = ClaimPolicy::current();
                $claim_header->load('claimItems');

                if ($claim_policy->manager_rejection_action === 'send_to_director' || !$claim_policy->managerRejectionThresholdReached($claim_header))
                {
                    $directors = User::whereHas('employment', function ($query) {
                        $query->where('is_director', '=', StatusCodeConstants::ACTIVE);
                    })
                        ->where('is_active', StatusCodeConstants::ACTIVE)
                        ->get();

                    foreach($directors as $director)
                    {
                        Password::deleteToken($director);

                        $token = Password::createToken($director);

                        $data = [
                            'name' => trim(($director->personal?->first_name ?? '') . ' ' . ($director->personal?->last_name ?? '')) ?: $director->email,
                            'applicant_name' => trim(($claim_header->user->personal?->first_name ?? '') . ' ' . ($claim_header->user->personal?->last_name ?? '')) ?: $claim_header->user->email,
                            'applicant_email' => $claim_header->user->email,
                            'applicant_phone_number' => $claim_header->user->contact?->phone_number,
                            'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
                            'subject' => 'PE Portal - Claim Pending Director Approval',
                            'title' => 'Claim Pending Director Approval',
                            'claim_header' => $claim_header,
                            'claim_items' => $claim_header->claimItems()->get(),
                            'total_amount' => $claim_header->total_amount,
                            'show_item_status' => true,
                            'item_status_stage' => 'manager',
                            'action_url' => url('/claim-header-review?token=' . $token . '&email=' . urlencode($director->email) . '&claim_header_uuid=' . $claim_header->uuid . '&type=director'),
                            'action_label' => 'Review Claim',
                        ];

                        PersonalEmailMailer::send($director, new ClaimApplicationMail($data));
                    }
                }
                else
                {
                    $this->sendApplicantEmail($claim_header, 'manager');
                }
            }
            else
            {
                $claim_header->update([
                    'director_reviewed_by' => $user->id,
                    'director_reviewed_at' => self::currentDateTime(),
                    'updated_by' => $user->uuid,
                    'updated_at' => self::currentDateTime(),
                ]);

                $this->sendApplicantEmail($claim_header);

                Password::deleteToken($user);
            }

            DB::commit();

            return redirect('/claim-header-review-success');

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function reviewClaimSuccess()
    {
        return view('claims.review-success');
    }

    private function pendingItemCount($claim_header, $type)
    {
        if ($type == 'manager')
        {
            return $claim_header->claimItems()
                ->where('manager_action_at', '=', null)
                ->count();
        }

        return $claim_header->claimItems()
            ->where('director_action_at', '=', null)
            ->count();
    }

    private function sendApplicantEmail($claim_header, $type = 'director')
    {
        $claim_policy = ClaimPolicy::current();
        $claim_header->loadMissing('claimItems');
        $is_rejected = $type === 'manager'
            ? $claim_policy->managerRejectionThresholdReached($claim_header)
            : $claim_policy->directorRejectionThresholdReached($claim_header);
        $is_partially_approved = $type === 'director' && $claim_policy->directorPartiallyApproved($claim_header);

        $send_to_applicant = $type === 'manager' || $claim_policy->notify_applicant_after_director_review;
        $send_to_accountants = $type === 'director' && ($is_rejected
            ? $claim_policy->notify_accountants_after_director_rejection
            : $claim_policy->notify_accountants_after_director_approval);

        if (!$send_to_applicant && !$send_to_accountants)
        {
            return;
        }

        $payable_amount = $is_rejected ? 0 : $claim_policy->payableAmount($claim_header);

        $accountants = $send_to_accountants
            ? User::whereHas('employment', function ($query) {
                $query->where('is_accountant', '=', StatusCodeConstants::ACTIVE);
            })
                ->where('is_active', StatusCodeConstants::ACTIVE)
                ->get()
            : collect();

        $data = [
            'name' => trim(($claim_header->user->personal?->first_name ?? '') . ' ' . ($claim_header->user->personal?->last_name ?? '')) ?: $claim_header->user->email,
            'applicant_name' => trim(($claim_header->user->personal?->first_name ?? '') . ' ' . ($claim_header->user->personal?->last_name ?? '')) ?: $claim_header->user->email,
            'applicant_email' => $claim_header->user->email,
            'applicant_phone_number' => $claim_header->user->contact?->phone_number,
            'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
            'subject' => $is_rejected ? 'PE Portal - Claim Rejected' : ($is_partially_approved ? 'PE Portal - Claim Partially Approved' : 'PE Portal - Claim Approved'),
            'title' => $is_rejected ? 'Claim Rejected' : ($is_partially_approved ? 'Claim Partially Approved' : 'Claim Approved'),
            'status_text' => $is_rejected ? 'rejected' : ($is_partially_approved ? 'partially approved' : 'approved'),
            'footer_message' => 'Please log in to PE Portal to view the claim application.',
            'claim_header' => $claim_header,
            'claim_items' => $claim_header->claimItems()->get(),
            'total_amount' => $payable_amount,
            'total_label' => $is_partially_approved ? 'Payable Amount (Approved Items Meeting Policy)' : 'Payable Amount',
            'show_item_status' => true,
            'item_status_stage' => $type,
            'is_applicant_notification' => $send_to_applicant,
        ];

        if ($send_to_applicant)
        {
            $sent_to_applicant = PersonalEmailMailer::send($claim_header->user, new ClaimApplicationMail($data), $accountants);
            if (!$sent_to_applicant && $send_to_accountants)
            {
                $this->sendClaimOutcomeToAccountants($accountants, $data);
            }
        }
        else
        {
            $this->sendClaimOutcomeToAccountants($accountants, $data);
        }
    }

    private function sendClaimOutcomeToAccountants($accountants, array $data): void
    {
        foreach ($accountants as $accountant)
        {
            $accountant_data = $data;
            $accountant_data['name'] = trim(($accountant->personal?->first_name ?? '') . ' ' . ($accountant->personal?->last_name ?? '')) ?: $accountant->email;
            $accountant_data['is_applicant_notification'] = false;
            PersonalEmailMailer::send($accountant, new ClaimApplicationMail($accountant_data));
        }
    }
}
