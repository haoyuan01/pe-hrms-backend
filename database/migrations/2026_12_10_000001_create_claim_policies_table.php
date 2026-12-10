<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_policies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('manager_rejection_rule')->default('any_rejected');
            $table->string('manager_rejection_action')->default('reject_claim');
            $table->string('director_rejection_rule')->default('any_rejected');
            $table->boolean('notify_applicant_after_director_review')->default(true);
            $table->boolean('notify_accountants_after_director_approval')->default(true);
            $table->boolean('notify_accountants_after_director_rejection')->default(false);
            $table->boolean('is_active')->default(1);
            $table->string('created_by', 350);
            $table->dateTime('created_at', 6);
            $table->string('updated_by', 350);
            $table->dateTime('updated_at', 6);
            
            $table->index('is_active');
        });

        DB::table('claim_policies')->insert([
            'uuid'                                          => (string) Str::uuid(),
            'manager_rejection_rule'                        => 'any_rejected',
            'manager_rejection_action'                      => 'reject_claim',
            'director_rejection_rule'                       => 'any_rejected',
            'notify_applicant_after_director_review'        => true,
            'notify_accountants_after_director_approval'    => true,
            'notify_accountants_after_director_rejection'   => false,
            'is_active'                                     => true,
            'created_by'                                    => 'system',
            'created_at'                                    => now(),
            'updated_by'                                    => 'system',
            'updated_at'                                    => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_policies');
    }
};
