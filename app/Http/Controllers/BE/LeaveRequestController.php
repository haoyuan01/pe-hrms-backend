<?php

namespace App\Http\Controllers\BE;

use App\Constants\StatusCodeConstants;
use App\Exceptions\AppException;
use App\Filters\LeaveRequestFilter;
use App\Helpers\LeaveModuleHelpers;
use App\Http\Controllers\Controller;
use App\Http\Requests\LeaveRequestCalendarSummaryRequest;
use App\Http\Requests\LeaveRequestDirectorApproveRequest;
use App\Http\Requests\LeaveRequestIndexRequest;
use App\Http\Requests\LeaveRequestManagerApproveRequest;
use App\Http\Requests\LeaveRequestShowRequest;
use App\Http\Requests\LeaveRequestStatusSummaryRequest;
use App\Http\Requests\LeaveRequestStoreRequest;
use App\Http\Requests\LeaveRequestUpdateRequest;
use App\Http\Requests\LeaveRequestUpdateStatusRequest;
use App\Http\Resources\LeaveRequestDateResource;
use App\Http\Resources\LeaveRequestResource;
use App\Mail\LeaveApplicationMail;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestDate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\PersonalEmailMailer;
use Illuminate\Support\Facades\Password;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;

class LeaveRequestController extends Controller
{
    public function __construct(private LeaveRequestFilter $leave_request_filter)
    {
    }

    public function index(LeaveRequestIndexRequest $request)
    {
        $leave_request = LeaveRequest::with([
            'leaveRequestDates',

            'user.personal',
            'user.contact',
            'user.employment.office',
            'user.employment.position',
            'user.employment.department',
            'user.emergency',
            'user.certificates',

            'managerApprover.personal',
            'managerApprover.contact',
            'managerApprover.employment.office',
            'managerApprover.employment.position',
            'managerApprover.employment.department',
            'managerApprover.emergency',

            'leaveEntitlement.leavePolicy.leavePolicyTiers',

            'managerActionBy.personal',
            'managerActionBy.contact',
            'managerActionBy.employment.office',
            'managerActionBy.employment.position',
            'managerActionBy.employment.department',
            'managerActionBy.emergency',

            'directorActionBy.personal',
            'directorActionBy.contact',
            'directorActionBy.employment.office',
            'directorActionBy.employment.position',
            'directorActionBy.employment.department',
            'directorActionBy.emergency',

            'handoverBy.personal',
            'handoverBy.contact',
            'handoverBy.employment.office',
            'handoverBy.employment.position',
            'handoverBy.employment.department',
            'handoverBy.emergency',
        ])->active();

        $leave_request = $this->leave_request_filter->apply($request, $request->size, $leave_request);

        return self::responsePaginated(LeaveRequestResource::collection($leave_request), $leave_request);
    }

    public function store(LeaveRequestStoreRequest $request)
    {
        $user = User::findByUuid(self::auth()->uuid);
        $manager_approver = User::findByUuid($request->manager_approver_uuid);
        $leave_entitlement = LeaveEntitlement::findByUuid($request->leave_entitlement_uuid);
    
        $handover_by = null;
        if ($request->handover_by_uuid)
        {
            $handover_by = User::findByUuid($request->handover_by_uuid);
        }

        LeaveModuleHelpers::leaveRequestCheck($user, $leave_entitlement, $request->request_dates, $request->resume_date, $request->handover_by_uuid, $request->total_days, $request->attachment);

        DB::beginTransaction();

        try {
            $attachment_url = null;

            if ($request->hasFile('attachment'))
            {
                $file = $request->file('attachment');

                $filename = time() . '_' . self::uuid() . '.' . $file->getClientOriginalExtension();

                $attachment_url = $file->storeAs('leaves', $filename, 'public');
            }

            $leave_request = LeaveRequest::create([
                'uuid' => self::uuid(),
                'user_id' => self::auth()->id,
                'manager_approver_id' => $manager_approver->id,
                'leave_entitlement_id' => $leave_entitlement->id,
                'handover_by' => $handover_by?->id,
                'handover_remark' => $request->handover_remark,
                'resume_date' => $request->resume_date,
                'total_days' => $request->total_days,
                'reason' => $request->reason,
                'attachment_url' => $attachment_url,
                'is_active' => StatusCodeConstants::ACTIVE,
                'created_by' => self::auth()->uuid,
                'created_at' => self::currentDateTime(),
                'updated_by' => self::auth()->uuid,
                'updated_at' => self::currentDateTime(),
            ]);

            if ($request->filled('request_dates') && !empty($request->request_dates))
            {
                foreach ($request->request_dates as $request_date)
                {
                    LeaveRequestDate::create([
                        'uuid' => self::uuid(),
                        'leave_request_id' => $leave_request->id,
                        'date' => $request_date['date'],
                        'is_half_day' => isset($request_date['is_half_day']) && $request_date['is_half_day'] ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
                        'is_first_half' => isset($request_date['is_first_half']) && $request_date['is_first_half'] ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
                        'is_active' => StatusCodeConstants::ACTIVE,
                        'created_by' => self::auth()->uuid,
                        'created_at' => self::currentDateTime(),
                        'updated_by' => self::auth()->uuid,
                        'updated_at' => self::currentDateTime(),
                    ]);
                }
            }

            if ($handover_by)
            {
                $token = Password::createToken($handover_by);

                $data = [
                    'name' => trim(($handover_by->personal?->first_name ?? '') . ' ' . ($handover_by->personal?->last_name ?? '')) ?: $handover_by->email,
                    'applicant_name' => trim(($user->personal?->first_name ?? '') . ' ' . ($user->personal?->last_name ?? '')) ?: $user->email,
                    'applicant_email' => $user->email,
                    'applicant_phone_number' => $user->contact?->phone_number,
                    'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
                    'subject' => 'PE Portal - Leave Pending Handover Approval',
                    'title' => 'Leave Handover Approval',
                    'leave_request' => $leave_request,
                    'leave_entitlement' => $leave_entitlement,
                    'handover_remark' => $leave_request->handover_remark,
                    'action_url' => url('/leave-request-review?token=' . $token . '&email=' . urlencode($handover_by->email) . '&leave_request_uuid=' . $leave_request->uuid),
                    'action_label' => 'Review Handover',
                ];

                PersonalEmailMailer::send($handover_by, new LeaveApplicationMail($data));
            }
            else
            {
                $data = [
                    'name' => trim(($manager_approver->personal?->first_name ?? '') . ' ' . ($manager_approver->personal?->last_name ?? '')) ?: $manager_approver->email,
                    'applicant_name' => trim(($user->personal?->first_name ?? '') . ' ' . ($user->personal?->last_name ?? '')) ?: $user->email,
                    'applicant_email' => $user->email,
                    'applicant_phone_number' => $user->contact?->phone_number,
                    'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
                    'subject' => 'PE Portal - Leave Pending Manager Approval',
                    'title' => 'Leave Manager Approval',
                    'leave_request' => $leave_request,
                    'leave_entitlement' => $leave_entitlement,
                    'handover_remark' => $leave_request->handover_remark,
                    'action_url' => url('/leave-request-review?token=' . Password::createToken($manager_approver) . '&email=' . urlencode($manager_approver->email) . '&leave_request_uuid=' . $leave_request->uuid . '&type=manager'),
                    'action_label' => 'Review Leave',
                ];

                PersonalEmailMailer::send($manager_approver, new LeaveApplicationMail($data));
            }

            $leave_request->load([
                'leaveRequestDates',

                'user.personal',
                'user.contact',
                'user.employment.office',
                'user.employment.position',
                'user.employment.department',
                'user.emergency',
                'user.certificates',

                'managerApprover.personal',
                'managerApprover.contact',
                'managerApprover.employment.office',
                'managerApprover.employment.position',
                'managerApprover.employment.department',
                'managerApprover.emergency',

                'leaveEntitlement.leavePolicy.leavePolicyTiers',

                'handoverBy.personal',
                'handoverBy.contact',
                'handoverBy.employment.office',
                'handoverBy.employment.position',
                'handoverBy.employment.department',
                'handoverBy.emergency',
            ]);

            DB::commit();

            return self::response(new LeaveRequestResource($leave_request));

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function update(LeaveRequestUpdateRequest $request, string $uuid)
    {
        // $leave_request = LeaveRequest::findByUuid($uuid);

        // $user = $leave_request->user;
        // $old_manager_id = $leave_request->manager_approver_id;
        // $new_manager = User::findByUuid($request->manager_approver_uuid);
        // $leave_entitlement = LeaveEntitlement::findByUuid($request->leave_entitlement_uuid);

        // $handover_by = null;
        // if ($request->handover_by_uuid)
        // {
        //     $handover_by = User::findByUuid($request->handover_by_uuid);
        // }

        // $leave_policy = $leave_entitlement->leavePolicy;
        // $is_handover_required = $leave_policy?->is_handover_required == StatusCodeConstants::ACTIVE && $request->total_days >= ($leave_policy->handover_min_days ?? 0);
        // $handover_changed = $handover_by?->id != $leave_request->handover_by;
        // $start_date = collect($request->request_dates)->pluck('date')->sort()->first();

        // throw_if($leave_request->manager_action_at, AppException::class, 'Leave request already reviewed by manager');
        // throw_if($leave_request->director_action_at, AppException::class, 'Leave request already reviewed by director');
        // throw_if($handover_changed && $leave_request->handover_action_at, AppException::class, 'Handover already reviewed');
        // throw_if($new_manager->id != $old_manager_id && $old_manager_id, AppException::class, 'Manager approver already assigned');
        // throw_if($leave_entitlement->user_id != $leave_request->user_id, AppException::class, 'Invalid leave entitlement');
        // throw_if($leave_entitlement->balance_days < $request->total_days, AppException::class, 'Insufficient leave balance');
        // // throw_if(Carbon::parse($request->resume_date)->startOfDay()->lt(Carbon::parse($start_date)->startOfDay()), AppException::class, 'Resume date must be after or equal to leave date');
        // throw_if($is_handover_required && !$request->handover_by_uuid, AppException::class, 'Handover is required');

        // DB::beginTransaction();

        // try {
        //     $attachment_url = null;

        //     if ($request->hasFile('attachment'))
        //     {
        //         $file = $request->file('attachment');

        //         $filename = time() . '_' . self::uuid() . '.' . $file->getClientOriginalExtension();

        //         $attachment_url = $file->storeAs('leaves', $filename, 'public');
        //     }

        //     $leave_request->update([
        //         'manager_approver_id' => $new_manager->id,
        //         'leave_entitlement_id' => $leave_entitlement->id,
        //         'handover_by' => $handover_by?->id,
        //         'handover_action_at' => $handover_changed ? null : $leave_request->handover_action_at,
        //         'handover_approved' => $handover_changed ? StatusCodeConstants::INACTIVE : $leave_request->handover_approved,
        //         'resume_date' => $request->resume_date,
        //         'total_days' => $request->total_days,
        //         'reason' => $request->reason,
        //         'attachment_url' => $attachment_url ? $attachment_url : $leave_request->attachment_url,
        //         'updated_by' => self::auth()->uuid,
        //         'updated_at' => self::currentDateTime(),
        //     ]);

        //     if ($request->filled('request_dates') && !empty($request->request_dates))
        //     {
        //         LeaveRequestDate::where('leave_request_id', $leave_request->id)->update([
        //             'is_active' => StatusCodeConstants::INACTIVE,
        //             'updated_by' => self::auth()->uuid,
        //             'updated_at' => self::currentDateTime(),
        //         ]);
                
        //         foreach ($request->request_dates as $request_date)
        //         {
        //             LeaveRequestDate::create([
        //                 'uuid' => self::uuid(),
        //                 'leave_request_id' => $leave_request->id,
        //                 'date' => $request_date['date'],
        //                 'is_half_day' => isset($request_date['is_half_day']) && $request_date['is_half_day'] ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
        //                 'is_first_half' => isset($request_date['is_first_half']) && $request_date['is_first_half'] ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
        //                 'is_active' => StatusCodeConstants::ACTIVE,
        //                 'created_by' => self::auth()->uuid,
        //                 'created_at' => self::currentDateTime(),
        //                 'updated_by' => self::auth()->uuid,
        //                 'updated_at' => self::currentDateTime(),
        //             ]);
        //         }
        //     }

        //     if ($handover_by && $handover_changed)
        //     {
        //         $token = Password::createToken($handover_by);

        //         $data = [
        //             'name' => trim(($handover_by->personal?->first_name ?? '') . ' ' . ($handover_by->personal?->last_name ?? '')) ?: $handover_by->email,
        //             'applicant_name' => trim(($user->personal?->first_name ?? '') . ' ' . ($user->personal?->last_name ?? '')) ?: $user->email,
        //             'applicant_email' => $user->email,
        //             'applicant_phone_number' => $user->contact?->phone_number,
        //             'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
        //             'subject' => 'PE Portal - Leave Pending Handover Approval',
        //             'title' => 'Leave Handover Approval',
        //             'leave_request' => $leave_request,
        //             'leave_entitlement' => $leave_entitlement,
        //             'action_url' => url('/leave-request-review?token=' . $token . '&email=' . urlencode($handover_by->email) . '&leave_request_uuid=' . $leave_request->uuid),
        //             'action_label' => 'Review Handover',
        //         ];

        //         PersonalEmailMailer::send($handover_by, new LeaveApplicationMail($data));
        //     }
        //     else if (!$handover_by && $new_manager->id != $old_manager_id) // only send email if manager is updated
        //     {
        //         $data = [
        //             'name' => trim(($new_manager->personal?->first_name ?? '') . ' ' . ($new_manager->personal?->last_name ?? '')) ?: $new_manager->email,
        //             'applicant_name' => trim(($user->personal?->first_name ?? '') . ' ' . ($user->personal?->last_name ?? '')) ?: $user->email,
        //             'applicant_email' => $user->email,
        //             'applicant_phone_number' => $user->contact?->phone_number,
        //             'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
        //             'subject' => 'PE Portal - Leave Pending Manager Approval',
        //             'title' => 'Leave Manager Approval',
        //             'leave_request' => $leave_request,
        //             'leave_entitlement' => $leave_entitlement,
        //             'action_url' => url('/leave-request-review?token=' . Password::createToken($new_manager) . '&email=' . urlencode($new_manager->email) . '&leave_request_uuid=' . $leave_request->uuid . '&type=manager'),
        //             'action_label' => 'Review Leave',
        //         ];

        //         PersonalEmailMailer::send($new_manager, new LeaveApplicationMail($data));
        //     }

        //     $leave_request->load([
        //         'leaveRequestDates',
                
        //         'user.personal',
        //         'user.contact',
        //         'user.employment.office',
        //         'user.employment.position',
        //         'user.employment.department',
        //         'user.emergency',
        //         'user.certificates',

        //         'managerApprover.personal',
        //         'managerApprover.contact',
        //         'managerApprover.employment.office',
        //         'managerApprover.employment.position',
        //         'managerApprover.employment.department',
        //         'managerApprover.emergency',

        //         'leaveEntitlement.leavePolicy.leavePolicyTiers',

        //         'managerActionBy.personal',
        //         'managerActionBy.contact',
        //         'managerActionBy.employment.office',
        //         'managerActionBy.employment.position',
        //         'managerActionBy.employment.department',
        //         'managerActionBy.emergency',

        //         'directorActionBy.personal',
        //         'directorActionBy.contact',
        //         'directorActionBy.employment.office',
        //         'directorActionBy.employment.position',
        //         'directorActionBy.employment.department',
        //         'directorActionBy.emergency',

        //         'handoverBy.personal',
        //         'handoverBy.contact',
        //         'handoverBy.employment.office',
        //         'handoverBy.employment.position',
        //         'handoverBy.employment.department',
        //         'handoverBy.emergency',
        //     ]);

        //     DB::commit();

        //     return self::response(new LeaveRequestResource($leave_request));

        // } catch (\Exception $exception) {
        //     DB::rollback();
        //     throw $exception;
        // }

        throw_if(true, AppException::class, 'This feature is not available');
    }

    public function updateStatus(LeaveRequestUpdateStatusRequest $request, string $uuid)
    {
        DB::beginTransaction();

        try {
            $leave_request = LeaveRequest::findByUuid($uuid);

            $leave_request->update([
                'is_active' => $request->is_active ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
                'updated_by' => self::auth()->uuid,
                'updated_at' => self::currentDateTime(),
            ]);

            DB::commit();

            return self::response(new LeaveRequestResource($leave_request));

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function show(LeaveRequestShowRequest $request, string $uuid)
    {
        $leave_request = LeaveRequest::findByUuid($uuid);

        return self::response(new LeaveRequestResource($leave_request));
    }

    public function exportPdf(LeaveRequestShowRequest $request, string $uuid)
    {
        $leave_request = LeaveRequest::findByUuid($uuid);

        $pdf = Pdf::loadView('leaves.leave-export-pdf', [
            'leave_request' => $leave_request,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("leave-application-{$leave_request->uuid}.pdf");
    }

    public function calendarSummaries(LeaveRequestCalendarSummaryRequest $request)
    {
        $start_date = Carbon::parse($request->start_date)->startOfDay();
        $end_date = Carbon::parse($request->end_date)->endOfDay();

        $leave_request_dates = LeaveRequestDate::with([
            'leaveRequest.leaveRequestDates',

            'leaveRequest.user.personal',
            'leaveRequest.user.contact',
            'leaveRequest.user.employment.office',
            'leaveRequest.user.employment.position',
            'leaveRequest.user.employment.department',
            'leaveRequest.user.emergency',
            'leaveRequest.user.certificates',

            'leaveRequest.managerApprover.personal',
            'leaveRequest.managerApprover.contact',
            'leaveRequest.managerApprover.employment.office',
            'leaveRequest.managerApprover.employment.position',
            'leaveRequest.managerApprover.employment.department',
            'leaveRequest.managerApprover.emergency',

            'leaveRequest.leaveEntitlement.leavePolicy.leavePolicyTiers',

            'leaveRequest.managerActionBy.personal',
            'leaveRequest.managerActionBy.contact',
            'leaveRequest.managerActionBy.employment.office',
            'leaveRequest.managerActionBy.employment.position',
            'leaveRequest.managerActionBy.employment.department',
            'leaveRequest.managerActionBy.emergency',

            'leaveRequest.directorActionBy.personal',
            'leaveRequest.directorActionBy.contact',
            'leaveRequest.directorActionBy.employment.office',
            'leaveRequest.directorActionBy.employment.position',
            'leaveRequest.directorActionBy.employment.department',
            'leaveRequest.directorActionBy.emergency',

            'leaveRequest.handoverBy.personal',
            'leaveRequest.handoverBy.contact',
            'leaveRequest.handoverBy.employment.office',
            'leaveRequest.handoverBy.employment.position',
            'leaveRequest.handoverBy.employment.department',
            'leaveRequest.handoverBy.emergency',
        ])
            ->whereBetween('date', [$start_date->format('Y-m-d'), $end_date->format('Y-m-d')])
            ->whereHas('leaveRequest', function ($query) {
                $query->where('is_active', StatusCodeConstants::ACTIVE);
            })
            ->active()
            ->get()
            ->groupBy(function ($leave_request_date) {
                return Carbon::parse($leave_request_date->date)->format('Y-m-d');
            });

        $data = [];
        $date = $start_date->copy();

        while($date->lte($end_date))
        {
            $date_key = $date->format('Y-m-d');
            $daily_leave_request_dates = $leave_request_dates->get($date_key, collect());

            if ($daily_leave_request_dates->isNotEmpty())
            {
                $data[$date_key] = LeaveRequestDateResource::collection($daily_leave_request_dates);
            }

            $date->addDay();
        }

        return self::response($data);
    }

    public function statusSummaries(LeaveRequestStatusSummaryRequest $request)
    {
        $leave_request = LeaveRequest::active();

        if ($request->has('show_all') && $request->show_all)
        {
            $user = self::auth();

            $leave_request->where('user_id', '!=', $user->id);

            if ($user->employment?->is_manager)
            {
                $leave_request->where('manager_approver_id', $user->id);
            }

            if ($user->employment?->is_director)
            {
                $leave_request->where('manager_approved', true);
            }
        }
        else
        {
            $leave_request->where('user_id', self::auth()->id);
        }

        if ($request->has('month_year') && !empty($request->month_year))
        {
            $month_year = explode('-', $request->month_year);

            $leave_request->whereMonth('created_at', $month_year[0])
                ->whereYear('created_at', $month_year[1]);
        }

        // if ($request->user_uuid)
        // {
        //     $user = User::findByUuid($request->user_uuid);

        //     $leave_request->where('user_id', $user->id);
        // }

        $data = [
            'total' => (clone $leave_request)->count(),
            'pending' => (clone $leave_request)
                ->whereNull('director_action_at')
                ->count(),
            'pending_handover' => (clone $leave_request)
                ->whereNotNull('handover_by')
                ->whereNull('handover_action_at')
                ->whereNull('manager_action_at')
                ->whereNull('director_action_at')
                ->count(),
            'pending_manager' => (clone $leave_request)
                ->whereNull('manager_action_at')
                ->whereNull('director_action_at')
                ->where(function ($query) {
                    $query->where(function ($query) {
                        $query->whereNotNull('handover_action_at')
                            ->where('handover_approved', StatusCodeConstants::ACTIVE);
                    })->orWhere(function ($query) {
                        $query->whereNull('handover_by')
                            ->whereNull('handover_action_at');
                    });
                })
                ->count(),
            'pending_director' => (clone $leave_request)
                ->whereNotNull('manager_action_at')
                ->where('manager_approved', StatusCodeConstants::ACTIVE)
                ->whereNull('director_action_at')
                ->count(),
            'manager_approved' => (clone $leave_request)
                ->whereNotNull('manager_action_at')
                ->where('manager_approved', StatusCodeConstants::ACTIVE)
                ->count(),
            'handover_rejected' => (clone $leave_request)
                ->whereNotNull('handover_action_at')
                ->where('handover_approved', StatusCodeConstants::INACTIVE)
                ->whereNull('manager_action_at')
                ->whereNull('director_action_at')
                ->count(),
            'manager_rejected' => (clone $leave_request)
                ->whereNotNull('manager_action_at')
                ->where('manager_approved', StatusCodeConstants::INACTIVE)
                ->whereNull('director_action_at')
                ->count(),
            'director_rejected' => (clone $leave_request)
                ->whereNotNull('director_action_at')
                ->where('director_approved', StatusCodeConstants::INACTIVE)
                ->count(),
            'approved' => (clone $leave_request)
                ->whereNotNull('director_action_at')
                ->where('director_approved', StatusCodeConstants::ACTIVE)
                ->count(),
            'rejected' => (clone $leave_request)
                ->whereNotNull('director_action_at')
                ->where('director_approved', StatusCodeConstants::INACTIVE)
                ->count(),
        ];

        return self::response($data);
    }

    public function managerApprove(LeaveRequestManagerApproveRequest $request, string $uuid)
    {
        $leave_request = LeaveRequest::findByUuid($uuid);

        $manager = User::findByUuid(self::auth()->uuid);

        throw_if($manager->employment?->is_manager != StatusCodeConstants::ACTIVE, AppException::class, 'Manager access only');
        throw_if($leave_request->director_action_at != null, AppException::class, 'Director already approved or rejected');
        throw_if($leave_request->manager_approver_id != $manager->id, AppException::class, 'Invalid manager approver');
        throw_if($leave_request->handover_by && $leave_request->handover_action_at == null, AppException::class, 'Handover not yet approved or rejected');
        throw_if($leave_request->handover_by && $leave_request->handover_approved != StatusCodeConstants::ACTIVE, AppException::class, 'Handover not approved');
        throw_if($request->approve && LeaveModuleHelpers::availableLeaveDays($leave_request->leaveEntitlement) < $leave_request->total_days, AppException::class, 'Insufficient leave balance');

        DB::beginTransaction();

        try {

            $leave_request->update([
                'manager_action_by' => $manager->id,
                'manager_action_at' => self::currentDateTime(),
                'manager_approved' => $request->approve ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
                'manager_remark' => $request->remark,
            ]);

            if ($request->approve)
            {
                $directors = User::whereHas('employment', function ($query) {
                    $query->where('is_director', '=', StatusCodeConstants::ACTIVE);
                })
                    ->where('is_active', StatusCodeConstants::ACTIVE)
                    ->get();

                if ($directors->isNotEmpty())
                {
                    foreach($directors as $director)
                    {
                        $data = [
                            'name' => trim(($director->personal?->first_name ?? '') . ' ' . ($director->personal?->last_name ?? '')) ?: $director->email,
                            'applicant_name' => trim(($leave_request->user->personal?->first_name ?? '') . ' ' . ($leave_request->user->personal?->last_name ?? '')) ?: $leave_request->user->email,
                            'applicant_email' => $leave_request->user->email,
                            'applicant_phone_number' => $leave_request->user->contact?->phone_number,
                            'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
                            'subject' => 'PE Portal - Leave Pending Director Approval',
                            'title' => 'Leave Pending Director Approval',
                            'leave_request' => $leave_request,
                            'leave_entitlement' => $leave_request->leaveEntitlement,
                            'handover_remark' => $leave_request->handover_remark,
                            'manager_remark' => $leave_request->manager_remark,
                            'action_url' => url('/leave-request-review?token=' . Password::createToken($director) . '&email=' . urlencode($director->email) . '&leave_request_uuid=' . $leave_request->uuid . '&type=director'),
                            'action_label' => 'Review Leave',
                        ];

                        PersonalEmailMailer::send($director, new LeaveApplicationMail($data));
                    }
                }
            }

            $leave_request = LeaveRequest::findByUuid($uuid);

            DB::commit();
            
            return self::response(new LeaveRequestResource($leave_request));

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function directorApprove(LeaveRequestDirectorApproveRequest $request, string $uuid)
    {
        DB::beginTransaction();

        try {
            $leave_request = LeaveRequest::findByUuid($uuid);

            $director = User::findByUuid(self::auth()->uuid);

            throw_if($director->employment?->is_director != StatusCodeConstants::ACTIVE, AppException::class, 'Director access only');
            throw_if($leave_request->manager_action_at == null, AppException::class, 'Manager not yet approved or rejected');
            throw_if($leave_request->manager_approved != StatusCodeConstants::ACTIVE, AppException::class, 'Manager not approved');
            throw_if($leave_request->director_action_at, AppException::class, 'Leave request already reviewed by director');
            throw_if($request->approve && LeaveModuleHelpers::availableLeaveDays($leave_request->leaveEntitlement) < $leave_request->total_days, AppException::class, 'Insufficient leave balance');

            $leave_request->update([
                'director_action_by' => $director->id,
                'director_action_at' => self::currentDateTime(),
                'director_approved' => $request->approve ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
                'director_remark' => $request->remark,
            ]);

            if ($request->approve)
            {
                $leave_entitlement = $leave_request->leaveEntitlement;

                LeaveModuleHelpers::deductLeaveDays($leave_entitlement, $leave_request->total_days, self::auth()->uuid);
            }

            $leave_request = LeaveRequest::findByUuid($uuid);

            DB::commit();

            return self::response(new LeaveRequestResource($leave_request));

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function exportExcel(LeaveRequestIndexRequest $request)
    {
        $leave_request = LeaveRequest::with([
            'leaveRequestDates',

            'user.personal',
            'user.contact',
            'user.employment.office',
            'user.employment.position',
            'user.employment.department',
            'user.emergency',
            'user.certificates',

            'managerApprover.personal',
            'managerApprover.contact',
            'managerApprover.employment.office',
            'managerApprover.employment.position',
            'managerApprover.employment.department',
            'managerApprover.emergency',

            'leaveEntitlement.leavePolicy.leavePolicyTiers',

            'managerActionBy.personal',
            'managerActionBy.contact',
            'managerActionBy.employment.office',
            'managerActionBy.employment.position',
            'managerActionBy.employment.department',
            'managerActionBy.emergency',

            'directorActionBy.personal',
            'directorActionBy.contact',
            'directorActionBy.employment.office',
            'directorActionBy.employment.position',
            'directorActionBy.employment.department',
            'directorActionBy.emergency',

            'handoverBy.personal',
            'handoverBy.contact',
            'handoverBy.employment.office',
            'handoverBy.employment.position',
            'handoverBy.employment.department',
            'handoverBy.emergency',
        ])->active();

        $leave_request = $this->leave_request_filter->apply($request, $request->size ?? 1000, $leave_request);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $title = 'Leave Request Listing';

        if ($request->created_at_from && $request->created_at_to)
        {
            $title = 'Leave Request Listing submitted from ' . $request->created_at_from . ' to ' . $request->created_at_to;
        }

        $sheet->mergeCells('A1:T1');
        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1:T1')->getAlignment()->setHorizontal('center');

        $sheet->setCellValue('A3', 'No.');
        $sheet->setCellValue('B3', 'Applicant Name');
        $sheet->setCellValue('C3', 'Email');
        $sheet->setCellValue('D3', 'Company Email');
        $sheet->setCellValue('E3', 'Phone Number');
        $sheet->setCellValue('F3', 'Department');
        $sheet->setCellValue('G3', 'Position');
        $sheet->setCellValue('H3', 'Office');
        $sheet->setCellValue('I3', 'Leave Policy');
        $sheet->setCellValue('J3', 'Applied Dates');
        $sheet->setCellValue('K3', 'Total Days');
        $sheet->setCellValue('L3', 'Resume Date');
        $sheet->setCellValue('M3', 'Reason');
        $sheet->setCellValue('N3', 'Submitted Date');
        $sheet->setCellValue('O3', 'Handover Approved');
        $sheet->setCellValue('P3', 'Handover Remark');
        $sheet->setCellValue('Q3', 'Manager Approved');
        $sheet->setCellValue('R3', 'Manager Remark');
        $sheet->setCellValue('S3', 'Director Approved');
        $sheet->setCellValue('T3', 'Director Remark');
        $sheet->getStyle('A3:T3')->getFont()->setBold(true);

        $row = 4;

        foreach($leave_request as $key => $item)
        {
            $leave_dates = $item->leaveRequestDates->map(function($leave_request_date) {
                $date = $leave_request_date->date ? Carbon::parse($leave_request_date->date)->format('Y-m-d') : null;
                $half_day = $leave_request_date->is_half_day ? ($leave_request_date->is_first_half ? ' First Half' : ' Second Half') : '';

                return trim($date . $half_day);
            })->implode(', ');

            $sheet->setCellValue('A' . $row, ($leave_request->firstItem() ?? 1) + $key);
            $sheet->setCellValue('B' . $row, trim(($item->user->personal?->first_name ?? '') . ' ' . ($item->user->personal?->last_name ?? '')) ?: $item->user->email);
            $sheet->setCellValue('C' . $row, $item->user->email);
            $sheet->setCellValue('D' . $row, $item->user->contact?->personal_email);
            $sheet->setCellValue('E' . $row, $item->user->contact?->phone_number);
            $sheet->setCellValue('F' . $row, $item->user->employment?->department?->name);
            $sheet->setCellValue('G' . $row, $item->user->employment?->position?->name);
            $sheet->setCellValue('H' . $row, $item->user->employment?->office?->name);
            $sheet->setCellValue('I' . $row, $item->leaveEntitlement?->leavePolicy?->name);
            $sheet->setCellValue('J' . $row, $leave_dates);
            $sheet->setCellValue('K' . $row, $item->total_days);
            $sheet->setCellValue('L' . $row, $item->resume_date ? Carbon::parse($item->resume_date)->format('Y-m-d') : null);
            $sheet->setCellValue('M' . $row, $item->reason);
            $sheet->setCellValue('N' . $row, $item->created_at ? $item->created_at->format('Y-m-d h:i:s A') : null);
            $sheet->setCellValue('O' . $row, $item->handover_action_at ? ($item->handover_approved ? 'Approved' : 'Rejected') : 'Pending');
            $sheet->setCellValue('P' . $row, $item->handover_remark);
            $sheet->setCellValue('Q' . $row, $item->manager_action_at ? ($item->manager_approved ? 'Approved' : 'Rejected') : 'Pending');
            $sheet->setCellValue('R' . $row, $item->manager_remark);
            $sheet->setCellValue('S' . $row, $item->director_action_at ? ($item->director_approved ? 'Approved' : 'Rejected') : 'Pending');
            $sheet->setCellValue('T' . $row, $item->director_remark);

            $row++;
        }

        foreach(range('A', 'T') as $column)
        {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        $filename = 'leave_requests_' . self::currentDateTime()->format('YmdHis') . '.xlsx';

        return response()->streamDownload(function() use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
