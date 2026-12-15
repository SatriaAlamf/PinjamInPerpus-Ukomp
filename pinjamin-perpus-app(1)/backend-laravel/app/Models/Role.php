<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'description',
        'is_system',
        'is_admin',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_admin' => 'boolean',
        ];
    }

    /**
     * Permissions granted to this role.
     */
    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'permission_role');
    }

    /**
     * Staff accounts using this role.
     */
    public function users()
    {
        return $this->hasMany(User::class, 'role_id');
    }

    /**
     * Super administrator role (full access bypass).
     */
    public function isSuperAdminRole(): bool
    {
        return (bool) $this->is_admin;
    }
}
