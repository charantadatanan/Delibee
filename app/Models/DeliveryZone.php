<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $city
 * @property int $fee_minor
 * @property string $currency
 * @property bool $is_active
 * @property array<string, mixed>|null $boundary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'city', 'fee_minor', 'currency', 'is_active', 'boundary'])]
class DeliveryZone extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fee_minor' => 'integer',
            'is_active' => 'boolean',
            'boundary' => 'array',
        ];
    }
}
