<script setup lang="ts">
/**
 * Persetujuan pendaftaran anggota (keputusan D-01: berada di Manajemen Member,
 * bukan di Sirkulasi).
 */
import { ref, watch } from 'vue'
import { BaseModal, BaseBadge } from '@/components/common'
import { Check, Loader2, X } from 'lucide-vue-next'
import confirmationService from '@/services/confirmationService'
import { useBadgeStore } from '@/stores/badge'
import { useAuthStore } from '@/stores/auth'
import type { Member } from '@/types'

const props = defineProps<{ isOpen: boolean }>()
const emit = defineEmits<{ close: []; updated: [] }>()

const authStore = useAuthStore()
const badgeStore = useBadgeStore()

const items = ref<Member[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const actingId = ref<number | null>(null)
const rejectId = ref<number | null>(null)
const rejectReason = ref('')

const canApprove = () => authStore.hasPermission('members.approve')
const canReject = () => authStore.hasPermission('members.reject')

const load = async () => {
  loading.value = true
  error.value = null
  try {
    const response = await confirmationService.getPendingRegistrations({ page: 1 })
    items.value = response.data ?? []
  } catch {
    error.value = 'Gagal memuat pengajuan pendaftaran.'
  } finally {
    loading.value = false
  }
}

watch(
  () => props.isOpen,
  (open) => {
    if (open) {
      rejectId.value = null
      rejectReason.value = ''
      void load()
    }
  }
)

const approve = async (member: Member) => {
  actingId.value = member.id
  error.value = null
  try {
    await confirmationService.approveMember(member.id)
    await Promise.all([load(), badgeStore.fetchConfirmationCount()])
    emit('updated')
  } catch (err) {
    error.value = extractError(err)
  } finally {
    actingId.value = null
  }
}

const submitReject = async (member: Member) => {
  if (rejectReason.value.trim().length < 3) return
  actingId.value = member.id
  try {
    await confirmationService.rejectMember(member.id, { reason: rejectReason.value.trim() })
    rejectId.value = null
    rejectReason.value = ''
    await Promise.all([load(), badgeStore.fetchConfirmationCount()])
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
  <BaseModal :is-open="isOpen" title="Pengajuan Pendaftaran Anggota" size="lg" @close="emit('close')">
    <div class="space-y-4">
      <p class="text-sm text-gray-600">
        Pendaftar yang menunggu persetujuan. Setelah disetujui, anggota dapat dilayani di Sirkulasi.
      </p>

      <p v-if="loading" class="flex items-center gap-2 text-sm text-gray-500">
        <Loader2 class="h-4 w-4 animate-spin" /> Memuat pengajuan...
      </p>
      <p v-else-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
      <p v-else-if="items.length === 0" class="py-10 text-center text-sm text-gray-500">
        Tidak ada pengajuan pendaftaran.
      </p>

      <ul v-else class="divide-y divide-gray-100">
        <li v-for="member in items" :key="member.id" class="py-3">
          <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
              <p class="flex flex-wrap items-center gap-2 text-sm">
                <span class="font-medium text-gray-900">{{ member.name }}</span>
                <BaseBadge variant="warning">Menunggu</BaseBadge>
                <span class="text-xs text-gray-500">{{ member.member_id || '—' }}</span>
              </p>
              <p class="mt-1 text-xs text-gray-500">
                {{ member.email || 'tanpa email' }} · {{ member.phone || 'tanpa telepon' }}
              </p>
              <p class="mt-0.5 text-xs text-gray-500">
                Tipe: {{ member.membership_type?.name ?? member.type ?? '—' }} · daftar
                {{ formatDate(member.created_at) }}
              </p>
            </div>

            <div class="flex shrink-0 gap-2">
              <button
                v-if="canApprove()"
                type="button"
                class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                :disabled="actingId === member.id"
                @click="approve(member)"
              >
                <Loader2 v-if="actingId === member.id" class="h-3.5 w-3.5 animate-spin" />
                <Check v-else class="h-3.5 w-3.5" />
                Setujui
              </button>
              <button
                v-if="canReject()"
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50"
                :disabled="actingId === member.id"
                @click="rejectId = rejectId === member.id ? null : member.id"
              >
                <X class="h-3.5 w-3.5" />
                Tolak
              </button>
            </div>
          </div>

          <div v-if="rejectId === member.id" class="mt-2">
            <textarea
              v-model="rejectReason"
              rows="2"
              maxlength="200"
              placeholder="Alasan penolakan (wajib, min. 3 karakter)"
              class="w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
            />
            <div class="mt-1 flex gap-2">
              <button
                type="button"
                class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-medium text-white disabled:opacity-50"
                :disabled="rejectReason.trim().length < 3 || actingId === member.id"
                @click="submitReject(member)"
              >
                Kirim penolakan
              </button>
              <button
                type="button"
                class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-600"
                @click="rejectId = null"
              >
                Batal
              </button>
            </div>
          </div>
        </li>
      </ul>
    </div>
  </BaseModal>
</template>
