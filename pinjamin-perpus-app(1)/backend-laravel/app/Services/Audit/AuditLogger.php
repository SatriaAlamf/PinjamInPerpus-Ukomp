<?php

namespace App\Services\Audit;

use App\Models\Member;
use App\Models\TransactionAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Penulis tunggal transaction_audit_logs.
 *
 * Semua mutasi sirkulasi, denda, dan keanggotaan WAJIB lewat service ini
 * agar jejak audit tidak berlubang. Dipanggil di dalam transaksi bisnis
 * supaya log dan perubahannya commit bersama.
 */
class AuditLogger
{
    private const MAX_USER_AGENT = 255;

    /**
     * Catat satu aksi audit.
     *
     * @param  string  $action  Format domain.verb, mis. 'borrowing.created'
     * @param  Model|null  $subject  Model yang terdampak
     * @param  array<string,mixed>|null  $before  Snapshot sebelum perubahan
     * @param  array<string,mixed>|null  $after  Snapshot sesudah perubahan
     * @param  Model|null  $actor  Pelaku eksplisit; null = ambil dari guard aktif
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?string $notes = null,
        ?string $channel = null,
        ?Model $actor = null,
    ): TransactionAuditLog {
        [$actorType, $actorId] = $this->resolveActor($actor);

        $request = $this->currentRequest();

        return TransactionAuditLog::create([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'channel' => $channel ?? $this->resolveChannel($request, $actorType),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => $request?->ip(),
            'user_agent' => $this->trimUserAgent($request?->userAgent()),
            'notes' => $notes,
            'created_at' => now(),
        ]);
    }

    /**
     * Tentukan pelaku.
     *
     * Pelaku eksplisit selalu menang atas guard aktif: service sirkulasi
     * menerima aktor sebagai parameter, dan pada konteks non-HTTP
     * (console/queue/test) tidak ada guard yang bisa dibaca sama sekali.
     *
     * @return array{0:string,1:int|null}
     */
    private function resolveActor(?Model $actor = null): array
    {
        if ($actor instanceof User) {
            if ($actor->role === 'member') {
                return [TransactionAuditLog::ACTOR_MEMBER, $actor->id];
            }

            if ($actor->role === 'guest') {
                return [TransactionAuditLog::ACTOR_USER, $actor->id];
            }

            return [TransactionAuditLog::ACTOR_STAFF, $actor->id];
        }

        if ($actor instanceof Member) {
            return [TransactionAuditLog::ACTOR_MEMBER, $actor->id];
        }

        $user = Auth::user();

        if ($user instanceof User) {
            // Akun mobile Guest (belum anggota) yang melakukan aksi sosial.
            if ($user->role === 'guest') {
                return [TransactionAuditLog::ACTOR_USER, $user->id];
            }

            // Staf yang bertindak di dashboard.
            if ($user->role !== 'member') {
                return [TransactionAuditLog::ACTOR_STAFF, $user->id];
            }

            // Akun mobile yang memakai guard yang sama.
            return [TransactionAuditLog::ACTOR_MEMBER, $user->id];
        }

        if ($user instanceof Member) {
            return [TransactionAuditLog::ACTOR_MEMBER, $user->id];
        }

        return [TransactionAuditLog::ACTOR_SYSTEM, null];
    }

    /**
     * Tentukan kanal asal aksi.
     *
     * Jenis pelaku adalah sinyal terkuat: staf yang menekan tombol di
     * dashboard selalu berarti web_staff, anggota selalu mobile. Prefix
     * rute hanya dipakai sebagai cadangan saat pelaku tidak diketahui.
     */
    private function resolveChannel(?Request $request, string $actorType): string
    {
        if ($actorType === TransactionAuditLog::ACTOR_STAFF) {
            return TransactionAuditLog::CHANNEL_WEB_STAFF;
        }

        if ($actorType === TransactionAuditLog::ACTOR_MEMBER || $actorType === TransactionAuditLog::ACTOR_USER) {
            return TransactionAuditLog::CHANNEL_MOBILE;
        }

        if ($request === null) {
            return TransactionAuditLog::CHANNEL_SYSTEM;
        }

        if ($request->is('api/mobile/*') || $request->is('mobile/*')) {
            return TransactionAuditLog::CHANNEL_MOBILE;
        }

        if ($request->user() !== null) {
            return TransactionAuditLog::CHANNEL_WEB_STAFF;
        }

        return TransactionAuditLog::CHANNEL_SYSTEM;
    }

    private function currentRequest(): ?Request
    {
        try {
            return app('request');
        } catch (\Throwable) {
            return null;
        }
    }

    private function trimUserAgent(?string $agent): ?string
    {
        if ($agent === null) {
            return null;
        }

        return mb_substr($agent, 0, self::MAX_USER_AGENT);
    }
}
