<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_id',
        'email_enabled',
        'push_enabled',
        'in_app_enabled',
        'quiet_hours_start',
        'quiet_hours_end',
        'time_zone',
    ];

    protected function casts(): array
    {
        return [
            'email_enabled' => 'boolean',
            'push_enabled' => 'boolean',
            'in_app_enabled' => 'boolean',
        ];
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }
}
