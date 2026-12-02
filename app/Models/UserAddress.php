<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $label
 * @property string $recipient_name
 * @property string $phone
 * @property string $line1
 * @property string|null $line2
 * @property string $city
 * @property string|null $state
 * @property string|null $postal_code
 * @property string $country
 * @property string|null $latitude
 * @property string|null $longitude
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'label',
    'recipient_name',
    'phone',
    'line1',
    'line2',
    'city',
    'state',
    'postal_code',
    'country',
    'latitude',
    'longitude',
    'is_default',
])]
class UserAddress extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The snapshot written onto an order. Orders copy these keys instead of
     * referencing the address, so editing an address later never rewrites
     * the history of a placed order.
     *
     * @return array{name: string, line1: string, line2: string|null, city: string, state: string|null, postal_code: string|null, country: string, phone: string}
     */
    public function toShippingAddress(): array
    {
        return [
            'name' => $this->recipient_name,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'city' => $this->city,
            'state' => $this->state,
            'postal_code' => $this->postal_code,
            'country' => $this->country,
            'phone' => $this->phone,
        ];
    }
}
