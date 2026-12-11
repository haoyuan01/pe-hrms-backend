<?php

namespace App\Http\Controllers\BE;

use App\Constants\StatusCodeConstants;
use App\Filters\UserFilter;
use App\Helpers\LeaveModuleHelpers;
use App\Http\Controllers\Controller;
use App\Http\Requests\LeaveEntitlementShowRequest;
use App\Http\Requests\LeaveEntitlementUpdateRequest;
use App\Http\Requests\UserIndexRequest;
use App\Http\Resources\LeaveEntitlementResource;
use App\Http\Resources\UserResource;
use App\Models\LeaveEntitlement;
use App\Models\LeaveEntitlementLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

class LeaveEntitlementController extends Controller
{
    public function __construct(private UserFilter $user_filter)
    {
    }

    public function index(UserIndexRequest $request)
    {
        $user = User::with([
            'personal',
            'contact',
            'employment.office',
            'employment.department',
            'employment.position',
            'emergency',
            'certificates',
            // 'leaveEntitlements' => function($query) {
            //     $query->where('is_active', StatusCodeConstants::ACTIVE);
            // },
            // 'leaveEntitlements.leavePolicy.leavePolicyTiers',
        ])->active();

        $user = $this->user_filter->apply($request, $request->size, $user);

        $user->each(function ($user) {
            LeaveModuleHelpers::userLeaveEntitlementCheck($user->uuid);

            $user->load([
                'leaveEntitlements' => function($query) {
                    $query->where('is_active', StatusCodeConstants::ACTIVE)
                        ->where('year', Carbon::now()->format('Y'))
                        ->whereHas('leavePolicy');
                },
                'leaveEntitlements.leavePolicy.leavePolicyTiers',
                'leaveEntitlements.leaveEntitlementLogs',
            ]);
        });

        return self::responsePaginated(UserResource::collection($user), $user);
    }

    public function update(LeaveEntitlementUpdateRequest $request, string $uuid)
    {
        $leave_entitlement = LeaveEntitlement::findByUuid($uuid);

        $available_at = Carbon::today();
        $expired_at = Carbon::now()->endOfYear();

        LeaveModuleHelpers::addManualLeave($leave_entitlement, $request->used_days, max(0, $request->balance_days), $available_at, $expired_at);

        if ($request->balance_days < 0) {
            LeaveEntitlementLog::create([
                'uuid'                 => (string) Str::uuid(),
                'leave_entitlement_id' => $leave_entitlement->id,
                'assigned_days'        => (float) $request->balance_days,
                'used_days'            => 0,
                'assigned_at'          => Carbon::now(),
                'available_at'         => $available_at,
                'expired_at'           => $expired_at,
                'is_carry_forward'     => StatusCodeConstants::INACTIVE,
                'is_prorated'          => StatusCodeConstants::INACTIVE,
                'is_manual'            => StatusCodeConstants::ACTIVE,
                'is_active'            => StatusCodeConstants::ACTIVE,
                'created_by'           => $request->user()->uuid,
                'created_at'           => Carbon::now(),
                'updated_by'           => $request->user()->uuid,
                'updated_at'           => Carbon::now(),
            ]);

            LeaveModuleHelpers::syncLeaveEntitlement($leave_entitlement);
        }

        LeaveModuleHelpers::userLeaveEntitlementCheck($leave_entitlement->user->uuid);

        return self::response(new LeaveEntitlementResource($leave_entitlement));
    }

    public function show(LeaveEntitlementShowRequest $request, string $uuid)
    {
        $leave_entitlement = LeaveEntitlement::findByUuid($uuid);

        LeaveModuleHelpers::userLeaveEntitlementCheck($leave_entitlement->user->uuid);

        $leave_entitlement->refresh();

        return self::response(new LeaveEntitlementResource($leave_entitlement));
    }
}
