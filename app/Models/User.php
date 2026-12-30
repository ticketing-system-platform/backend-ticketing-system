<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'genres' => 'array',
            'reminders_enabled' => 'boolean',
        ];
    }

    public function favorites(): BelongsToMany
    {
        return $this->belongsToMany(Event::class)->where('status', 'published');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Akun yang dipakai bersama oleh pengunjung situs demo (lihat config/demo.php).
     */
    public function isDemo(): bool
    {
        return config('demo.enabled') && in_array($this->email, config('demo.accounts'), true);
    }

    /**
     * Akun demo tidak punya kotak masuk, jadi tidak diminta memverifikasi emailnya.
     */
    public function hasVerifiedEmail(): bool
    {
        return $this->isDemo() || parent::hasVerifiedEmail();
    }
}
