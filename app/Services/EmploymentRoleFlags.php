<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\UserEmployment;

class EmploymentRoleFlags
{
    public const FIELDS = ['is_manager', 'is_accountant', 'is_director'];

    // Call with validated input. Omitted/null fields preserve existing values.
    public static function updates(array $input, ?UserEmployment $employment): array
    {
        $updates = [];
        $effective = [];
        $changed = false;

        foreach (self::FIELDS as $field) {
            $current = (bool) $employment?->getAttribute($field);
            if (array_key_exists($field, $input) && $input[$field] !== null) {
                $updates[$field] = (bool) $input[$field];
                $changed = $changed || $updates[$field] !== $current;
            }
            $effective[$field] = $updates[$field] ?? $current;
        }

        // Preserve legacy multi-role records when flags have not changed.
        throw_if($changed && count(array_filter($effective)) > 1,
            AppException::class, 'User can only have one position');

        return $updates;
    }
}
