<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Http\Controllers\BE\UserController;
use App\Http\Controllers\BE\UserEmploymentController;
use App\Http\Requests\UserEmploymentUpdateRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Models\User;
use App\Models\UserEmployment;
use App\Services\EmploymentRoleFlags;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class EmploymentRoleFlagsTest extends TestCase
{
    public function test_both_update_controllers_preserve_omitted_flags_and_save_explicit_changes(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        app('db')->purge('sqlite');

        foreach (['User', 'UserEmployment', 'UserPersonal', 'UserContact', 'UserEmergency',
            'UserCertificate', 'UserMedicalCertificate', 'Role'] as $name) {
            $class = 'App\\Models\\' . $name;
            $model = new $class();
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach ($model->getFillable() as $column) {
                    $table->string($column)->nullable();
                }
            });
        }
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('model_id');
            $table->string('model_type');
        });

        Auth::shouldReceive('user')->andReturn(new User(['uuid' => 'editor']));

        Model::withoutEvents(function () {
            $user = User::create(['uuid' => 'target', 'email' => 'target@example.com', 'is_active' => 1]);
            UserEmployment::create(['uuid' => 'employment', 'user_id' => $user->id, 'is_active' => 1]);

            foreach ([false, true] as $nested) {
                foreach (EmploymentRoleFlags::FIELDS as $selected) {
                    $initial = array_fill_keys(EmploymentRoleFlags::FIELDS, 0);
                    $initial[$selected] = 1;
                    DB::table('user_employments')->where('user_id', $user->id)->update($initial);

                    // Account save or admin employment save with no checkbox edits.
                    $this->saveEmployment($nested, ['joined_date' => '2026-12-02']);
                    $this->assertFlags($user->id, $initial);

                    // Explicit multipart-style "0" must still clear the checkbox.
                    $this->saveEmployment($nested, [$selected => '0']);
                    $this->assertFlags($user->id, array_fill_keys(EmploymentRoleFlags::FIELDS, 0));

                    // Each flag, including General Manager, must be writable.
                    $this->saveEmployment($nested, [$selected => '1']);
                    $this->assertFlags($user->id, $initial);
                }

                $this->saveEmployment($nested, ['is_director' => '0', 'is_manager' => '1']);
                $this->assertFlags($user->id, ['is_manager' => 1, 'is_accountant' => 0, 'is_director' => 0]);
            }
        });
    }

    private function saveEmployment(bool $nested, array $fields): void
    {
        if ($nested) {
            $request = UserUpdateRequest::create('/', 'PUT', [
                'email' => 'target@example.com', 'employment' => $fields,
            ]);
            $rules = ['employment' => 'array'];
            foreach (EmploymentRoleFlags::FIELDS as $field) {
                $rules['employment.' . $field] = ['nullable', 'boolean'];
            }
            $request->setValidator(Validator::make($request->all(), $rules));
            app(UserController::class)->update($request, 'target');
        } else {
            $request = UserEmploymentUpdateRequest::create('/', 'PUT', ['user_uuid' => 'target', ...$fields]);
            $rules = [];
            foreach (EmploymentRoleFlags::FIELDS as $field) {
                $rules[$field] = ['nullable', 'boolean'];
            }
            $request->setValidator(Validator::make($request->all(), $rules));
            app(UserEmploymentController::class)->update($request);
        }
    }

    private function assertFlags(int $userId, array $expected): void
    {
        $employment = UserEmployment::where('user_id', $userId)->firstOrFail();
        foreach ($expected as $flag => $value) {
            $this->assertSame((bool) $value, $employment->getAttribute($flag), $flag);
        }
    }

    public function test_partial_updates_cannot_enable_a_second_role(): void
    {
        $this->expectException(AppException::class);
        EmploymentRoleFlags::updates(['is_accountant' => true], new UserEmployment(['is_manager' => true]));
    }

    public function test_omitted_and_null_flags_do_not_clear_legacy_multi_role_records(): void
    {
        $employment = new UserEmployment(['is_manager' => true, 'is_accountant' => true, 'is_director' => true]);
        $this->assertSame([], EmploymentRoleFlags::updates([], $employment));
        $this->assertSame([], EmploymentRoleFlags::updates(['is_manager' => null], $employment));
        $this->assertSame([], EmploymentRoleFlags::updates([], null));
    }
}
