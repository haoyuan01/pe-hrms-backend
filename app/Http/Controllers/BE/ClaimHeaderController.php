<?php

namespace App\Http\Controllers\BE;

use App\Constants\StatusCodeConstants;
use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Filters\ClaimHeaderFilter;
use App\Http\Requests\ClaimHeaderDirectorReviewRequest;
use App\Http\Requests\ClaimHeaderIndexRequest;
use App\Http\Requests\ClaimHeaderManagerReviewRequest;
use App\Http\Requests\ClaimHeaderShowRequest;
use App\Http\Requests\ClaimHeaderStoreRequest;
use App\Http\Requests\ClaimHeaderUpdateRequest;
use App\Http\Requests\ClaimHeaderUpdateStatusRequest;
use App\Http\Resources\ClaimHeaderResource;
use App\Mail\ClaimApplicationMail;
use App\Models\ClaimHeader;
use App\Models\ClaimItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Services\PersonalEmailMailer;
use Illuminate\Support\Facades\Password;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ClaimHeaderController extends Controller
{
    public function __construct(private ClaimHeaderFilter $claim_header_filter)
    {
    }

    public function index(ClaimHeaderIndexRequest $request)
    {
        $claim_header = ClaimHeader::with([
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

            'managerReviewedBy.personal',
            'managerReviewedBy.contact',
            'managerReviewedBy.employment.office',
            'managerReviewedBy.employment.position',
            'managerReviewedBy.employment.department',
            'managerReviewedBy.emergency',

            'directorReviewedBy.personal',
            'directorReviewedBy.contact',
            'directorReviewedBy.employment.office',
            'directorReviewedBy.employment.position',
            'directorReviewedBy.employment.department',
            'directorReviewedBy.emergency',

            'claimItems.managerActionBy.personal',
            'claimItems.managerActionBy.contact',
            'claimItems.managerActionBy.employment.office',
            'claimItems.managerActionBy.employment.position',
            'claimItems.managerActionBy.employment.department',
            'claimItems.managerActionBy.emergency',

            'claimItems.directorActionBy.personal',
            'claimItems.directorActionBy.contact',
            'claimItems.directorActionBy.employment.office',
            'claimItems.directorActionBy.employment.position',
            'claimItems.directorActionBy.employment.department',
            'claimItems.directorActionBy.emergency',
        ])->active();

        $user = self::auth();

        $filter_by_approver_status = $request->filled('status') && ($user->employment?->is_manager || $user->employment?->is_director);

        if (($request->boolean('show_all') || $filter_by_approver_status) && ($user->employment?->is_manager || $user->employment?->is_director || $user->employment?->is_accountant))
        {
            $claim_header->where('user_id', '!=', $user->id);

            if ($user->employment?->is_manager)
            {
                $claim_header->where('manager_approver_id', $user->id);
            }

            if ($user->employment?->is_director)
            {
                $claim_header->whereNotNull('manager_reviewed_at')
                    ->whereDoesntHave('claimItems', function ($query) {
                        $query->whereNull('manager_approved')
                            ->orWhere('manager_approved', StatusCodeConstants::INACTIVE);
                    });
            }

            if ($user->employment?->is_accountant)
            {
                $claim_header->whereNotNull('manager_reviewed_at')
                    ->whereNotNull('director_reviewed_at')
                    ->whereDoesntHave('claimItems', function ($query) {
                        $query->whereNull('manager_approved')
                            ->orWhere('manager_approved', StatusCodeConstants::INACTIVE)
                            ->orWhereNull('director_approved')
                            ->orWhere('director_approved', StatusCodeConstants::INACTIVE);
                    });
            }
        }
        else
        {
            $claim_header->where('user_id', $user->id);
        }

        $claim_header = $this->claim_header_filter->apply($request, $request->size, $claim_header);

        return self::responsePaginated(ClaimHeaderResource::collection($claim_header), $claim_header);
    }

    public function store(ClaimHeaderStoreRequest $request)
    {
        $user = User::findByUuid(self::auth()->uuid);

        $manager_approver = null;
        if ($request->manager_approver_uuid)
        {
            $manager_approver = User::findByUuid($request->manager_approver_uuid);
        }

        DB::beginTransaction();

        try {
            $total_amount = collect($request->items)->sum('amount');

            $claim_header = ClaimHeader::create([
                'uuid' => self::uuid(),
                'user_id' => self::auth()->id,
                'manager_approver_id' => $manager_approver ? $manager_approver->id : null,
                'name' => $request->name,
                'remark' => $request->remark,
                'total_amount' => $total_amount,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'is_active' => StatusCodeConstants::ACTIVE,
                'created_by' => self::auth()->uuid,
                'created_at' => self::currentDateTime(),
                'updated_by' => self::auth()->uuid,
                'updated_at' => self::currentDateTime(),
            ]);

            if ($request->filled('items') && !empty($request->items))
            {
                foreach($request->items as $item)
                {
                    $attachment_path = null;
                    
                    if (isset($item['attachment']) && $item['attachment'])
                    {
                        $filename = time() . '_' . self::uuid() . '.' . $item['attachment']->getClientOriginalExtension();

                        $attachment_path = $item['attachment']->storeAs('claims', $filename, 'public');
                    }

                    ClaimItem::create([
                        'uuid' => self::uuid(),
                        'claim_header_id' => $claim_header->id,
                        'name' => $item['name'],
                        'amount' => $item['amount'],
                        'date' => $item['date'] ?? null,
                        'attachment_path' => $attachment_path,
                        'remark' => $item['remark'] ?? null,
                        'is_active' => StatusCodeConstants::ACTIVE,
                        'created_by' => self::auth()->uuid,
                        'created_at' => self::currentDateTime(),
                        'updated_by' => self::auth()->uuid,
                        'updated_at' => self::currentDateTime(),
                    ]);
                }
            }

            if ($request->manager_approver_uuid)
            {
                Password::deleteToken($manager_approver);

                $token = Password::createToken($manager_approver);

                $data = [
                    'name' => trim(($manager_approver->personal?->first_name ?? '') . ' ' . ($manager_approver->personal?->last_name ?? '')) ?: $manager_approver->email,
                    'applicant_name' => trim(($user->personal?->first_name ?? '') . ' ' . ($user->personal?->last_name ?? '')) ?: $user->email,
                    'applicant_email' => $user->email,
                    'applicant_phone_number' => $user->contact?->phone_number,
                    'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
                    'subject' => 'PE Portal - Claim Pending Manager Approval',
                    'title' => 'Claim Pending Manager Approval',
                    'claim_header' => $claim_header,
                    'claim_items' => $claim_header->claimItems()->get(),
                    'total_amount' => $total_amount,
                    'action_url' => url('/claim-header-review?token=' . $token . '&email=' . urlencode($manager_approver->email) . '&claim_header_uuid=' . $claim_header->uuid . '&type=manager'),
                    'action_label' => 'Review Claim',
                ];

                PersonalEmailMailer::send($manager_approver, new ClaimApplicationMail($data));
            }

            $claim_header->load([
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
            ]);

            DB::commit();

            return self::response(new ClaimHeaderResource($claim_header));

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function update(ClaimHeaderUpdateRequest $request, string $uuid)
    {
        $claim_header = ClaimHeader::findByUuid($uuid);

        $user = User::findByUuid(self::auth()->uuid);

        $old_manager_id = $claim_header->manager_approver_id;
        $new_manager = null;

        if ($request->manager_approver_uuid)
        {
            $new_manager = User::findByUuid($request->manager_approver_uuid);
        }

        DB::beginTransaction();

        try {
            if ($request->filled('items') && !empty($request->items))
            {
                $item_uuids = collect($request->items)
                    ->pluck('uuid')
                    ->filter()
                    ->unique()
                    ->values()
                    ->toArray(); // collect uuid from request

                $claim_header->claimItems() // deactivate items that are not in request
                    ->whereNotIn('uuid', $item_uuids)
                    ->update([
                        'is_active' => StatusCodeConstants::INACTIVE,
                        'updated_by' => self::auth()->uuid,
                        'updated_at' => self::currentDateTime(),
                    ]);

                foreach($request->items as $item) // insert or update
                {
                    $attachment_path = null;

                    if (isset($item['attachment']) && $item['attachment'])
                    {
                        $filename = time() . '_' . self::uuid() . '.' . $item['attachment']->getClientOriginalExtension();

                        $attachment_path = $item['attachment']->storeAs('claims', $filename, 'public');
                    }

                    if (isset($item['uuid']) && $item['uuid'])
                    {
                        $claim_item = ClaimItem::findByUuid($item['uuid']);

                        $claim_item->update([
                            'name' => $item['name'],
                            'amount' => $item['amount'],
                            'date' => $item['date'] ?? null,
                            'attachment_path' => $attachment_path ? $attachment_path : $claim_item->attachment_path,
                            'remark' => $item['remark'] ?? null,
                            'updated_by' => self::auth()->uuid,
                            'updated_at' => self::currentDateTime(),
                        ]);
                    }
                    else
                    {
                        ClaimItem::create([
                            'uuid' => self::uuid(),
                            'claim_header_id' => $claim_header->id,
                            'name' => $item['name'],
                            'amount' => $item['amount'],
                            'date' => $item['date'] ?? null,
                            'attachment_path' => $attachment_path,
                            'remark' => $item['remark'] ?? null,
                            'is_active' => StatusCodeConstants::ACTIVE,
                            'created_by' => self::auth()->uuid,
                            'created_at' => self::currentDateTime(),
                            'updated_by' => self::auth()->uuid,
                            'updated_at' => self::currentDateTime(),
                        ]);
                    }
                }
            }

            $total_amount = $claim_header->claimItems()->active()->sum('amount');

            $claim_header->update([
                'manager_approver_id' => $request->manager_approver_uuid ? $new_manager->id : $old_manager_id,
                'name' => $request->name,
                'remark' => $request->remark,
                'total_amount' => $total_amount,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'updated_by' => self::auth()->uuid,
                'updated_at' => self::currentDateTime(),
            ]);

            if ($request->manager_approver_uuid && $new_manager->id != $old_manager_id) // only send email if manager is updated
            {
                Password::deleteToken($new_manager);

                $token = Password::createToken($new_manager);

                $data = [
                    'name' => trim(($new_manager->personal?->first_name ?? '') . ' ' . ($new_manager->personal?->last_name ?? '')) ?: $new_manager->email,
                    'applicant_name' => trim(($user->personal?->first_name ?? '') . ' ' . ($user->personal?->last_name ?? '')) ?: $user->email,
                    'applicant_email' => $user->email,
                    'applicant_phone_number' => $user->contact?->phone_number,
                    'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
                    'subject' => 'PE Portal - Claim Pending Manager Approval',
                    'title' => 'Claim Pending Manager Approval',
                    'claim_header' => $claim_header,
                    'claim_items' => $claim_header->claimItems()->get(),
                    'total_amount' => $total_amount,
                    'action_url' => url('/claim-header-review?token=' . $token . '&email=' . urlencode($new_manager->email) . '&claim_header_uuid=' . $claim_header->uuid . '&type=manager'),
                    'action_label' => 'Review Claim',
                ];

                PersonalEmailMailer::send($new_manager, new ClaimApplicationMail($data));
            }

            $claim_header->load([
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

                'managerReviewedBy.personal',
                'managerReviewedBy.contact',
                'managerReviewedBy.employment.office',
                'managerReviewedBy.employment.position',
                'managerReviewedBy.employment.department',
                'managerReviewedBy.emergency',

                'directorReviewedBy.personal',
                'directorReviewedBy.contact',
                'directorReviewedBy.employment.office',
                'directorReviewedBy.employment.position',
                'directorReviewedBy.employment.department',
                'directorReviewedBy.emergency',

                'claimItems.managerActionBy.personal',
                'claimItems.managerActionBy.contact',
                'claimItems.managerActionBy.employment.office',
                'claimItems.managerActionBy.employment.position',
                'claimItems.managerActionBy.employment.department',
                'claimItems.managerActionBy.emergency',

                'claimItems.directorActionBy.personal',
                'claimItems.directorActionBy.contact',
                'claimItems.directorActionBy.employment.office',
                'claimItems.directorActionBy.employment.position',
                'claimItems.directorActionBy.employment.department',
                'claimItems.directorActionBy.emergency',
            ]);

            DB::commit();
            
            return self::response(new ClaimHeaderResource($claim_header));

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function updateStatus(ClaimHeaderUpdateStatusRequest $request, string $uuid)
    {
        DB::beginTransaction();

        try {
            $claim_header = ClaimHeader::findByUuid($uuid);

            $claim_header->update([
                'is_active' => $request->is_active ? StatusCodeConstants::ACTIVE : StatusCodeConstants::INACTIVE,
                'updated_by' => self::auth()->uuid,
                'updated_at' => self::currentDateTime(),
            ]);

            DB::commit();

            return self::response(new ClaimHeaderResource($claim_header));

        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function show(ClaimHeaderShowRequest $request, string $uuid)
    {
        $claim_header = ClaimHeader::findByUuid($uuid);

        return self::response(new ClaimHeaderResource($claim_header));
    }

    public function managerReview(ClaimHeaderManagerReviewRequest $request, string $uuid)
    {
        DB::beginTransaction();

        try {
            $claim_header = ClaimHeader::findByUuid($uuid);

            $manager = User::findByUuid(self::auth()->uuid);

            throw_if($manager->employment?->is_manager != StatusCodeConstants::ACTIVE, AppException::class, 'Manager access only');
            throw_if($claim_header->manager_reviewed_at, AppException::class, 'Claim already reviewed');
            throw_if($claim_header->claimItems()->where('manager_action_at', '=', null)->count() > 0, AppException::class, 'Claim item has pending action');

            $claim_header->update([
                'manager_reviewed_by' => $manager->id,
                'manager_reviewed_at' => self::currentDateTime(),
                'updated_by' => self::auth()->uuid,
                'updated_at' => self::currentDateTime(),
            ]);

            if ($claim_header->claimItems()->where('manager_approved', StatusCodeConstants::INACTIVE)->exists())
            {
                $this->sendApplicantEmail($claim_header, 'manager');
            }
            else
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
                            'action_url' => url('/claim-header-review?token=' . $token . '&email=' . urlencode($director->email) . '&claim_header_uuid=' . $claim_header->uuid . '&type=director'),
                            'action_label' => 'Review Claim',
                        ];

                        PersonalEmailMailer::send($director, new ClaimApplicationMail($data));
                    }
                }
            
            }

            $claim_header->load([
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

                'managerReviewedBy.personal',
                'managerReviewedBy.contact',
                'managerReviewedBy.employment.office',
                'managerReviewedBy.employment.position',
                'managerReviewedBy.employment.department',
                'managerReviewedBy.emergency',

                'claimItems.managerActionBy.personal',
                'claimItems.managerActionBy.contact',
                'claimItems.managerActionBy.employment.office',
                'claimItems.managerActionBy.employment.position',
                'claimItems.managerActionBy.employment.department',
                'claimItems.managerActionBy.emergency',
            ]);

            DB::commit();

            return self::response(new ClaimHeaderResource($claim_header));
        } catch (\Exception $exception) {
            DB::rollback();
            throw $exception;
        }
    }

    public function directorReview(ClaimHeaderDirectorReviewRequest $request, string $uuid)
    {
        $claim_header = ClaimHeader::findByUuid($uuid);

        $director = User::findByUuid(self::auth()->uuid);

        throw_if($director->employment?->is_director != StatusCodeConstants::ACTIVE, AppException::class, 'Director access only');
        throw_if($claim_header->manager_reviewed_at == null, AppException::class, 'Manager not yet reviewed');
        throw_if($claim_header->director_reviewed_at, AppException::class, 'Claim already reviewed');
        throw_if($claim_header->claimItems()->where('director_action_at', '=', null)->count() > 0, AppException::class, 'Claim item has pending action');

        $claim_header->update([
            'director_reviewed_by' => $director->id,
            'director_reviewed_at' => self::currentDateTime(),
        ]);

        $this->sendApplicantEmail($claim_header);

        $claim_header->load([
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

            'managerReviewedBy.personal',
            'managerReviewedBy.contact',
            'managerReviewedBy.employment.office',
            'managerReviewedBy.employment.position',
            'managerReviewedBy.employment.department',
            'managerReviewedBy.emergency',

            'directorReviewedBy.personal',
            'directorReviewedBy.contact',
            'directorReviewedBy.employment.office',
            'directorReviewedBy.employment.position',
            'directorReviewedBy.employment.department',
            'directorReviewedBy.emergency',

            'claimItems.managerActionBy.personal',
            'claimItems.managerActionBy.contact',
            'claimItems.managerActionBy.employment.office',
            'claimItems.managerActionBy.employment.position',
            'claimItems.managerActionBy.employment.department',
            'claimItems.managerActionBy.emergency',

            'claimItems.directorActionBy.personal',
            'claimItems.directorActionBy.contact',
            'claimItems.directorActionBy.employment.office',
            'claimItems.directorActionBy.employment.position',
            'claimItems.directorActionBy.employment.department',
            'claimItems.directorActionBy.emergency',
        ]);

        return self::response(new ClaimHeaderResource($claim_header));
    }

    private function sendApplicantEmail($claim_header, $type = 'director')
    {
        $is_rejected = $claim_header->claimItems()->where('manager_approved', StatusCodeConstants::INACTIVE)->exists()
            || ($type == 'director' && $claim_header->claimItems()->where('director_approved', StatusCodeConstants::INACTIVE)->exists());

        $accountants = User::whereHas('employment', function ($query) {
            $query->where('is_accountant', '=', StatusCodeConstants::ACTIVE);
        })
            ->where('is_active', StatusCodeConstants::ACTIVE)
            ->get();

        $data = [
            'name' => trim(($claim_header->user->personal?->first_name ?? '') . ' ' . ($claim_header->user->personal?->last_name ?? '')) ?: $claim_header->user->email,
            'applicant_name' => trim(($claim_header->user->personal?->first_name ?? '') . ' ' . ($claim_header->user->personal?->last_name ?? '')) ?: $claim_header->user->email,
            'applicant_email' => $claim_header->user->email,
            'applicant_phone_number' => $claim_header->user->contact?->phone_number,
            'submitted_at' => self::currentDateTime()->format('Y-m-d h:i:s A'),
            'subject' => $is_rejected ? 'PE Portal - Claim Rejected' : 'PE Portal - Claim Approved',
            'title' => $is_rejected ? 'Claim Rejected' : 'Claim Approved',
            'status_text' => $is_rejected ? 'rejected' : 'approved',
            'footer_message' => 'Please log in to PE Portal to view the claim application.',
            'claim_header' => $claim_header,
            'claim_items' => $claim_header->claimItems()->get(),
            'total_amount' => $claim_header->claimItems()->where('director_approved', StatusCodeConstants::ACTIVE)->sum('amount'),
            'show_item_status' => true,
            'is_applicant_notification' => true,
        ];

        if ($is_rejected)
        {
            PersonalEmailMailer::send($claim_header->user, new ClaimApplicationMail($data));
        }
        else
        {
            PersonalEmailMailer::send($claim_header->user, new ClaimApplicationMail($data), $accountants);
        }
    }

    public function exportExcel(ClaimHeaderIndexRequest $request)
    {
        $claim_header = ClaimHeader::with([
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

            'managerReviewedBy.personal',
            'managerReviewedBy.contact',
            'managerReviewedBy.employment.office',
            'managerReviewedBy.employment.position',
            'managerReviewedBy.employment.department',
            'managerReviewedBy.emergency',

            'directorReviewedBy.personal',
            'directorReviewedBy.contact',
            'directorReviewedBy.employment.office',
            'directorReviewedBy.employment.position',
            'directorReviewedBy.employment.department',
            'directorReviewedBy.emergency',

            'claimItems.managerActionBy.personal',
            'claimItems.managerActionBy.contact',
            'claimItems.managerActionBy.employment.office',
            'claimItems.managerActionBy.employment.position',
            'claimItems.managerActionBy.employment.department',
            'claimItems.managerActionBy.emergency',

            'claimItems.directorActionBy.personal',
            'claimItems.directorActionBy.contact',
            'claimItems.directorActionBy.employment.office',
            'claimItems.directorActionBy.employment.position',
            'claimItems.directorActionBy.employment.department',
            'claimItems.directorActionBy.emergency',
        ])->active();

        $claim_header = $this->claim_header_filter->apply($request, $request->size ?? 1000, $claim_header);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $title = 'Claim Listing';

        if ($request->created_at_from && $request->created_at_to)
        {
            $title = 'Claim Listing submitted from ' . $request->created_at_from . ' to ' . $request->created_at_to;
        }

        $sheet->mergeCells('A1:R1');
        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1:R1')->getAlignment()->setHorizontal('center');

        $sheet->setCellValue('A3', 'No.');
        $sheet->setCellValue('B3', 'Applicant Name');
        $sheet->setCellValue('C3', 'Email');
        $sheet->setCellValue('D3', 'Company Email');
        $sheet->setCellValue('E3', 'Phone Number');
        $sheet->setCellValue('F3', 'Department');
        $sheet->setCellValue('G3', 'Position');
        $sheet->setCellValue('H3', 'Office');
        $sheet->setCellValue('I3', 'Claim Title');
        $sheet->setCellValue('J3', 'Start Date');
        $sheet->setCellValue('K3', 'End Date');
        $sheet->setCellValue('L3', 'Total Amount');
        $sheet->setCellValue('M3', 'Items');
        $sheet->setCellValue('N3', 'Submitted Date');
        $sheet->setCellValue('O3', 'Manager Reviewed');
        $sheet->setCellValue('P3', 'Manager Reviewed At');
        $sheet->setCellValue('Q3', 'Director Reviewed');
        $sheet->setCellValue('R3', 'Director Reviewed At');
        $sheet->getStyle('A3:R3')->getFont()->setBold(true);

        $row = 4;

        foreach($claim_header as $key => $item)
        {
            $claim_items = $item->claimItems->map(function($claim_item) {
                $manager_status = $claim_item->manager_action_at ? ($claim_item->manager_approved ? 'Manager Approved' : 'Manager Rejected') : 'Manager Pending';
                $director_status = $claim_item->director_action_at ? ($claim_item->director_approved ? 'Director Approved' : 'Director Rejected') : 'Director Pending';

                return $claim_item->name . ' - ' . $claim_item->amount . ' (' . $manager_status . ', ' . $director_status . ')';
            })->implode(', ');

            $sheet->setCellValue('A' . $row, ($claim_header->firstItem() ?? 1) + $key);
            $sheet->setCellValue('B' . $row, trim(($item->user->personal?->first_name ?? '') . ' ' . ($item->user->personal?->last_name ?? '')) ?: $item->user->email);
            $sheet->setCellValue('C' . $row, $item->user->email);
            $sheet->setCellValue('D' . $row, $item->user->contact?->personal_email);
            $sheet->setCellValue('E' . $row, $item->user->contact?->phone_number);
            $sheet->setCellValue('F' . $row, $item->user->employment?->department?->name);
            $sheet->setCellValue('G' . $row, $item->user->employment?->position?->name);
            $sheet->setCellValue('H' . $row, $item->user->employment?->office?->name);
            $sheet->setCellValue('I' . $row, $item->name);
            $sheet->setCellValue('J' . $row, $item->start_date ? $item->start_date->format('Y-m-d') : null);
            $sheet->setCellValue('K' . $row, $item->end_date ? $item->end_date->format('Y-m-d') : null);
            $sheet->setCellValue('L' . $row, $item->total_amount);
            $sheet->setCellValue('M' . $row, $claim_items);
            $sheet->setCellValue('N' . $row, $item->created_at ? $item->created_at->format('Y-m-d h:i:s A') : null);
            $sheet->setCellValue('O' . $row, $item->manager_reviewed_at ? 'Reviewed' : 'Pending');
            $sheet->setCellValue('P' . $row, $item->manager_reviewed_at ? $item->manager_reviewed_at->format('Y-m-d h:i:s A') : null);
            $sheet->setCellValue('Q' . $row, $item->director_reviewed_at ? 'Reviewed' : 'Pending');
            $sheet->setCellValue('R' . $row, $item->director_reviewed_at ? $item->director_reviewed_at->format('Y-m-d h:i:s A') : null);

            $row++;
        }

        foreach(range('A', 'R') as $column)
        {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        $filename = 'claim_headers_' . self::currentDateTime()->format('YmdHis') . '.xlsx';

        return response()->streamDownload(function() use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
