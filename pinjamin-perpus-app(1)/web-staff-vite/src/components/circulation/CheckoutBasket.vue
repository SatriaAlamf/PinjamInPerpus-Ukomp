<script setup lang="ts">
/** Keranjang peminjaman berbasis eksemplar (satu baris = satu copy_code). */
import { Trash2, AlertTriangle } from 'lucide-vue-next'
import type { BasketItem } from '@/types/circulation'

defineProps<{
  items: BasketItem[]
  disabled?: boolean
  /** Blueprint §9.1: error per baris dari validasi backend (kunci = copy_code). */
  itemErrors?: Record<string, string>
}>()

const emit = defineEmits<{ remove: [code: string] }>()

const conditionLabel = (condition?: string) => {
  switch (condition) {
    case 'excellent':
      return 'Sangat baik'
    case 'good':
      return 'Baik'
    case 'fair':
      return 'Cukup'
    case 'poor':
      return 'Kurang'
    case 'damaged':
      return 'Rusak'
    default:
      return '—'
  }
}
</script>

<template>
  <div class="rounded-2xl border border-gray-200 bg-white">
    <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
      <p class="text-sm font-semibold text-gray-900">Keranjang ({{ items.length }})</p>
      <p class="text-xs text-gray-500">Satu eksemplar hanya boleh sekali</p>
    </div>

    <p v-if="items.length === 0" class="px-4 py-10 text-center text-sm text-gray-500">
      Belum ada eksemplar. Scan label untuk menambahkan.
    </p>

    <ul v-else class="divide-y divide-gray-100">
      <li
        v-for="item in items"
        :key="item.copy_code"
        class="flex items-start justify-between gap-3 px-4 py-3"
      >
        <div class="min-w-0">
          <p class="truncate text-sm font-medium text-gray-900">
            {{ item.title || 'Judul tidak diketahui' }}
          </p>
          <p class="mt-0.5 font-mono text-xs text-gray-600">{{ item.copy_code }}</p>
          <p class="mt-0.5 text-xs text-gray-500">
            Kondisi {{ conditionLabel(item.condition) }}
            <template v-if="item.location"> · {{ item.location }}</template>
          </p>
          <p v-if="item.warning" class="mt-1 flex items-center gap-1 text-xs text-amber-600">
            <AlertTriangle class="h-3.5 w-3.5" />
            {{ item.warning }}
          </p>
          <p
            v-if="itemErrors?.[item.copy_code]"
            class="mt-1 flex items-center gap-1 text-xs text-red-600"
          >
            <AlertTriangle class="h-3.5 w-3.5" />
            {{ itemErrors[item.copy_code] }}
          </p>
        </div>
        <button
          type="button"
          class="rounded-lg p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600 disabled:opacity-40"
          :disabled="disabled"
          aria-label="Hapus dari keranjang"
          @click="emit('remove', item.copy_code)"
        >
          <Trash2 class="h-4 w-4" />
        </button>
      </li>
    </ul>
  </div>
</template>
