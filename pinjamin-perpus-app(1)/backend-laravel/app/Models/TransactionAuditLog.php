<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Log audit append-only untuk transaksi bisnis.
 *
 * Berbeda dari StaffActivityLog yang mencatat aksi manajemen akun staf,
 * model ini mencatat mutasi sirkulasi, denda, dan keanggotaan beserta
 * pelaku dan kanalnya.
 *
 * Sengaja TIDAK memakai timestamps() penuh: hanya created_at, karena
 * baris log tidak boleh diubah setelah ditulis.
 */
class TransactionAuditLog extends Model
{
    /** Kanal asal aksi. */
    public const CHANNEL_WEB_STAFF = 'web_staff';

    public const CHANNEL_MOBILE = 'mobile';

    public const CHANNEL_SYSTEM = 'system';

    /** Jenis pelaku. */
    public const ACTOR_STAFF = 'staff';

    public const ACTOR_MEMBER = 'member';

    /** Akun mobile yang belum menjadi anggota (Guest) untuk aksi sosial. */
    public const ACTOR_USER = 'user';

    public const ACTOR_SYSTEM = 'system';

    public $timestamps = false;

    protected $fillable = [
        'actor_type',
        'actor_id',
        'channel',
        'action',
        'subject_type',
        'subject_id',
        'before',
        'after',
        'ip',
        'user_agent',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Relasi longgar ke tabel users (pelaku staff).
     */
    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Scope: hanya log dari kanal tertentu.
     */
    public function scopeChannel($query, string $channel)
    {
        return $query->where('channel', $channel);
    }

    /**
     * Scope: hanya log untuk subjek tertentu.
     */
    public function scopeForSubject($query, string $type, int $id)
    {
        return $query->where('subject_type', $type)->where('subject_id', $id);
    }
}
