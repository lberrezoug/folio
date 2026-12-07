<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Personal data processing entered in the register (law 18-07).
 *
 * @property int $id
 * @property string $name
 * @property string $purpose
 * @property string $legal_basis
 * @property string $data_subjects
 * @property string $data_categories
 * @property string $recipients
 * @property string $retention
 * @property string|null $security_measures
 * @property string|null $transfers
 */
#[Fillable([
    'name', 'purpose', 'legal_basis', 'data_subjects', 'data_categories',
    'recipients', 'retention', 'security_measures', 'transfers',
])]
class ProcessingActivity extends Model
{
    use LogsModelActivity, SoftDeletes;

    /** @var list<string> */
    protected array $sensitiveAttributes = [];
}
