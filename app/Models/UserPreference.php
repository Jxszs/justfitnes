<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['timezone', 'week_starts_on', 'preferred_weight_unit', 'preferred_distance_unit', 'preferred_body_weight_unit', 'show_seconds'])]
class UserPreference extends Model
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['show_seconds' => 'boolean', 'week_starts_on' => 'integer'];
    }
}
