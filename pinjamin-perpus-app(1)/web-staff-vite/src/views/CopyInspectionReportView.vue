<script setup lang="ts">
/**
 * Laporan opname — Blueprint v1.0 §11.5 / D-Q2.
 * Read-only: ringkasan 6 angka + daftar temuan untuk tindak lanjut petugas.
 */
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { copyService } from '@/services'
import type { InspectionReport } from '@/services/copyService'
import { BaseBadge, BaseButton, BaseCard } from '@/components/common'
import { ArrowLeft, Download } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()

const sessionId = computed(() => Number(route.params.id))
const report = ref<InspectionReport | null>(null)
const isLoading = ref(true)
const error = ref('')

const summary = computed(
  () =>
    report.value?.summary ?? {
      expected: 0,
      found: 0,
      wrong_location: 0,
      not_found: 0,
      damaged: 0,
      on_loan: 0
    }
)

const fetchReport = async () => {
  isLoading.value = true
  error.value = ''

  try {
    const response = await copyService.getInspectionReport(sessionId.value)
    if (response.success) report.value = response.data
  } catch (err: any) {
    error.value = err?.response?.status === 404 ? 'Sesi tidak ditemukan.' : 'Gagal memuat laporan.'
  } finally {
    isLoading.value = false
  }
}

onMounted(() => {
  if (!Number.isFinite(sessionId.value) || sessionId.value <= 0) {
    error.value = 'ID sesi tidak valid.'
    isLoading.value = false
    return
  }
  fetchReport()
})

const statCards = computed(() => [
  { label: 'Ekspektasi', value: summary.value.expected, color: 'text-gray-900' },
  { label: 'Ditemukan', value: summary.value.found, color: 'text-green-600' },
  { label: 'Rak salah', value: summary.value.wrong_location, color: 'text-amber-600' },
  { label: 'Tidak ditemukan', value: summary.value.not_found, color: 'text-red-600' },
  { label: 'Rusak', value: summary.value.damaged, color: 'text-red-600' },
  { label: 'Dipinjam', value: summary.value.on_loan, color: 'text-blue-600' }
])

/** Cetak laporan via jendela print browser. */
const printReport = () => window.print()

const formatDate = (value?: string | null) => (value ? new Date(value).toLocaleString('id-ID') : '—')
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
      <div class="flex items-center gap-3">
        <BaseButton variant="ghost" @click="router.push(`/copies/inspections/${sessionId}`)">
          <ArrowLeft class="w-4 h-4" />
        </BaseButton>
        <div>
          <h1 class="text-2xl font-bold text-gray-900">Laporan Opname</h1>
          <p class="text-gray-500 font-mono text-sm">{{ report?.session.code ?? '—' }} · {{ report?.session.name }}</p>
        </div>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="secondary" @click="printReport">
          <Download class="w-4 h-4" /> Cetak
        </BaseButton>
      </div>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 print:hidden">
      {{ error }}
    </div>
    <div v-if="isLoading" class="py-16 text-center text-gray-500 print:hidden">Memuat laporan…</div>

    <template v-else-if="report">
      <p class="text-sm text-gray-500">
        Sesi {{ report.session.status === 'cancelled' ? 'dibatalkan' : 'selesai' }} ·
        {{ formatDate(report.session.completed_at) }} · laporan read-only (D-Q2) — tidak mengubah data.
      </p>

      <div class="grid grid-cols-2 lg:grid-cols-6 gap-4">
        <BaseCard v-for="card in statCards" :key="card.label">
          <p class="text-sm text-gray-500">{{ card.label }}</p>
          <p class="text-2xl font-bold" :class="card.color">{{ card.value }}</p>
        </BaseCard>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <BaseCard title="Tidak ditemukan">
          <p v-if="report.not_found.length === 0" class="text-sm text-gray-400">Tidak ada.</p>
          <ul v-else class="space-y-2 text-sm">
            <li v-for="row in report.not_found" :key="row.id">
              <span class="font-mono text-xs">{{ row.book_copy?.copy_code }}</span>
              · {{ row.book_copy?.book?.title ?? '—' }}
            </li>
          </ul>
        </BaseCard>

        <BaseCard title="Ditemukan di rak salah">
          <p v-if="report.wrong_location.length === 0" class="text-sm text-gray-400">Tidak ada.</p>
          <ul v-else class="space-y-2 text-sm">
            <li v-for="row in report.wrong_location" :key="row.id">
              <span class="font-mono text-xs">{{ row.book_copy?.copy_code }}</span>
              · {{ row.book_copy?.book?.title ?? '—' }}
              <span class="block text-xs text-amber-600">
                Rak asal: {{ row.book_copy?.location?.code ?? '—' }} — koreksi lokasi via detail eksemplar.
              </span>
            </li>
          </ul>
        </BaseCard>

        <BaseCard title="Rusak">
          <p v-if="report.damaged.length === 0" class="text-sm text-gray-400">Tidak ada.</p>
          <ul v-else class="space-y-2 text-sm">
            <li v-for="row in report.damaged" :key="row.id">
              <span class="font-mono text-xs">{{ row.book_copy?.copy_code }}</span>
              · {{ row.book_copy?.book?.title ?? '—' }}
              <BaseBadge variant="danger" class="ml-1">kasus pemeliharaan terbuka</BaseBadge>
            </li>
          </ul>
        </BaseCard>
      </div>
    </template>
  </div>
</template>
