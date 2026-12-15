<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { copyService } from '@/services'
import type { BookCopy, CopyCondition, CopyEvent, Location } from '@/services/copyService'
import {
  COPY_CONDITION_LABELS,
  COPY_STATUS_BADGES,
  COPY_STATUS_LABELS,
} from '@/services/copyService'
import { BaseBadge, BaseButton, BaseCard, BaseInput, BaseModal, BaseSelect } from '@/components/common'
import { useAuthStore } from '@/stores/auth'
import { ArrowLeft, RefreshCw, Wrench } from 'lucide-vue-next'
import CopyQrCode from '@/components/copies/CopyQrCode.vue'

type ActionKind =
  | 'verify_label'
  | 'send_to_maintenance'
  | 'report_lost'
  | 'resolve_found'
  | 'correct_return'

interface ActionSpec {
  kind: ActionKind
  label: string
  title: string
  variant: 'primary' | 'secondary' | 'danger' | 'warning'
  needsReason?: number
  needsCondition?: boolean
  needsConfirm?: boolean
  needsTarget?: boolean
}

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const copyId = computed(() => Number(route.params.id))
const copy = ref<BookCopy | null>(null)
const history = ref<CopyEvent[]>([])
const locations = ref<Location[]>([])
const isLoading = ref(true)
const error = ref('')
const notice = ref('')

const actionModal = ref<ActionSpec | null>(null)
const actionReason = ref('')
const actionCondition = ref<CopyCondition>('good')
const actionConfirm = ref('')
const actionTarget = ref('available')
const isSubmitting = ref(false)

const conditionModal = ref(false)
const newCondition = ref<CopyCondition>('good')
const conditionReason = ref('')

const editModal = ref(false)
const editLocationId = ref('')
const editNotes = ref('')

const overrideModal = ref(false)
const overrideStatus = ref<'available' | 'maintenance' | 'pending_label'>('maintenance')
const overrideCondition = ref<CopyCondition>('poor')
const overrideReason = ref('')
const overrideConfirm = ref('')

const overrideStatusOptions = [
  { value: 'available', label: 'Available' },
  { value: 'maintenance', label: 'Maintenance' },
  { value: 'pending_label', label: 'Pending label' }
]

const openOverrideModal = () => {
  overrideStatus.value = 'maintenance'
  overrideCondition.value = 'poor'
  overrideReason.value = ''
  overrideConfirm.value = ''
  overrideModal.value = true
  error.value = ''
  notice.value = ''
}

const submitOverride = async () => {
  if (!copy.value) return

  if (overrideReason.value.trim().length < 10) {
    error.value = 'Alasan minimal 10 karakter.'
    return
  }

  isSubmitting.value = true
  error.value = ''
  notice.value = ''

  try {
    const response = await copyService.overrideCopy(copy.value.id, {
      to_status: overrideStatus.value,
      condition: overrideCondition.value,
      reason: overrideReason.value.trim(),
      confirm_code: overrideConfirm.value.trim()
    })

    if (response.success) {
      notice.value = 'Koreksi manual diterapkan.'
      overrideModal.value = false
      fetchCopy()
    }
  } catch (err: any) {
    error.value =
      err?.response?.data?.message ||
      err?.response?.data?.errors?.reason?.[0] ||
      'Koreksi manual gagal.'
  } finally {
    isSubmitting.value = false
  }
}

const can = (slug: string) => authStore.hasPermission(slug)

const statusBadge = computed(() =>
  copy.value ? COPY_STATUS_BADGES[copy.value.circulation_status] : 'default'
)

const locationOptions = computed(() => [
  { value: '', label: 'Belum ditempatkan' },
  ...locations.value.map(location => ({ value: location.id.toString(), label: `${location.code} — ${location.name}` }))
])

const conditionOptions = Object.entries(COPY_CONDITION_LABELS).map(([value, label]) => ({ value, label }))

const targetOptions = Object.entries(COPY_STATUS_LABELS)
  .filter(([value]) => value !== 'retired')
  .map(([value, label]) => ({ value, label }))

const SPECS: ActionSpec[] = [
  {
    kind: 'verify_label',
    label: 'Verifikasi Label',
    title: 'Verifikasi label eksemplar',
    variant: 'primary'
  },
  {
    kind: 'send_to_maintenance',
    label: 'Kirim ke Pemeliharaan',
    title: 'Kirim eksemplar ke pemeliharaan',
    variant: 'warning',
    needsReason: 5
  },
  {
    kind: 'report_lost',
    label: 'Laporkan Hilang',
    title: 'Laporkan eksemplar hilang',
    variant: 'danger',
    needsReason: 5
  },
  {
    kind: 'resolve_found',
    label: 'Tandai Ditemukan',
    title: 'Tandai eksemplar ditemukan',
    variant: 'primary',
    needsCondition: true
  },
  {
    kind: 'correct_return',
    label: 'Koreksi Manual',
    title: 'Koreksi status manual (admin)',
    variant: 'warning',
    needsReason: 10,
    needsTarget: true
  }
]

const availableActions = computed<ActionSpec[]>(() => {
  const current = copy.value
  if (!current) return []

  const status = current.circulation_status
  const actions: ActionSpec[] = []

  const push = (kind: ActionKind, permission: string) => {
    if (!can(permission)) return
    const spec = SPECS.find(item => item.kind === kind)
    if (spec) actions.push(spec)
  }

  if (['available', 'pending_label'].includes(status)) {
    // Blueprint §10: kirim ke pemeliharaan = buka kasus (bukan ubah status
    // telanjang) — kasus yang menggerakkan status eksemplar.
    push('send_to_maintenance', 'copies.maintenance.report')
    push('report_lost', 'copies.lost.report')
  }
  // Blueprint §10/U-13: status `maintenance` tidak punya aksi langsung di
  // sini — penyelesaian hanya lewat kasus di halaman Pemeliharaan.
  if (status === 'lost') {
    push('resolve_found', 'copies.lost.resolve')
  }
  if (status === 'on_loan') {
    push('correct_return', 'copies.override')
  }
  // Blueprint §10: retire hanya lewat pengajuan + persetujuan Admin
  // (halaman Pemeliharaan), bukan aksi langsung.

  return actions
})

const fetchCopy = async () => {
  isLoading.value = true
  error.value = ''

  try {
    const [detail, events] = await Promise.all([
      copyService.getCopy(copyId.value),
      copyService.getHistory(copyId.value, 1, 50)
    ])

    if (detail.success) {
      copy.value = detail.data
      editLocationId.value = detail.data.location_id ? String(detail.data.location_id) : ''
      editNotes.value = detail.data.notes ?? ''
      newCondition.value = detail.data.condition
    }
    if (events.success) history.value = events.data
  } catch (err: any) {
    console.error('Error fetching copy:', err)
    error.value = err?.response?.status === 404 ? 'Eksemplar tidak ditemukan.' : 'Gagal memuat detail eksemplar.'
  } finally {
    isLoading.value = false
  }
}

const fetchLocations = async () => {
  try {
    const response = await copyService.getLocations()
    if (response.success) locations.value = response.data
  } catch (err) {
    console.error('Error fetching locations:', err)
  }
}

onMounted(() => {
  if (!Number.isFinite(copyId.value) || copyId.value <= 0) {
    error.value = 'ID eksemplar tidak valid.'
    isLoading.value = false
    return
  }
  fetchCopy()
  fetchLocations()
})

watch(() => route.params.id, fetchCopy)

const openAction = (spec: ActionSpec) => {
  actionModal.value = spec
  actionReason.value = ''
  actionCondition.value = copy.value?.condition ?? 'good'
  actionConfirm.value = ''
  actionTarget.value = 'available'
  error.value = ''
}

const closeAction = () => {
  actionModal.value = null
}

const submitAction = async () => {
  const spec = actionModal.value
  const current = copy.value
  if (!spec || !current) return

  if (spec.needsReason && actionReason.value.trim().length < spec.needsReason) {
    error.value = `Alasan minimal ${spec.needsReason} karakter.`
    return
  }

  isSubmitting.value = true
  error.value = ''

  try {
    let response

    if (spec.kind === 'report_lost') {
      response = await copyService.reportLost(current.id, actionReason.value.trim())
    } else if (spec.kind === 'resolve_found') {
      response = await copyService.resolveFound(current.id, { condition: actionCondition.value })
    } else if (spec.kind === 'send_to_maintenance') {
      // Blueprint §10: kirim ke pemeliharaan = buka kasus pemeliharaan
      // (kasus yang menggerakkan status eksemplar, bukan transisi telanjang).
      response = await copyService.createMaintenanceCase({
        book_copy_id: current.id,
        description: actionReason.value.trim()
      })
    } else {
      response = await copyService.transition(current.id, {
        action: spec.kind,
        reason: actionReason.value.trim() || undefined,
        to_status: spec.needsTarget ? (actionTarget.value as BookCopy['circulation_status']) : undefined
      })
    }

    if (response.success) {
      notice.value = `${spec.title} berhasil.`
      actionModal.value = null
      await fetchCopy()
    }
  } catch (err: any) {
    const message = err?.response?.data?.message
    const code = err?.response?.data?.errors?.code
    error.value = [message, code ? `(${code})` : ''].filter(Boolean).join(' ') || 'Aksi gagal dijalankan.'
  } finally {
    isSubmitting.value = false
  }
}

const openConditionModal = () => {
  conditionModal.value = true
  newCondition.value = copy.value?.condition ?? 'good'
  conditionReason.value = ''
  error.value = ''
}

const submitCondition = async () => {
  if (!copy.value) return
  isSubmitting.value = true
  error.value = ''

  try {
    const response = await copyService.changeCondition(copy.value.id, {
      condition: newCondition.value,
      reason: conditionReason.value.trim() || undefined
    })

    if (response.success) {
      notice.value = 'Kondisi eksemplar diperbarui.'
      conditionModal.value = false
      await fetchCopy()
    }
  } catch (err: any) {
    const message = err?.response?.data?.message
    const code = err?.response?.data?.errors?.code
    error.value = [message, code ? `(${code})` : ''].filter(Boolean).join(' ') || 'Gagal mengubah kondisi.'
  } finally {
    isSubmitting.value = false
  }
}

const reprinting = ref(false)

const reprintLabel = async () => {
  if (!copy.value) return
  reprinting.value = true
  error.value = ''
  notice.value = ''

  try {
    const response = await copyService.reprintLabel(copy.value.id, 'cetak ulang dari halaman detail')
    if (response.success) {
      notice.value = 'Label ditandai untuk dicetak ulang (cetak dari tab Label).'
      await fetchCopy()
    }
  } catch (err: any) {
    const message = err?.response?.data?.message
    const code = err?.response?.data?.errors?.code
    error.value = [message, code ? `(${code})` : ''].filter(Boolean).join(' ') || 'Gagal menandai cetak ulang.'
  } finally {
    reprinting.value = false
  }
}

const openEditModal = () => {
  editModal.value = true
  editLocationId.value = copy.value?.location_id ? String(copy.value.location_id) : ''
  editNotes.value = copy.value?.notes ?? ''
  error.value = ''
}

const submitEdit = async () => {
  if (!copy.value) return
  isSubmitting.value = true
  error.value = ''

  try {
    const response = await copyService.updateCopy(copy.value.id, {
      location_id: editLocationId.value ? Number(editLocationId.value) : null,
      notes: editNotes.value || null
    })

    if (response.success) {
      notice.value = 'Data eksemplar diperbarui.'
      editModal.value = false
      await fetchCopy()
    }
  } catch (err: any) {
    const message = err?.response?.data?.message
    error.value = message || 'Gagal memperbarui eksemplar.'
  } finally {
    isSubmitting.value = false
  }
}

const formatDate = (value?: string | null) => (value ? new Date(value).toLocaleString('id-ID') : '—')
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <BaseButton variant="ghost" @click="router.push('/copies')">
          <ArrowLeft class="w-4 h-4" />
        </BaseButton>
        <div>
          <h1 class="text-2xl font-bold text-gray-900 font-mono">{{ copy?.copy_code ?? 'Eksemplar' }}</h1>
          <p class="text-gray-500">{{ copy?.book?.title ?? 'Memuat…' }}</p>
        </div>
      </div>
      <BaseButton variant="ghost" :disabled="isLoading" @click="fetchCopy">
        <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
      </BaseButton>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 flex items-center justify-between">
      <span>{{ error }}</span>
      <button class="text-red-400 hover:text-red-600" @click="error = ''">&times;</button>
    </div>

    <div v-if="notice" class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 flex items-center justify-between">
      <span>{{ notice }}</span>
      <button class="text-green-500 hover:text-green-700" @click="notice = ''">&times;</button>
    </div>

    <div v-if="isLoading" class="py-16 text-center text-gray-500">Memuat detail eksemplar…</div>

    <template v-else-if="copy">
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <BaseCard class="lg:col-span-2" title="Informasi Eksemplar">
          <div class="flex flex-col sm:flex-row gap-6">
            <div class="text-center">
              <CopyQrCode
                :copy-id="copy.id"
                :copy-code="copy.copy_code"
                :ulid="copy.ulid"
                :book-id="copy.book_id"
                :size="140"
                show-caption
              />
              <p class="mt-1 text-xs text-gray-400">QR label resmi (copy_code + ulid + book_id)</p>
            </div>
            <div class="flex-1 space-y-3 text-sm">
              <div class="flex flex-wrap gap-2">
                <BaseBadge :variant="statusBadge">{{ COPY_STATUS_LABELS[copy.circulation_status] }}</BaseBadge>
                <BaseBadge variant="default">Kondisi: {{ COPY_CONDITION_LABELS[copy.condition] }}</BaseBadge>
              </div>
              <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-gray-600">
                <dt>Urutan salinan</dt>
                <dd>#{{ copy.copy_seq }} dari judul #{{ copy.book_id }}</dd>
                <dt>Lokasi</dt>
                <dd>{{ copy.location ? `${copy.location.code} — ${copy.location.name}` : 'Belum ditempatkan' }}</dd>
                <dt>Diperoleh</dt>
                <dd>{{ formatDate(copy.created_at) }}</dd>
                <dt>Terakhir diperiksa</dt>
                <dd>{{ formatDate(copy.last_inspected_at) }}</dd>
                <dt>Hilang dilaporkan</dt>
                <dd>{{ formatDate(copy.lost_reported_at) }}</dd>
                <dt>Retire</dt>
                <dd>{{ copy.retired_at ? formatDate(copy.retired_at) : '—' }}</dd>
              </dl>
              <p v-if="copy.retired_reason" class="text-xs text-red-600">Alasan retire: {{ copy.retired_reason }}</p>
              <p v-if="copy.notes" class="text-xs text-gray-500">Catatan: {{ copy.notes }}</p>
              <div v-if="copy.active_borrowing" class="p-3 bg-blue-50 border border-blue-100 rounded-lg text-blue-800 text-sm">
                Pinjaman aktif #{{ copy.active_borrowing.id }} · {{ copy.active_borrowing.status }} ·
                jatuh tempo {{ formatDate(copy.active_borrowing.due_date) }}
              </div>
            </div>
          </div>
        </BaseCard>

        <BaseCard title="Aksi">
          <div class="space-y-2">
            <BaseButton
              v-for="action in availableActions"
              :key="action.kind"
              :variant="action.variant"
              class="w-full"
              @click="openAction(action)"
            >
              {{ action.label }}
            </BaseButton>
            <BaseButton
              v-if="can('copies.condition.update')"
              variant="secondary"
              class="w-full"
              @click="openConditionModal"
            >
              <Wrench class="w-4 h-4" /> Ubah Kondisi
            </BaseButton>
            <BaseButton
              v-if="can('copies.update')"
              variant="secondary"
              class="w-full"
              @click="openEditModal"
            >
              Ubah Lokasi / Catatan
            </BaseButton>
            <BaseButton
              v-if="can('copies.label.print') && copy.circulation_status !== 'retired'"
              variant="secondary"
              class="w-full"
              :loading="reprinting"
              @click="reprintLabel"
            >
              Tandai Cetak Ulang Label
            </BaseButton>
            <BaseButton
              v-if="can('copies.override')"
              variant="danger"
              class="w-full"
              @click="openOverrideModal"
            >
              Koreksi Manual (Admin)
            </BaseButton>
            <p v-if="availableActions.length === 0 && !can('copies.condition.update')" class="text-sm text-gray-400">
              Tidak ada aksi yang tersedia untuk peran Anda pada status ini.
            </p>
          </div>
        </BaseCard>
      </div>

      <BaseCard title="Riwayat Eksemplar">
        <ul v-if="history.length" class="divide-y divide-gray-100 text-sm">
          <li v-for="event in history" :key="event.id" class="py-3 flex items-start justify-between gap-3">
            <div>
              <p class="font-medium text-gray-800">{{ event.event_type }}</p>
              <p class="text-xs text-gray-500">
                {{ event.from_status ?? '—' }} → {{ event.to_status ?? '—' }}
                <span v-if="event.from_condition || event.to_condition">
                  · kondisi {{ event.from_condition ?? '—' }} → {{ event.to_condition ?? '—' }}
                </span>
                <span v-if="event.reason"> · {{ event.reason }}</span>
              </p>
              <p class="text-xs text-gray-400">
                {{ event.actor?.name ?? 'Sistem' }}{{ event.actor_role ? ` (${event.actor_role})` : '' }}
              </p>
            </div>
            <span class="text-xs text-gray-400 whitespace-nowrap">{{ formatDate(event.created_at) }}</span>
          </li>
        </ul>
        <p v-else class="text-sm text-gray-400">Belum ada riwayat.</p>
      </BaseCard>
    </template>

    <BaseModal :is-open="!!actionModal" :title="actionModal?.title ?? ''" size="md" @close="closeAction">
      <div v-if="actionModal" class="space-y-4">
        <p class="text-sm text-gray-600">
          Eksemplar <span class="font-mono">{{ copy?.copy_code }}</span> — status saat ini
          <span class="font-medium">{{ copy ? COPY_STATUS_LABELS[copy.circulation_status] : '' }}</span>.
        </p>

        <div v-if="actionModal.needsConfirm">
          <BaseInput
            v-model="actionConfirm"
            label="Ketik copy_code untuk konfirmasi"
            :placeholder="copy?.copy_code"
            required
          />
        </div>

        <div v-if="actionModal.needsCondition">
          <BaseSelect v-model="actionCondition" label="Kondisi hasil pemeriksaan" :options="conditionOptions" />
        </div>

        <div v-if="actionModal.needsTarget">
          <BaseSelect v-model="actionTarget" label="Status tujuan" :options="targetOptions" />
        </div>

        <div v-if="actionModal.needsReason">
          <label class="block text-sm font-medium text-gray-700 mb-1">
            Alasan <span class="text-red-500">*</span>
            <span class="text-xs text-gray-400">(minimal {{ actionModal.needsReason }} karakter)</span>
          </label>
          <textarea
            v-model="actionReason"
            rows="3"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
            :placeholder="'Tuliskan alasan…'"
          ></textarea>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <BaseButton variant="secondary" @click="closeAction">Batal</BaseButton>
          <BaseButton :variant="actionModal.variant" :loading="isSubmitting" @click="submitAction">
            Konfirmasi
          </BaseButton>
        </div>
      </div>
    </BaseModal>

    <BaseModal :is-open="conditionModal" title="Ubah Kondisi Eksemplar" size="md" @close="conditionModal = false">
      <div class="space-y-4">
        <BaseSelect v-model="newCondition" label="Kondisi baru" :options="conditionOptions" />
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Alasan</label>
          <textarea
            v-model="conditionReason"
            rows="3"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
            placeholder="Wajib untuk penurunan kondisi (min. 5 karakter)"
          ></textarea>
        </div>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="conditionModal = false">Batal</BaseButton>
          <BaseButton :loading="isSubmitting" @click="submitCondition">Simpan</BaseButton>
        </div>
      </div>
    </BaseModal>

    <BaseModal :is-open="overrideModal" title="Koreksi Manual Eksemplar (Admin)" size="md" @close="overrideModal = false">
      <div class="space-y-4">
        <p class="text-sm text-gray-600">
          Perubahan langsung ke status lain. Setiap aksi wajib alasan dan konfirmasi kode eksemplar.
        </p>
        <BaseSelect v-model="overrideStatus" label="Status tujuan" :options="overrideStatusOptions" />
        <BaseSelect v-model="overrideCondition" label="Kondisi (opsional)" :options="conditionOptions" />
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Alasan (min. 10 karakter)</label>
          <textarea
            v-model="overrideReason"
            rows="3"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
            placeholder="Hasil pemeriksaan fisik / keputusan admin"
          ></textarea>
        </div>
        <BaseInput
          v-model="overrideConfirm"
          label="Ketik ulang kode eksemplar"
          :placeholder="copy?.copy_code ?? 'PIP-EX-0000-0000'"
        />
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="overrideModal = false">Batal</BaseButton>
          <BaseButton variant="danger" :loading="isSubmitting" @click="submitOverride">Terapkan</BaseButton>
        </div>
      </div>
    </BaseModal>

    <BaseModal :is-open="editModal" title="Ubah Lokasi / Catatan" size="md" @close="editModal = false">
      <div class="space-y-4">
        <BaseSelect v-model="editLocationId" label="Lokasi rak" :options="locationOptions" />
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
          <textarea
            v-model="editNotes"
            rows="3"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
          ></textarea>
        </div>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="editModal = false">Batal</BaseButton>
          <BaseButton :loading="isSubmitting" @click="submitEdit">Simpan</BaseButton>
        </div>
      </div>
    </BaseModal>
  </div>
</template>
