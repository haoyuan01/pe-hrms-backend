<?php

namespace App\Models;

use App\Constants\StatusCodeConstants;
use App\Traits\HasActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClaimPolicy extends Model
{
    use HasFactory, HasActivityLog;

    protected $table = 'claim_policies';
    public $timestamps = false;

    protected $casts = [
        'notify_applicant_after_director_review' => 'boolean',
        'notify_accountants_after_director_approval' => 'boolean',
        'notify_accountants_after_director_rejection' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime:Y-m-d H:i:s.u',
        'updated_at' => 'datetime:Y-m-d H:i:s.u',
    ];

    protected $fillable = [
        'uuid',
        'manager_rejection_rule',
        'manager_rejection_action',
        'director_rejection_rule',
        'notify_applicant_after_director_review',
        'notify_accountants_after_director_approval',
        'notify_accountants_after_director_rejection',
        'is_active',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
    ];

    public function scopeActive(Builder $query)
    {
        return $query->where('is_active', StatusCodeConstants::ACTIVE);
    }

    public static function current(): self
    {
        return self::active()->firstOrFail();
    }

    public function managerRejectionThresholdReached($claim_header): bool
    {
        $items = $claim_header->claimItems;
        $rejected = $items->filter(fn ($item) => $item->manager_approved === false)->count();

        return $items->isNotEmpty() && ($this->manager_rejection_rule === 'all_rejected'
            ? $rejected === $items->count()
            : $rejected > 0);
    }

    public function directorRejectionThresholdReached($claim_header): bool
    {
        $items = $claim_header->claimItems;
        $rejected = $items->filter(fn ($item) => $item->director_approved === false)->count();

        return $items->isNotEmpty() && ($this->director_rejection_rule === 'all_rejected'
            ? $rejected === $items->count()
            : $rejected > 0);
    }

    public function directorPartiallyApproved($claim_header): bool
    {
        $items = $claim_header->claimItems;
        $rejected = $items->filter(fn ($item) => $item->director_approved === false)->count();

        return $this->director_rejection_rule === 'all_rejected'
            && $rejected > 0
            && $rejected < $items->count();
    }

    public function payableAmount($claim_header)
    {
        return $claim_header->claimItems
            ->filter(fn ($item) => $item->director_approved === true)
            ->sum('amount');
    }
}
