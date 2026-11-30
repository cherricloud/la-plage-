<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * What each role may do. Owners (is_owner) may do everything on every property.
     */
    public const ROLE_ABILITIES = [
        'manager' => ['view', 'reservations', 'front_desk', 'rates', 'housekeeping', 'payments', 'refunds', 'invoices', 'reports', 'channels'],
        'front_desk' => ['view', 'reservations', 'front_desk', 'housekeeping', 'payments', 'invoices'],
        'housekeeping' => ['view', 'housekeeping'],
        'accountant' => ['view', 'invoices', 'reports'],
    ];

    protected $fillable = ['name', 'email', 'phone', 'password', 'is_owner', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_owner' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class)->withPivot('role')->withTimestamps();
    }

    /** Property ids this user may see. */
    public function propertyIds(): array
    {
        return $this->is_owner
            ? Property::pluck('id')->all()
            : $this->properties()->pluck('properties.id')->all();
    }

    public function roleAt(int $propertyId): ?string
    {
        if ($this->is_owner) {
            return 'owner';
        }

        return $this->properties()->where('properties.id', $propertyId)->first()?->pivot->role;
    }

    public function canAt(string $ability, int $propertyId): bool
    {
        $role = $this->roleAt($propertyId);

        return $role === 'owner' || in_array($ability, self::ROLE_ABILITIES[$role] ?? [], true);
    }
}
