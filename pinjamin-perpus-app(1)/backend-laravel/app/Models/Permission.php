<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'module',
        'is_admin_only',
    ];

    protected function casts(): array
    {
        return [
            'is_admin_only' => 'boolean',
        ];
    }

    /**
     * Roles granted this permission.
     */
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'permission_role');
    }
}
