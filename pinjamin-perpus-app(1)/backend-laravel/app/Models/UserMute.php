<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserMute extends Model
{
    use HasFactory;

    protected $table = 'user_mutes';

    public $timestamps = false;

    protected $fillable = [
        'muter_id',
        'muted_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function muter()
    {
        return $this->belongsTo(User::class, 'muter_id');
    }

    public function muted()
    {
        return $this->belongsTo(User::class, 'muted_id');
    }
}
