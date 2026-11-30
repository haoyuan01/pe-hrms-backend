<?php

namespace Tests\Feature;

use App\Filters\LeaveRequestFilter;
use App\Http\Requests\LeaveRequestIndexRequest;
use App\Http\Resources\LeaveRequestResource;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class LeaveRequestStatusFilterTest extends TestCase
{
    public function test_status_filters_use_action_timestamps_and_preserve_listing_visibility(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        app('db')->purge('sqlite');

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->string('uuid');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('handover_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at');
            $table->timestamp('updated_at');

            foreach (['handover', 'manager', 'director'] as $stage)
            {
                $table->timestamp($stage . '_action_at')->nullable();
                $table->boolean($stage . '_approved')->nullable();
            }
        });

        $user = new User();
        $user->id = 1;
        $user->setRelation('employment', null);
        Auth::shouldReceive('user')->andReturn($user);

        // Include stale/default flags without actions: timestamps determine
        // whether a decision has actually been made.
        $states = [
            'pending_handover_approved' => [null, false, null, false, null, false],
            'handover_rejected' => [now(), false, null, null, null, null],
            'pending_manager_approved' => [now(), true, null, false, null, false],
            'manager_rejected' => [now(), true, now(), false, null, null],
            'pending_director_approved' => [now(), true, now(), true, null, false],
            'director_rejected' => [now(), true, now(), true, now(), false],
            'director_approved' => [now(), true, now(), true, now(), true],
        ];

        $states = array_merge($states, [
            'pending_manager_approved:no-handover' => [null, null, null, false, null, false],
            'manager_rejected:no-handover' => [null, null, now(), false, null, null],
            'pending_director_approved:no-handover' => [null, null, now(), true, null, false],
            'director_rejected:no-handover' => [null, null, now(), true, now(), false],
            'director_approved:no-handover' => [null, null, now(), true, now(), true],
            'pending_director_approved:stale-handover-rejection' => [now(), false, now(), true, null, null],
            'director_approved:stale-manager-rejection' => [now(), true, now(), false, now(), true],
        ]);

        foreach ($states as $case => $state)
        {
            $status = explode(':', $case)[0];
            $attributes = array_combine([
                'handover_action_at', 'handover_approved',
                'manager_action_at', 'manager_approved',
                'director_action_at', 'director_approved',
            ], $state);

            foreach ([1, 2] as $user_id)
            {
                DB::table('leave_requests')->insert(array_merge($attributes, [
                    'uuid' => $case . '-' . $user_id,
                    'handover_by' => str_contains($case, 'no-handover') ? null : 3,
                    'user_id' => $user_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
            }

            $leave_request = LeaveRequest::where('uuid', $case . '-1')->firstOrFail();
            $data = (new LeaveRequestResource($leave_request))->resolve(Request::create('/'));

            $this->assertSame($status, $data['status']);
            $this->assertArrayNotHasKey('manager_approved_definition', $data);
            $this->assertArrayNotHasKey('director_approved_definition', $data);
        }

        $expected = [];
        foreach ($states as $case => $state)
        {
            $expected[explode(':', $case)[0]][] = $case;
        }

        foreach ($expected as $status => $statuses)
        {
            $request = Request::create('/', 'GET', ['status' => $status]);
            $validator = Validator::make($request->all(), (new LeaveRequestIndexRequest())->rules());
            $this->assertFalse($validator->fails(), $status);

            $results = (new LeaveRequestFilter())->apply($request, 100, LeaveRequest::active());
            foreach ($results as $leave_request)
            {
                $data = (new LeaveRequestResource($leave_request))->resolve($request);
                $this->assertSame($status, $data['status'], $leave_request->uuid);
            }

            $this->assertEqualsCanonicalizing(
                array_map(fn ($value) => $value . '-1', $statuses),
                $results->pluck('uuid')->all(),
                $status,
            );
        }
    }
}
