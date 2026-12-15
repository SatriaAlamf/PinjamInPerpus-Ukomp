<?php

namespace App\Http\Middleware;

use App\Models\Member;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveMember
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $authUser = $request->user();

        if (! $authUser) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // Tester bypass hanya tersedia di non-produksi (F-03).
        if ($authUser instanceof User && $authUser->isTester() && User::testerEnabled()) {
            // Resolve Member profile so controllers expecting Member model (e.g. $request->user()->borrowings()) work
            $member = $authUser->member ?: Member::where('user_id', $authUser->id)->first();
            if (! $member) {
                $member = Member::create([
                    'user_id' => $authUser->id,
                    'member_id' => 'TEST'.str_pad($authUser->id, 4, '0', STR_PAD_LEFT),
                    'name' => $authUser->name,
                    'email' => $authUser->email,
                    'phone' => $authUser->phone,
                    'type' => 'Umum',
                    'account_type' => 'member',
                    'status' => 'active',
                    'is_blocked_by_fine' => false,
                    'fines' => 0,
                ]);
            }
            $request->setUserResolver(function () use ($member) {
                return $member;
            });

            return $next($request);
        }

        // Handle if user is User model or Member model
        if ($authUser instanceof User) {
            $member = $authUser->member ?: Member::where('user_id', $authUser->id)->first();
        } else {
            $member = $authUser;
        }

        // Semua controller mobile member memakai model Member ($request->user()->borrowings()),
        // sedangkan token Sanctum diterbitkan untuk User. Resolver WAJIB dipasang sebelum
        // gerbang izin di bawah: jalur "boleh saat diblokir" dulu memanggil $next() tanpa
        // memindahkan resolver sehingga controller memanggil User::borrowings() → 500.
        if ($member) {
            $request->setUserResolver(function () use ($member) {
                return $member;
            });
        }

        if ($member && $member->is_blocked_by_fine) {
            // Diblokir karena denda: tetap boleh MELIHAT data sendiri, mengajukan
            // pengembalian (buku harus bisa kembali), dan MENYIAPKAN/MELUNASI
            // pembayaran denda — tanpa ini anggota terjebak: diminta melunasi denda
            // tetapi endpoint pembayarannya sendiri ikut diblokir.
            $allowedWhenBlocked =
                ($request->isMethod('GET') && (
                    $request->is('api/mobile/fines*') ||
                    $request->is('api/mobile/borrowings*')
                )) ||
                $request->is('api/mobile/fines/*/pay-midtrans') ||
                $request->is('api/mobile/borrowings/*/request-return');

            if (! $allowedWhenBlocked) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun Anda diblokir otomatis karena denda belum dibayar. Silakan selesaikan pembayaran denda terlebih dahulu.',
                ], 403);
            }

            return $next($request);
        }

        if (! $member || ! $member->canUseMemberFeatures()) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur ini hanya untuk member aktif. Silakan ajukan menjadi member terlebih dahulu di halaman profil.',
            ], 403);
        }

        return $next($request);
    }
}
