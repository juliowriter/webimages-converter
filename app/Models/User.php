<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'locale', 'preferences'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'preferences' => 'array',
        ];
    }

    public function isBlocked(): bool
    {
        return $this->status === 'blocked';
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function images(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(Image::class, Batch::class);
    }

    public function presets(): HasMany
    {
        return $this->hasMany(Preset::class);
    }

    public function tayonConnections(): HasMany
    {
        return $this->hasMany(TayonConnection::class);
    }

    /**
     * Delete the account and its files. Batches go through Eloquent so Batch::deleting removes
     * their folders (a plain delete relies on the database cascade, which skips model events).
     */
    public function deleteWithFiles(): void
    {
        $this->batches()->get()->each->delete();
        $this->delete();
    }
}
