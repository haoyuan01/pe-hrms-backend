<?php

namespace App\Filters;

use App\Constants\StatusCodeConstants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LeaveRequestFilter
{
    public function apply(Request $filters, $size, $data)
    {
        $user = Auth::user();
        $is_approver = $user->isManager() || $user->employment?->is_director;
        $filter_by_approver_status = $filters->filled('status') && $is_approver;

        if (($filters->boolean('show_all') || $filter_by_approver_status) && $is_approver)
        {
            $data->where('user_id', '!=', Auth::user()->id);

            if (Auth::user()->isManager())
            {
                $data->where('manager_approver_id', Auth::user()->id);
            }

            if (Auth::user()->employment?->is_director)
            {
                $data->where('manager_approved', true);
            }
        }
        else
        {
            $data->where('user_id', Auth::user()->id);
        }

        if ($filters->filled('name'))
        {
            $name = $filters->name;
            $data->whereHas('user', function ($query) use ($name) {
                $query->where('email', 'like', "%$name%")
                    ->orWhereHas('personal', function ($query) use ($name) {
                        $query->where('first_name', 'like', "%$name%")
                            ->orWhere('last_name', 'like', "%$name%");
                    });
            });
        }

        if ($filters->has('month_year') && !empty($filters->month_year))
        {
            $month_year = explode('-', $filters->month_year);

            $data->whereMonth('created_at', $month_year[0])
                ->whereYear('created_at', $month_year[1]);
        }

        // Each status describes the current stage, excluding later actions.
        if ($filters->filled('status'))
        {
            switch ($filters->status)
            {
                case 'pending_handover_approved':
                    $data->whereNotNull('handover_by')
                        ->whereNull('handover_action_at')
                        ->whereNull('manager_action_at')
                        ->whereNull('director_action_at');
                    break;
                case 'handover_rejected':
                    $data->whereNotNull('handover_action_at')
                        ->where('handover_approved', StatusCodeConstants::INACTIVE)
                        ->whereNull('manager_action_at')
                        ->whereNull('director_action_at');
                    break;
                case 'pending_manager_approved':
                    $data->whereNull('manager_action_at')
                        ->whereNull('director_action_at')
                        ->where(function($query) {
                            $query->where(function($query) {
                                $query->whereNotNull('handover_action_at')
                                    ->where('handover_approved', StatusCodeConstants::ACTIVE);
                            })->orWhere(function($query) {
                                $query->whereNull('handover_by')
                                    ->whereNull('handover_action_at');
                            });
                        });
                    break;
                case 'manager_rejected':
                    $data->whereNotNull('manager_action_at')
                        ->where('manager_approved', StatusCodeConstants::INACTIVE)
                        ->whereNull('director_action_at');
                    break;
                case 'pending_director_approved':
                    $data->whereNotNull('manager_action_at')
                        ->where('manager_approved', StatusCodeConstants::ACTIVE)
                        ->whereNull('director_action_at');
                    break;
                case 'director_rejected':
                    $data->whereNotNull('director_action_at')
                        ->where('director_approved', StatusCodeConstants::INACTIVE);
                    break;
                case 'director_approved':
                    $data->whereNotNull('director_action_at')
                        ->where('director_approved', StatusCodeConstants::ACTIVE);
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

        // if ($filters->has('manager_approver_uuid') && !empty($filters->manager_approver_uuid))
        // {
        //     $data->whereHas('managerApprover', function($query) use ($filters) {
        //         $query->where('uuid', $filters->manager_approver_uuid);
        //     });
        // }

        if ($filters->has('leave_entitlement_policy') && !empty($filters->leave_entitlement_policy))
        {
            $data->whereHas('leaveEntitlement.leavePolicy', function($query) use ($filters) {
                $query->where('uuid', $filters->leave_entitlement_policy)
                    ->orWhere('name', 'like', "%$filters->leave_entitlement_policy%")
                    ->orWhere('code', 'like', "%$filters->leave_entitlement_policy%");
            });
        }

        // if ($filters->has('relevant_to_me') && $filters->relevant_to_me)
        // {
        //     $data->where('user_id', Auth::user()->id);
        // }

        // if ($filters->has('is_director') && $filters->is_director >= 0)
        // {
        //     $data->where('manager_action_at', '!=', null);
        // }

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
                    $query->whereHas('user.personal', function($query) use ($word) {
                            $query->where('full_name', 'like', "%$word%")
                                ->orWhere('first_name', 'like', "%$word%")
                                ->orWhere('last_name', 'like', "%$word%");
                        })
                        ->orWhereHas('user', function($query) use ($word) {
                            $query->where('email', 'like', "%$word%");
                        })
                        ->orWhereHas('leaveEntitlement.leavePolicy', function($query) use ($word) {
                            $query->where('name', 'like', "%$word%")
                                ->orWhere('code', 'like', "%$word%");
                        })
                        ->orWhere('uuid', $word);
                }
            });
        }

        if ($filters->sortBy === 'status_priority')
        {
            // Sort before pagination so pending requests lead across every page.
            $data->orderByRaw('CASE
                WHEN handover_by IS NOT NULL AND handover_action_at IS NULL
                    AND manager_action_at IS NULL AND director_action_at IS NULL THEN 0
                WHEN manager_action_at IS NULL AND director_action_at IS NULL
                    AND ((handover_action_at IS NOT NULL AND handover_approved = ?)
                        OR (handover_by IS NULL AND handover_action_at IS NULL)) THEN 1
                WHEN manager_action_at IS NOT NULL AND manager_approved = ?
                    AND director_action_at IS NULL THEN 2
                ELSE 3 END', [StatusCodeConstants::ACTIVE, StatusCodeConstants::ACTIVE]);

            return $data->orderBy('created_at', $filters->orderBy ?? 'asc')
                ->orderBy('id', 'asc')
                ->paginate($size);
        }

        return $data->orderBy($filters->sortBy ?? 'created_at', $filters->orderBy ?? 'asc')->paginate($size);
    }
}
