<script setup lang="ts">
/** Ringkasan sebelum checkout + hasil (receipt) setelah berhasil. */
import { computed } from 'vue'
import { CheckCircle2, Loader2 } from 'lucide-vue-next'
import type { BasketItem } from '@/types/circulation'

export interface CheckoutReceipt {
  batch: string
  due_date: string | null
  items: { copy_code: string | null; title: string }[]
  replay: boolean
}

const props = defineProps<{
  items: BasketItem[]
  memberName?: string
  quotaLabel?: string
  dueDatePreview?: string | null
  canSubmit: boolean
  submitting?: boolean
  blockedReason?: string | null
  receipt?: CheckoutReceipt | null
}>()

const emit = defineEmits<{ submit: []; reset: [] }>()

const total = computed(() => props.items.length)
</script>

<template>
  <div class="rounded-2xl border border-gray-200 bg-white p-4" aria-live="polite">
    <!-- Hasil -->
    <template v-if="receipt">
      <div class="flex items-center gap-2 text-emerald-700">
        <CheckCircle2 class="h-5 w-5" />
        <p class="text-sm font-semibold">Peminjaman selesai</p>
      </div>
      <dl class="mt-3 space-y-1 text-sm text-gray-600">
        <div class="flex justify-between gap-3">
          <dt>Anggota</dt>
          <dd class="font-medium text-gray-900">{{ memberName }}</dd>
        </div>
        <div class="flex justify-between gap-3">
          <dt>Batch</dt>
          <dd class="font-mono text-xs text-gray-700">{{ receipt.batch.slice(0, 12) }}…</dd>
        </div>
        <div class="flex justify-between gap-3">
          <dt>Jatuh tempo</dt>
          <dd class="font-medium text-gray-900">{{ receipt.due_date ?? '—' }}</dd>
        </div>
      </dl>
      <ul class="mt-3 space-y-1 rounded-xl bg-gray-50 px-3 py-2 text-xs text-gray-600">
        <li v-for="item in receipt.items" :key="item.copy_code ?? item.title">
          <span class="font-mono">{{ item.copy_code ?? '—' }}</span> · {{ item.title }}
        </li>
      </ul>
      <button
        type="button"
        class="mt-4 w-full rounded-xl border border-gray-200 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
        @click="emit('reset')"
      >
        Transaksi baru
      </button>
    </template>

    <!-- Ringkasan -->
    <template v-else>
      <p class="text-sm font-semibold text-gray-900">Ringkasan</p>
      <dl class="mt-3 space-y-1 text-sm text-gray-600">
        <div class="flex justify-between gap-3">
          <dt>Anggota</dt>
          <dd class="font-medium text-gray-900">{{ memberName || 'Belum dipilih' }}</dd>
        </div>
        <div v-if="quotaLabel" class="flex justify-between gap-3">
          <dt>Kuota</dt>
          <dd class="text-gray-900">{{ quotaLabel }}</dd>
        </div>
        <div class="flex justify-between gap-3">
          <dt>Jumlah eksemplar</dt>
          <dd class="text-gray-900">{{ total }}</dd>
        </div>
        <div class="flex justify-between gap-3">
          <dt>Jatuh tempo</dt>
          <dd class="font-medium text-gray-900">{{ dueDatePreview || 'Dihitung saat simpan' }}</dd>
        </div>
      </dl>

      <p v-if="blockedReason" class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-700">
        {{ blockedReason }}
      </p>

      <button
        type="button"
        class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-2.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="!canSubmit || submitting"
        @click="emit('submit')"
      >
        <Loader2 v-if="submitting" class="h-4 w-4 animate-spin" />
        {{ submitting ? 'Menyimpan…' : 'Simpan peminjaman' }}
      </button>
      <p class="mt-2 text-xs text-gray-500">
        Transaksi disimpan sekaligus. Bila ada yang gagal, tidak ada yang tersimpan.
      </p>
    </template>
  </div>
</template>
