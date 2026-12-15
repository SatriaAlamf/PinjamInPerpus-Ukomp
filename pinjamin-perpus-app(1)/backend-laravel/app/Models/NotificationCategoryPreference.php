<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationCategoryPreference extends Model
{
    public const CATEGORIES = ['community', 'library', 'system'];

    protected $fillable = [
        'user_id',
        'category',
        'in_app',
        'push',
        'email',
    ];

    protected $casts = [
        'in_app' => 'boolean',
        'push' => 'boolean',
        'email' => 'boolean',
    ];

    /**
     * @return array{in_app:bool,push:bool,email:bool}
     */
    public static function defaults(string $category): array
    {
        return match ($category) {
            'community' => ['in_app' => true, 'push' => true, 'email' => false],
            'library' => ['in_app' => true, 'push' => true, 'email' => true],
            default => ['in_app' => true, 'push' => false, 'email' => true],
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
