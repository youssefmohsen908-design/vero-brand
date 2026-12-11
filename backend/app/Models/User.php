<?php

namespace App\Models;

use App\Support\Phone;
use App\Support\EmailCodes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    // role and is_admin are deliberately not mass-assignable.
    protected $fillable = ['name', 'password', 'phone', 'address', 'email'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_admin' => 'boolean', 'locked_at' => 'datetime', 'email_verified_locally' => 'boolean'];
    }

    /** Phone numbers are always stored in their canonical form (see App\Support\Phone). */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : Phone::normalize($value));
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function hasRealVerifiedEmail(): bool
    {
        return $this->email !== null && $this->email_verified_at !== null && ! $this->email_verified_locally;
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->hasRealVerifiedEmail() || ($this->email_verified_at !== null && $this->email_verified_locally
            && EmailCodes::transport(EmailCodes::VERIFY) === 'local_log');
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin || $this->role === 'admin';
    }

    public function isStaff(): bool
    {
        return $this->isAdmin() || in_array($this->role ?? 'customer', config('vero.staff_roles', []), true);
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        $permissions = config('vero.roles.' . ($this->role ?? 'customer'), []);

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }
}
