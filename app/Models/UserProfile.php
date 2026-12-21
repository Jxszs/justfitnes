<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['display_name', 'birth_year', 'sex', 'height_cm', 'bio'])]
class UserProfile extends Model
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
        return ['birth_year' => 'integer', 'height_cm' => 'float'];
    }
}
