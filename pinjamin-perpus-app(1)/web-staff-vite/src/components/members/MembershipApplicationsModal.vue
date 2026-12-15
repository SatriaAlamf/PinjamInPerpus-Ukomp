<script setup lang="ts">
/**
 * Review pengajuan keanggotaan dari aplikasi mobile (alur apply-membership).
 *
 * Pemohon sudah login dengan emailnya sendiri, jadi saat disetujui sistem
 * TIDAK membuat akun baru — Member langsung tertaut ke akun User existing
 * (lihat MembershipApplicationController::staffReview).
 */
import { ref, watch } from 'vue'
import { BaseModal, BaseBadge } from '@/components/common'
import { Check, ChevronDown, ExternalLink, Loader2, MessageSquareWarning, X } from 'lucide-vue-next'
import membershipService, { type ApplicationReviewData } from '@/services/membershipService'
import type { MembershipApplication } from '@/types'
import { useAuthStore } from '@/stores/auth'

const props = defineProps<{ isOpen: boolean }>()
const emit = defineEmits<{ close: []; updated: [] }>()

const authStore = useAuthStore()

const items = ref<MembershipApplication[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const actingId = ref<number | null>(null)

// Filter status: pending = menunggu, under_review = sedang diproses, '' = semua
const statusFilter = ref('pending')

// Form review inline (tolak / minta revisi)
const reviewId = ref<number | null>(null)
const reviewAction = ref<'reject' | 'revision'>('reject')
const reviewNotes = ref('')

/** R19: koreksi data pengajuan sebelum disetujui. */
const correctionId = ref<number | null>(null)
const corrections = ref({
  full_name: '',
  phone: '',
  address: '',
  identity_type: 'KTP',
  identity_number: '',
  nik: ''
})

const identityTypeOptions = ['KTP', 'KIA', 'KTM', 'Kartu Pelajar', 'SIM', 'Paspor']

const openCorrections = (application: MembershipApplication) => {
  if (correctionId.value === application.id) {
    correctionId.value = null
    return
  }

  correctionId.value = application.id
  corrections.value = {
    full_name: application.full_name || '',
    phone: application.phone || '',
    address: application.address || '',
    identity_type: application.identity_type || 'KTP',
    identity_number: application.identity_number || '',
    nik: application.nik || ''
  }
}

const correctionPayload = (): ApplicationReviewData => ({
  action: 'approve',
  full_name: corrections.value.full_name.trim(),
  phone: corrections.value.phone.trim(),
  address: corrections.value.address.trim(),
  identity_type: corrections.value.identity_type,
  identity_number: corrections.value.identity_number.trim() || null,
  nik: corrections.value.nik.trim() || null
})

const canReview = () => authStore.hasPermission('membership_applications.review')

const statusOptions = [
  { value: 'pending', label: 'Menunggu' },
  { value: 'under_review', label: 'Diproses' },
  { value: '', label: 'Semua' }
]

const statusLabel = (status: string) => {
  switch (status) {
    case 'pending':
      return 'Menunggu'
    case 'under_review':
      return 'Diproses'
    case 'revision_required':
      return 'Perlu Revisi'
    case 'approved':
      return 'Disetujui'
    case 'rejected':
      return 'Ditolak'
    default:
      return status
  }
}

const statusVariant = (status: string): 'success' | 'warning' | 'danger' | 'default' => {
  switch (status) {
    case 'approved':
      return 'success'
    case 'pending':
      return 'warning'
    case 'rejected':
      return 'danger'
    default:
      return 'default'
  }
}

const load = async () => {
  loading.value = true
  error.value = null
  try {
    const response = await membershipService.getApplications({
      status: statusFilter.value || undefined,
      page: 1,
      per_page: 30
    })
    items.value = response.data ?? []
  } catch {
    error.value = 'Gagal memuat pengajuan keanggotaan.'
  } finally {
    loading.value = false
  }
}

watch(
  () => props.isOpen,
  (open) => {
    if (open) {
      reviewId.value = null
      reviewNotes.value = ''
      correctionId.value = null
      void load()
    }
  }
)

watch(statusFilter, () => {
  if (props.isOpen) void load()
})

const openReview = (application: MembershipApplication, action: 'reject' | 'revision') => {
  reviewId.value = reviewId.value === application.id ? null : application.id
  reviewAction.value = action
  reviewNotes.value = ''
}

const submitReview = async (application: MembershipApplication) => {
  if (reviewNotes.value.trim().length < 5) return
  actingId.value = application.id
  error.value = null
  try {
    const payload: ApplicationReviewData =
      reviewAction.value === 'reject'
        ? { action: 'reject', rejection_reason: reviewNotes.value.trim() }
        : { action: 'revision', revision_notes: reviewNotes.value.trim() }
    await membershipService.reviewApplication(application.id, payload)
    reviewId.value = null
    reviewNotes.value = ''
    await load()
    emit('updated')
  } catch (err) {
    error.value = extractError(err)
  } finally {
    actingId.value = null
  }
}

const approve = async (application: MembershipApplication) => {
  actingId.value = application.id
  error.value = null
  try {
    const payload: ApplicationReviewData =
      correctionId.value === application.id ? correctionPayload() : { action: 'approve' }
    await membershipService.reviewApplication(application.id, payload)
    correctionId.value = null
    await load()
    emit('updated')
  } catch (err) {
    error.value = extractError(err)
  } finally {
    actingId.value = null
  }
}

const extractError = (err: unknown): string => {
  const detail = err as { response?: { data?: { message?: string } } }
  return detail.response?.data?.message || 'Tindakan gagal diproses.'
}

const formatDate = (value?: string | null) => {
  if (!value) return '—'
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return value
  return parsed.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}
</script>

<template>
  <BaseModal
    :is-open="isOpen"
    title="Pengajuan Keanggotaan (Mobile)"
    size="lg"
    @close="emit('close')"
  >
    <div class="space-y-4">
      <p class="text-sm text-gray-600">
        Pengajuan dari pemohon yang sudah login dengan emailnya. Setelah disetujui, anggota
        otomatis tertaut ke akun email tersebut — tidak ada akun baru yang dibuat.
      </p>

      <!-- Filter status -->
      <div class="flex gap-2">
        <button
          v-for="opt in statusOptions"
          :key="opt.value"
          type="button"
          class="rounded-lg px-3 py-1.5 text-xs font-medium"
          :class="
            statusFilter === opt.value
              ? 'bg-emerald-600 text-white'
              : 'border border-gray-200 text-gray-600 hover:bg-gray-50'
          "
          @click="statusFilter = opt.value"
        >
          {{ opt.label }}
        </button>
      </div>

      <p v-if="loading" class="flex items-center gap-2 text-sm text-gray-500">
        <Loader2 class="h-4 w-4 animate-spin" /> Memuat pengajuan...
      </p>
      <p v-else-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
      <p v-else-if="items.length === 0" class="py-10 text-center text-sm text-gray-500">
        Tidak ada pengajuan keanggotaan.
      </p>

      <ul v-else class="divide-y divide-gray-100">
        <li v-for="app in items" :key="app.id" class="py-3">
          <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
              <p class="flex flex-wrap items-center gap-2 text-sm">
                <span class="font-medium text-gray-900">{{ app.full_name }}</span>
                <BaseBadge :variant="statusVariant(app.status)">
                  {{ statusLabel(app.status) }}
                </BaseBadge>
              </p>
              <p class="mt-1 text-xs text-gray-500">
                {{ app.user?.email || '—' }} · {{ app.phone || 'tanpa telepon' }}
              </p>
              <p class="mt-0.5 text-xs text-gray-500">
                Tipe: {{ app.membership_type?.name ?? '—' }} ·
                {{ app.identity_type }}{{ app.identity_number ? `: ${app.identity_number}` : '' }} ·
                diajukan {{ formatDate(app.created_at) }}
              </p>
              <p v-if="app.address" class="mt-0.5 truncate text-xs text-gray-400">{{ app.address }}</p>
              <a
                v-if="app.identity_photo_url"
                :href="app.identity_photo_url"
                target="_blank"
                class="mt-1 inline-flex items-center gap-1 text-xs text-emerald-700 hover:underline"
              >
                <ExternalLink class="h-3 w-3" /> Lihat foto identitas
              </a>
              <p v-if="app.rejection_reason" class="mt-1 text-xs text-red-600">
                Ditolak: {{ app.rejection_reason }}
              </p>
              <p v-else-if="app.revision_notes" class="mt-1 text-xs text-amber-600">
                Revisi: {{ app.revision_notes }}
              </p>
            </div>

            <div v-if="canReview() && (app.status === 'pending' || app.status === 'under_review' || app.status === 'revision_required')" class="flex shrink-0 gap-2">
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                :disabled="actingId === app.id"
                @click="approve(app)"
              >
                <Loader2 v-if="actingId === app.id" class="h-3.5 w-3.5 animate-spin" />
                <Check v-else class="h-3.5 w-3.5" />
                Setujui
              </button>
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50"
                :disabled="actingId === app.id"
                @click="openReview(app, 'reject')"
              >
                <X class="h-3.5 w-3.5" />
                Tolak
              </button>
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border border-amber-200 px-3 py-1.5 text-xs font-medium text-amber-600 hover:bg-amber-50"
                :disabled="actingId === app.id"
                @click="openReview(app, 'revision')"
              >
                <MessageSquareWarning class="h-3.5 w-3.5" />
                Revisi
              </button>
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50"
                :disabled="actingId === app.id"
                @click="openCorrections(app)"
              >
                Koreksi
              </button>
            </div>
          </div>

          <!-- Form alasan tolak / catatan revisi -->
          <div v-if="reviewId === app.id" class="mt-2">
            <textarea
              v-model="reviewNotes"
              rows="2"
              maxlength="1000"
              :placeholder="
                reviewAction === 'reject'
                  ? 'Alasan penolakan (wajib, min. 5 karakter)'
                  : 'Catatan revisi untuk pemohon (wajib, min. 5 karakter)'
              "
              class="w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
            />
            <div class="mt-1 flex gap-2">
              <button
                type="button"
                class="rounded-lg px-3 py-1.5 text-xs font-medium text-white disabled:opacity-50"
                :class="reviewAction === 'reject' ? 'bg-red-600' : 'bg-amber-600'"
                :disabled="reviewNotes.trim().length < 5 || actingId === app.id"
                @click="submitReview(app)"
              >
                {{ reviewAction === 'reject' ? 'Kirim penolakan' : 'Kirim catatan revisi' }}
              </button>
              <button
                type="button"
                class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-600"
                @click="reviewId = null"
              >
                Batal
              </button>
            </div>
            <p
              class="mt-1 text-[11px]"
              :class="reviewNotes.trim().length < 5 ? 'text-red-600' : 'text-gray-400'"
            >
              {{
                reviewNotes.trim().length < 5
                  ? 'Alasan wajib diisi, minimal 5 karakter.'
                  : `${reviewNotes.trim().length}/1000 karakter`
              }}
            </p>
          </div>

          <!-- R19: koreksi data sebelum disetujui -->
          <div
            v-if="correctionId === app.id"
            class="mt-3 rounded-lg border border-amber-200 bg-amber-50/60 p-3"
          >
            <p class="mb-2 text-xs font-medium text-gray-700">Koreksi data sebelum disetujui</p>
            <div class="grid gap-2 sm:grid-cols-2">
              <input
                v-model="corrections.full_name"
                placeholder="Nama lengkap"
                class="rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
              />
              <input
                v-model="corrections.phone"
                placeholder="Nomor telepon"
                class="rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
              />
              <select
                v-model="corrections.identity_type"
                class="rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
              >
                <option v-for="type in identityTypeOptions" :key="type" :value="type">{{ type }}</option>
              </select>
              <input
                v-if="corrections.identity_type === 'KTP' || corrections.identity_type === 'KIA'"
                v-model="corrections.nik"
                placeholder="NIK 16 digit"
                inputmode="numeric"
                maxlength="16"
                class="rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
              />
              <input
                v-else
                v-model="corrections.identity_number"
                placeholder="Nomor dokumen identitas"
                class="rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
              />
            </div>
            <textarea
              v-model="corrections.address"
              rows="2"
              placeholder="Alamat lengkap"
              class="mt-2 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
            />
            <p class="mt-1 text-[11px] text-gray-500">
              Data ini dikirim bersama persetujuan. NIK hanya wajib untuk KTP/KIA.
            </p>
          </div>
        </li>
      </ul>

      <details class="rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-500">
        <summary class="flex cursor-pointer items-center gap-1 font-medium">
          <ChevronDown class="h-3 w-3" /> Apa yang terjadi saat disetujui?
        </summary>
        <p class="mt-2 leading-relaxed">
          Akun email pemohon diubah menjadi member (nama &amp; no. HP diperbarui dari pengajuan),
          lalu profil anggota dibuat dengan NIK, tipe keanggotaan, dan foto identitas dari
          pengajuan. Email dan password login pemohon tidak berubah.
        </p>
      </details>
    </div>
  </BaseModal>
</template>
