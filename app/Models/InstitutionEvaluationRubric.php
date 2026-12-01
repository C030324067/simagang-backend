<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class InstitutionEvaluationRubric extends Model
{
    protected $fillable = [
        'institution_key',
        'institution_name',
        'criteria',
        'grade_scale',
    ];

    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'grade_scale' => 'array',
        ];
    }

    public static function keyFor(string $institutionName): string
    {
        return Str::lower(Str::squish($institutionName));
    }
}
