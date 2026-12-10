<?php

namespace App\Filters;

use App\Constants\StatusCodeConstants;
use App\Models\ClaimPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ClaimHeaderFilter
{
    public function apply(Request $filters, $size, $data)
    {
        if ($filters->filled('status'))
        {
            $claim_policy = ClaimPolicy::current();
            // Only active items participate through the claimItems relationship.
            $data->whereHas('claimItems');

            $pending_manager_item = function($query) {
                $query->whereNull('manager_action_at')
                    ->orWhereNull('manager_approved');
            };

            $pending_director_item = function($query) {
                $query->whereNull('director_action_at')
                    ->orWhereNull('director_approved');
            };

            if (in_array($filters->status, ['pending_director_approval', 'director_rejected', 'director_partially_approved', 'director_approved', 'pending_director_review'], true))
            {
                $data->whereNotNull('manager_reviewed_at')
                    ->whereDoesntHave('claimItems', function ($query) {
                        $query->whereNull('manager_action_at')->orWhereNull('manager_approved');
                    });

                if ($claim_policy->manager_rejection_action === 'reject_claim')
                {
                    if ($claim_policy->manager_rejection_rule === 'any_rejected')
                    {
                        $data->whereDoesntHave('claimItems', function ($query) {
                            $query->where('manager_approved', StatusCodeConstants::INACTIVE);
                        });
                    }
                    else
                    {
                        $data->whereHas('claimItems', function ($query) {
                            $query->where('manager_approved', StatusCodeConstants::ACTIVE);
                        });
                    }
                }
            }

            switch ($filters->status)
            {
                case 'pending_manager_approval':
                    $data->whereNull('manager_reviewed_at')
                        ->whereNull('director_reviewed_at')
                        ->whereHas('claimItems', $pending_manager_item);
                    break;
                case 'pending_manager_reviewed':
                    $data->whereNull('manager_reviewed_at')
                        ->whereNull('director_reviewed_at')
                        ->whereDoesntHave('claimItems', $pending_manager_item);
                    break;
                case 'manager_rejected':
                    $data->whereNotNull('manager_reviewed_at')
                        ->whereNull('director_reviewed_at')
                        ->whereDoesntHave('claimItems', $pending_manager_item);
                    if ($claim_policy->manager_rejection_action === 'reject_claim')
                    {
                        if ($claim_policy->manager_rejection_rule === 'all_rejected')
                        {
                            $data->whereDoesntHave('claimItems', function ($query) {
                                $query->where('manager_approved', StatusCodeConstants::ACTIVE);
                            });
                        }
                        else
                        {
                            $data->whereHas('claimItems', function ($query) {
                                $query->where('manager_approved', StatusCodeConstants::INACTIVE);
                            });
                        }
                    }
                    else
                    {
                        $data->whereRaw('1 = 0');
                    }
                    break;
                case 'pending_director_approval':
                    $data->whereNull('director_reviewed_at')
                        ->whereHas('claimItems', $pending_director_item);
                    break;
                case 'pending_director_review':
                    $data->whereNull('director_reviewed_at')
                        ->whereDoesntHave('claimItems', $pending_director_item);
                    break;
                case 'director_rejected':
                    $data->whereNotNull('director_reviewed_at')
                        ->whereDoesntHave('claimItems', $pending_director_item);
                    if ($claim_policy->director_rejection_rule === 'all_rejected')
                    {
                        $data->whereDoesntHave('claimItems', function ($query) {
                            $query->where('director_approved', StatusCodeConstants::ACTIVE);
                        });
                    }
                    else
                    {
                        $data->whereHas('claimItems', function ($query) {
                            $query->where('director_approved', StatusCodeConstants::INACTIVE);
                        });
                    }
                    break;
                case 'director_approved':
                    $data->whereNotNull('director_reviewed_at')
                        ->whereDoesntHave('claimItems', $pending_director_item);
                    if ($claim_policy->director_rejection_rule === 'all_rejected')
                    {
                        $data->whereHas('claimItems', function ($query) {
                            $query->where('director_approved', StatusCodeConstants::ACTIVE);
                        });
                    }
                    else
                    {
                        $data->whereDoesntHave('claimItems', function ($query) {
                            $query->where('director_approved', StatusCodeConstants::INACTIVE);
                        });
                    }
                    break;
                case 'director_partially_approved':
                    $data->whereNotNull('director_reviewed_at')
                        ->whereDoesntHave('claimItems', $pending_director_item)
                        ->whereHas('claimItems', function ($query) {
                            $query->where('director_approved', StatusCodeConstants::INACTIVE);
                        })
                        ->whereHas('claimItems', function ($query) {
                            $query->where('director_approved', StatusCodeConstants::ACTIVE);
                        });
                    if ($claim_policy->director_rejection_rule !== 'all_rejected')
                    {
                        $data->whereRaw('1 = 0');
                    }
                    break;
            }
        }

        if ($filters->has('uuid') && !empty($filters->uuid))
        {
            $data->where('uuid', $filters->uuid);
        }

        // if ($filters->has('user_uuid') && !empty($filters->user_uuid))
        // {
        //     $data->whereHas('user', function($query) use ($filters) {
        //         $query->where('uuid', $filters->user_uuid);
        //     });
        // }

        // if ('user_department_uuid' && !empty($filters->user_department_uuid))
        // {
        //     $data->whereHas('user.employment.department', function($query) use ($filters) {
        //         $query->where('uuid', $filters->user_department_uuid);
        //     });
        // }

        // if ($filters->has('is_director') && $filters->is_director >= 0)
        // {
        //     $data->where('manager_reviewed_at', '!=', null);
        // }

        // if ($filters->has('user_office_uuid') && !empty($filters->user_office_uuid))
        // {
        //     $data->whereHas('user.employment.office', function($query) use ($filters) {
        //         $query->where('uuid', $filters->user_office_uuid);
        //     });
        // }

        // if ($filters->has('user_position_uuid') && !empty($filters->user_position_uuid))
        // {
        //     $data->whereHas('user.employment.position', function($query) use ($filters) {
        //         $query->where('uuid', $filters->user_position_uuid);
        //     });
        // }

        // if ($filters->has('manager_approver_uuid') && !empty($filters->manager_approver_uuid))
        // {
        //     $data->whereHas('managerApprover', function($query) use ($filters) {
        //         $query->where('uuid', $filters->manager_approver_uuid);
        //     });
        // }

        // if ($filters->has('relevant_to_me') && $filters->relevant_to_me)
        // {
        //     $data->where('user_id', Auth::user()->id);
        // }
        
        if ($filters->has('name') && !empty($filters->name))
        {
            $data->where('name', 'like', "%$filters->name%");
        }

        if ($filters->has('created_at_from') && $filters->has('created_at_to'))
        {
            $data->where(function ($q) use ($filters) {
                if ($filters->created_at_from && $filters->created_at_to)
                {
                    $q->whereDate('created_at', '<=', $filters->created_at_to)
                        ->whereDate('created_at', '>=', $filters->created_at_from);
                }
            });
        }

        if ($filters->has('created_from') && !empty($filters->created_from))
        {
            $data->whereDate('created_at', '>=', $filters->created_from);
        }

        if ($filters->has('created_to') && !empty($filters->created_to))
        {
            $data->whereDate('created_at', '<=', $filters->created_to);
        }

        if ($filters->filled('start_date') && $filters->filled('end_date'))
        {
            $data->where(function ($q) use ($filters) {
                if ($filters->start_date && $filters->end_date)
                {
                    $q->whereDate('start_date', '<=', $filters->end_date)
                        ->whereDate('end_date', '>=', $filters->start_date);
                }
            });
        }

        if ($filters->has('is_active') && $filters->is_active >= 0)
        {
            $data->where('is_active', "$filters->is_active");
        }

        if ($filters->has('search_words') && !empty($filters->search_words))
        {
            $data->where(function($query) use ($filters) {
                foreach ($filters->search_words as $word) {
                    $query->where('name', 'like', "%$word%")
                        ->orWhereHas('user.personal', function($query) use ($word) {
                            $query->where('full_name', 'like', "%$word%")
                                ->orWhere('first_name', 'like', "%$word%")
                                ->orWhere('last_name', 'like', "%$word%");
                        })
                        ->orWhereHas('user', function($query) use ($word) {
                            $query->where('email', 'like', "%$word%");
                        })
                        ->orWhereHas('claimItems', function($query) use ($word) {
                            $query->where('name', 'like', "%$word%");
                        });
                }
            });
        }

        return $data->orderBy($filters->sortBy ?? 'created_at', $filters->orderBy ?? 'asc')->paginate($size);
    }
}
