<?php

namespace Tests\Feature;

use App\Filters\ClaimHeaderFilter;
use App\Http\Requests\ClaimHeaderIndexRequest;
use App\Http\Resources\ClaimHeaderResource;
use App\Models\ClaimHeader;
use App\Models\ClaimItem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ClaimHeaderStatusFilterTest extends TestCase
{
    public function test_each_filter_matches_only_its_current_stage_and_resource_status(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        app('db')->purge('sqlite');

        foreach ([new ClaimHeader(), new ClaimItem()] as $model)
        {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach ($model->getFillable() as $column)
                {
                    if (in_array($column, ['is_active', 'manager_approved', 'director_approved'], true))
                    {
                        $table->boolean($column)->nullable();
                    }
                    else
                    {
                        $table->string($column)->nullable();
                    }
                }
            });
        }

        $at = '2026-11-30 09:00:00';
        $pending = [null, false, null, false];
        $manager_approved = [$at, true, null, false];
        $manager_rejected = [$at, false, null, null];
        $director_approved = [$at, true, $at, true];
        $director_rejected = [$at, true, $at, false];

        // Multiple items exercise any/all conditions and partial decisions.
        $cases = [
            ['pending_manager_approval', null, null, [$pending, $pending]],
            ['pending_manager_approval', null, null, [$manager_approved, $pending]],
            ['pending_manager_approval', null, null, [$manager_rejected, $pending]],
            ['pending_manager_reviewed', null, null, [$manager_approved, $manager_approved]],
            ['pending_manager_reviewed', null, null, [$manager_rejected, $manager_approved]],
            ['manager_rejected', $at, null, [$manager_rejected, $manager_approved]],
            ['pending_director_approval', $at, null, [$manager_approved, $manager_approved]],
            ['pending_director_approval', $at, null, [$director_approved, $manager_approved]],
            ['pending_director_approval', $at, null, [$director_rejected, $manager_approved]],
            ['pending_director_review', $at, null, [$director_approved, $director_approved]],
            ['pending_director_review', $at, null, [$director_rejected, $director_approved]],
            ['director_rejected', $at, $at, [$director_rejected, $director_approved]],
            ['director_rejected', $at, $at, [$director_rejected, $manager_approved]],
            ['director_approved', $at, $at, [$director_approved, $director_approved]],
            [null, null, null, []],
            [null, $at, $at, []],
            [null, $at, null, [[$at, true, null, null], [null, true, null, null]]],
            [null, $at, $at, [[$at, true, null, true], $director_approved]],
            [null, $at, null, [[$at, null, null, null]]],
        ];

        $expected = [];
        foreach ($cases as $index => [$status, $manager_reviewed_at, $director_reviewed_at, $items])
        {
            $uuid = 'claim-' . $index;
            $header_id = DB::table('claim_headers')->insertGetId([
                'uuid' => $uuid,
                'manager_reviewed_at' => $manager_reviewed_at,
                'director_reviewed_at' => $director_reviewed_at,
                'is_active' => true,
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            foreach ($items as $item)
            {
                DB::table('claim_items')->insert(array_merge(array_combine([
                    'manager_action_at', 'manager_approved', 'director_action_at', 'director_approved',
                ], $item), [
                    'claim_header_id' => $header_id,
                    'is_active' => true,
                ]));
            }

            // Inactive undecided/rejected items must not affect any stage.
            foreach ([$pending, $manager_rejected, $director_rejected] as $item)
            {
                DB::table('claim_items')->insert(array_merge(array_combine([
                    'manager_action_at', 'manager_approved', 'director_action_at', 'director_approved',
                ], $item), [
                    'claim_header_id' => $header_id,
                    'is_active' => false,
                ]));
            }

            $claim = ClaimHeader::with('claimItems')->findOrFail($header_id);
            $data = (new ClaimHeaderResource($claim))->resolve(Request::create('/'));
            $this->assertSame($status, $data['status'], $uuid);

            if ($status !== null)
            {
                $expected[$status][] = $uuid;
            }
        }

        foreach ($expected as $status => $uuids)
        {
            $request = Request::create('/', 'GET', ['status' => $status]);
            $this->assertFalse(Validator::make($request->all(), (new ClaimHeaderIndexRequest())->rules())->fails());
            $results = (new ClaimHeaderFilter())->apply($request, 100, ClaimHeader::with('claimItems')->active());
            $this->assertEqualsCanonicalizing($uuids, $results->pluck('uuid')->all(), $status);

            foreach ($results as $claim)
            {
                $data = (new ClaimHeaderResource($claim))->resolve($request);
                $this->assertSame($status, $data['status'], $claim->uuid);
            }
        }
    }
}
