<?php

namespace Tests\Feature;

use App\Http\Requests\LeaveEntitlementUpdateRequest;
use App\Models\LeaveEntitlement;
use App\Models\LeavePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class LeaveEntitlementBalanceLimitTest extends TestCase
{
    public function test_balance_limit_comes_from_the_entitlements_own_policy(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        app('db')->purge('sqlite');

        Schema::create('leave_policies', function (Blueprint $table) {
            $table->id();
            $table->double('allowed_negative_days')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('leave_entitlements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid');
            $table->unsignedBigInteger('leave_policy_id')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Model::withoutEvents(function () {
            $uuid = 'c356521c-d9bd-483b-864f-065bcaec7988';
            $policy = LeavePolicy::create(['allowed_negative_days' => 3]);
            LeaveEntitlement::create(['uuid' => $uuid, 'leave_policy_id' => $policy->id]);

            foreach ([
                [3, -3, true], [3, -3.01, false], [3, -2.5, true], [3, 0, true], [3, 10, true],
                [0, -0.01, false], [0, 0, true], [1.5, -1.5, true], [1.5, -1.51, false],
                [null, -1, false], [null, 0, true],
            ] as [$allowance, $balance, $allowed]) {
                $policy->update(['allowed_negative_days' => $allowance]);
                $request = LeaveEntitlementUpdateRequest::create('/', 'PUT', [
                    'uuid' => $uuid, 'used_days' => 0, 'balance_days' => $balance,
                    // A caller cannot override the policy's actual allowance.
                    'allowed_negative_days' => 999,
                ]);
                $validator = Validator::make($request->all(), $request->rules());
                $this->assertSame($allowed, $validator->passes(), "Allowance {$allowance}, balance {$balance}");
                if (!$allowed) {
                    $this->assertTrue($validator->errors()->has('balance_days'));
                }
            }

            $request = LeaveEntitlementUpdateRequest::create('/', 'PUT', [
                'uuid' => $uuid, 'used_days' => -1, 'balance_days' => 0,
            ]);
            $this->assertTrue(Validator::make($request->all(), $request->rules())->errors()->has('used_days'));
        });
    }
}
