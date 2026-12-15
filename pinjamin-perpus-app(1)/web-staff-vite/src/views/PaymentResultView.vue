<script setup lang="ts">
/**
 * Halaman hasil pembayaran Midtrans (Snap redirect).
 *
 * Midtrans mengarahkan pelanggan ke `Finish/Unfinished/Error Redirect URL`.
 * Sebelumnya ketiga URL itu tidak punya halaman sehingga muncul 404 setelah
 * membayar. Halaman ini hanya menampilkan status; sumber kebenaran status denda
 * tetap webhook `POST /api/payments/midtrans/webhook`.
 */
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { CheckCircle2, Clock3, XCircle } from 'lucide-vue-next'

type Outcome = 'finish' | 'pending' | 'error'

const route = useRoute()

const outcome = computed<Outcome>(() => {
  const name = String(route.name ?? '')
  if (name === 'PaymentPending') return 'pending'
  if (name === 'PaymentError') return 'error'
  return 'finish'
})

const orderId = computed(() => {
  const value = route.query.order_id
  return typeof value === 'string' && value ? value : null
})

const statusCode = computed(() => {
  const value = route.query.status_code
  return typeof value === 'string' && value ? value : null
})

const content = computed(() => {
  switch (outcome.value) {
    case 'pending':
      return {
        icon: Clock3,
        tone: 'text-amber-600',
        ring: 'bg-amber-50 ring-amber-100',
        title: 'Pembayaran belum selesai',
        body: 'Transaksi belum diterima Midtrans. Kamu bisa melanjutkan pembayaran dari aplikasi atau menu Denda sebelum batas waktu transaksi berakhir.',
      }
    case 'error':
      return {
        icon: XCircle,
        tone: 'text-red-600',
        ring: 'bg-red-50 ring-red-100',
        title: 'Pembayaran gagal',
        body: 'Midtrans menolak atau membatalkan transaksi ini. Silakan buat transaksi baru dari menu Denda, atau bayar langsung di meja perpustakaan.',
      }
    default:
      return {
        icon: CheckCircle2,
        tone: 'text-emerald-600',
        ring: 'bg-emerald-50 ring-emerald-100',
        title: 'Pembayaran diterima',
        body: 'Terima kasih. Status denda diperbarui otomatis setelah notifikasi Midtrans masuk. Bila status belum berubah, buka menu Denda untuk menyegarkan data.',
      }
  }
})
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-10">
    <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
      <div :class="['mx-auto flex h-16 w-16 items-center justify-center rounded-full ring-8', content.ring]">
        <component :is="content.icon" :class="['h-8 w-8', content.tone]" />
      </div>

      <h1 class="mt-5 text-xl font-bold text-slate-900">{{ content.title }}</h1>
      <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ content.body }}</p>

      <dl v-if="orderId || statusCode" class="mt-5 space-y-1 rounded-xl bg-slate-50 px-4 py-3 text-left text-xs text-slate-600">
        <div v-if="orderId" class="flex justify-between gap-3">
          <dt class="text-slate-500">Order ID</dt>
          <dd class="font-mono break-all text-slate-800">{{ orderId }}</dd>
        </div>
        <div v-if="statusCode" class="flex justify-between gap-3">
          <dt class="text-slate-500">Status</dt>
          <dd class="font-mono text-slate-800">{{ statusCode }}</dd>
        </div>
      </dl>

      <p class="mt-6 text-xs text-slate-400">
        Halaman ini boleh ditutup. Pembayaran tercatat lewat notifikasi resmi Midtrans.
      </p>
    </div>
  </div>
</template>
