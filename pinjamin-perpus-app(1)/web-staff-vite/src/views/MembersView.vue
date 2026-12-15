<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { memberService, membershipService } from '@/services'
import type { Member } from '@/types'
import type { MemberFormData, LookupUserResponse, MemberAuditLogEntry } from '@/services/memberService'
import { institutionalTypeFor, requiresNisn, requiresInstitutionName, institutionNameLabel } from '@/services/memberService'
import { emptyRegion, type RegionValue } from '@/services/regionService'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, BaseSelect, SearchInput, ConfirmDialog, RegionSelect } from '@/components/common'
import { Plus, Edit, Trash2, QrCode, Eye, Download, Ban, CheckCircle, RefreshCw, HandCoins, UserPlus, KeyRound, Loader2, ClipboardList } from 'lucide-vue-next'
import QrcodeVue from 'qrcode.vue'
import { format } from 'date-fns'
import { id as localeId } from 'date-fns/locale'
import { useAuthStore } from '@/stores/auth'
import MembershipRequestsModal from '@/components/members/MembershipRequestsModal.vue'
import MembershipApplicationsModal from '@/components/members/MembershipApplicationsModal.vue'
import confirmationService from '@/services/confirmationService'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()

// Pengajuan pendaftaran anggota (keputusan D-01: di Manajemen Member).
const isRequestsModalOpen = ref(false)
const pendingRegistrations = ref(0)

const canSeeRegistrations = computed(() => authStore.hasPermission('confirmations.view'))

const loadPendingRegistrations = async () => {
  if (!canSeeRegistrations.value) return
  try {
    const response = await confirmationService.getCounts()
    pendingRegistrations.value = response.data?.registrations ?? 0
  } catch {
    pendingRegistrations.value = 0
  }
}

const openRequestsModal = () => {
  isRequestsModalOpen.value = true
}

// Pengajuan keanggotaan dari aplikasi mobile (alur apply-membership).
const isApplicationsModalOpen = ref(false)
const pendingApplications = ref(0)

const canSeeApplications = computed(() => authStore.hasPermission('membership_applications.view'))

const loadPendingApplications = async () => {
  if (!canSeeApplications.value) return
  try {
    const response = await membershipService.getApplications({ status: 'pending', per_page: 1 })
    pendingApplications.value = response.pagination?.total ?? 0
  } catch {
    pendingApplications.value = 0
  }
}

const openApplicationsModal = () => {
  isApplicationsModalOpen.value = true
}

// State
const members = ref<Member[]>([])
const searchQuery = ref('')
const statusFilter = ref('')
const typeFilter = ref('')
const isFormModalOpen = ref(false)
const isDetailModalOpen = ref(false)
const isQRModalOpen = ref(false)
const isDeleteDialogOpen = ref(false)
const isBlockDialogOpen = ref(false)
const editingMember = ref<Member | null>(null)
const selectedMember = ref<Member | null>(null)
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref<string | null>(null)
const qrPassword = ref('')

// Pagination
const currentPage = ref(1)
const totalPages = ref(1)
const perPage = ref(15)

// Form state
const formData = ref<MemberFormData>({
  name: '',
  email: '',
  password: '',
  phone: '',
  address: '',
  type: 'Mahasiswa',
  nik: '',
  identity_type: 'KTP',
  identity_number: '',
  date_of_birth: '',
  gender: '',
  postal_code: '',
  ...emptyRegion(),
  institutional_type: 'NIM',
  institutional_number: '',
  nisn: '',
  institution_name: ''
})

// Mode akun saat menambah member:
// - create   : buat akun baru (email + password baru)
// - existing : pemohon sudah punya akun (pernah login dengan email);
//              Member ditautkan ke User existing tanpa buat akun baru
// - none     : tanpa akun, dilayani sepenuhnya di meja
// Default "tanpa akun" (R17): pendaftaran walk-in tidak memaksa email/password.
const accountMode = ref<'create' | 'existing' | 'none'>('none')

// Hasil cek email akun existing (lookup ke /members/lookup-user)
const lookupResult = ref<LookupUserResponse | null>(null)
const lookupLoading = ref(false)
const lookupEmail = ref('')
const lookupError = ref<string | null>(null)

const checkExistingAccount = async () => {
  if (accountMode.value !== 'existing') return
  const email = (formData.value.email || '').trim()
  if (!email) return
  lookupLoading.value = true
  lookupError.value = null
  try {
    lookupResult.value = await memberService.lookupUser(email)
    lookupEmail.value = email
  } catch {
    lookupError.value = 'Gagal memeriksa email.'
  } finally {
    lookupLoading.value = false
  }
}

// Aksi akun (tautkan / reset password)
const isLinkModalOpen = ref(false)
const isResetModalOpen = ref(false)
const accountEmail = ref('')
const accountPassword = ref('')
const newPassword = ref('')
const isSubmittingAccount = ref(false)
const accountError = ref<string | null>(null)

// Fetch members
const fetchMembers = async () => {
  isLoading.value = true
  error.value = null
  
  try {
    const response = await memberService.getMembers({
      search: searchQuery.value || undefined,
      status: statusFilter.value || undefined,
      type: typeFilter.value || undefined,
      page: currentPage.value,
      per_page: perPage.value
    })
    
    if (response.success) {
      members.value = response.data
      totalPages.value = response.pagination?.last_page || 1
    }
  } catch (err: any) {
    console.error('Error fetching members:', err)
    error.value = 'Gagal memuat data member'
  } finally {
    isLoading.value = false
  }
}

onMounted(() => {
  fetchMembers()
  void loadPendingRegistrations()
  void loadPendingApplications()
  if (route.query.tab === 'requests') {
    openRequestsModal()
  }
  if (route.query.tab === 'applications') {
    openApplicationsModal()
  }
})

// Watch for filter changes
watch([searchQuery, statusFilter, typeFilter], () => {
  currentPage.value = 1
  fetchMembers()
})

// Options — Dosen/Peneliti sudah dihapus dari kategori anggota (D-NIK-5).
const typeOptions = [
  { value: 'Siswa', label: 'Siswa' },
  { value: 'Mahasiswa', label: 'Mahasiswa' },
  { value: 'Umum', label: 'Umum' }
]

const statusOptions = [
  { value: '', label: 'Semua Status' },
  { value: 'active', label: 'Aktif' },
  { value: 'expired', label: 'Kedaluwarsa' },
  { value: 'blocked', label: 'Diblokir' }
]

// Nomor institusi mengikuti tipe anggota (D-NIK-1).
// Umum tidak punya NIS/NIM/NIP, jadi field disembunyikan.
const requiredInstitutionalType = computed(() => institutionalTypeFor(formData.value.type))

// Jenis dokumen identitas (D-NIK-6): NIK hanya untuk KTP/KIA.
const identityTypeOptions = [
  { value: 'KTP', label: 'KTP' },
  { value: 'KIA', label: 'KIA (Kartu Identitas Anak)' },
  { value: 'KTM', label: 'KTM (Kartu Tanda Mahasiswa)' },
  { value: 'Kartu Pelajar', label: 'Kartu Pelajar' },
  { value: 'SIM', label: 'SIM' },
  { value: 'Paspor', label: 'Paspor' }
]

const genderOptions = [
  { value: 'L', label: 'Laki-laki' },
  { value: 'P', label: 'Perempuan' }
]

const requiresNikDocument = computed(() => ['KTP', 'KIA'].includes(formData.value.identity_type || 'KTP'))

// Adapter datar (formData) <-> objek wilayah (RegionSelect).
const regionValue = computed<RegionValue>({
  get: () => ({
    province_code: formData.value.province_code || '',
    province_name: formData.value.province_name || '',
    city_code: formData.value.city_code || '',
    city_name: formData.value.city_name || '',
    district_code: formData.value.district_code || '',
    district_name: formData.value.district_name || '',
    village_code: formData.value.village_code || '',
    village_name: formData.value.village_name || ''
  }),
  set: (value) => {
    Object.assign(formData.value, value)
  }
})
const institutionalLabel = computed(() => requiredInstitutionalType.value ?? 'Nomor Institusi')
const institutionalPlaceholder = computed(() => {
  switch (requiredInstitutionalType.value) {
    case 'NIS':
      return 'Nomor Induk Siswa'
    case 'NIM':
      return 'Nomor Induk Mahasiswa'
    case 'NIP':
      return 'NIP atau NIDN'
    default:
      return ''
  }
})

// D-NIK-4: NISN wajib untuk Siswa, nama sekolah/universitas untuk
// Siswa dan Mahasiswa. Umum tidak punya keduanya.
const showNisn = computed(() => requiresNisn(formData.value.type))
const showInstitutionName = computed(() => requiresInstitutionName(formData.value.type))
const institutionNameFieldLabel = computed(() => institutionNameLabel(formData.value.type))
const institutionNamePlaceholder = computed(() =>
  formData.value.type === 'Mahasiswa' ? 'Contoh: Universitas Indonesia' : 'Contoh: SMA Negeri 1 Bandung'
)

const columns = [
  { key: 'photo', label: 'Foto', width: '60px' },
  { key: 'member_id', label: 'ID Anggota' },
  { key: 'name', label: 'Nama', sortable: true },
  { key: 'email', label: 'Email', sortable: true },
  { key: 'type', label: 'Tipe', sortable: true },
  { key: 'status', label: 'Status', sortable: true },
  { key: 'fines', label: 'Denda', sortable: true },
  { key: 'qr', label: 'QR' },
  { key: 'actions', label: 'Aksi', width: '150px' }
]

// Methods
const openAddModal = () => {
  editingMember.value = null
  accountMode.value = 'none'
  lookupResult.value = null
  lookupEmail.value = ''
  lookupError.value = null
  formData.value = {
    name: '',
    email: '',
    password: '',
    phone: '',
    address: '',
    type: 'Mahasiswa',
    nik: '',
    identity_type: 'KTP',
    identity_number: '',
    date_of_birth: '',
    gender: '',
    postal_code: '',
    ...emptyRegion(),
    institutional_type: 'NIM',
    institutional_number: '',
    nisn: '',
    institution_name: ''
  }
  isFormModalOpen.value = true
}

const openEditModal = (member: Member) => {
  editingMember.value = member
  formData.value = {
    name: member.name,
    email: member.email,
    phone: member.phone || '',
    address: member.address || '',
    // Baris lama bertipe Dosen tetap dibuka apa adanya agar tidak merusak
    // data; tipenya tidak ditawarkan lagi saat mendaftar.
    type: (member.type || member.member_type || 'Mahasiswa') as MemberFormData['type'],
    photo: member.photo || '',
    nik: member.nik || '',
    identity_type: member.identity_type || 'KTP',
    identity_number: member.identity_number || '',
    date_of_birth: member.date_of_birth ? String(member.date_of_birth).slice(0, 10) : '',
    gender: member.gender || '',
    postal_code: member.postal_code || '',
    province_code: member.province_code || '',
    province_name: member.province_name || '',
    city_code: member.city_code || '',
    city_name: member.city_name || '',
    district_code: member.district_code || '',
    district_name: member.district_name || '',
    village_code: member.village_code || '',
    village_name: member.village_name || '',
    institutional_type: (member.institutional_type as 'NIS' | 'NIM' | 'NIP' | 'NIDN' | undefined) ?? institutionalTypeFor(member.type),
    institutional_number: member.institutional_number || '',
    nisn: member.nisn || '',
    institution_name: member.institution_name || ''
  }
  isFormModalOpen.value = true
}

const openDetailModal = (member: Member) => {
  selectedMember.value = member
  isDetailModalOpen.value = true
}

const openQRModal = (member: Member) => {
  selectedMember.value = member
  qrPassword.value = ''
  isQRModalOpen.value = true
}

const confirmDelete = (member: Member) => {
  selectedMember.value = member
  isDeleteDialogOpen.value = true
}

const confirmToggleBlock = (member: Member) => {
  selectedMember.value = member
  isBlockDialogOpen.value = true
}

const goToFines = (member?: Member) => {
  const search = member?.member_id || member?.name || ''
  router.push({
    path: '/fines',
    query: search ? { search } : undefined
  })
}

const handleSave = async () => {
  isSaving.value = true
  error.value = null

  // Cegah permintaan yang pasti ditolak backend, agar petugas langsung tahu.
  const nik = (formData.value.nik || '').replace(/\D/g, '')
  const isNew = !editingMember.value
  const requiresNik = requiresNikDocument.value

  // D-NIK-6: NIK hanya wajib untuk KTP/KIA. Bila NIK dikirim, tetap 16 digit.
  if (requiresNik && nik.length !== 16) {
    error.value = 'NIK wajib diisi dan harus 16 digit angka untuk identitas KTP/KIA'
    isSaving.value = false
    return
  }

  if (!requiresNik && nik !== '' && nik.length !== 16) {
    error.value = 'NIK harus 16 digit angka'
    isSaving.value = false
    return
  }

  // Dokumen selain KTP/KIA memakai nomor pada dokumennya (boleh nomor
  // institusi bila nomornya sama, mis. NIM pada KTM).
  if (!requiresNik) {
    const documentNumber = (formData.value.identity_number || '').trim()
    const institutionalNumber = (formData.value.institutional_number || '').trim()

    if (!documentNumber && !institutionalNumber) {
      error.value = `Nomor dokumen ${formData.value.identity_type} wajib diisi`
      isSaving.value = false
      return
    }
  }

  if (!formData.value.date_of_birth) {
    error.value = 'Tanggal lahir wajib diisi'
    isSaving.value = false
    return
  }

  const postalCode = (formData.value.postal_code || '').trim()
  if (postalCode !== '' && !/^\d{5}$/.test(postalCode)) {
    error.value = 'Kode pos harus 5 digit angka'
    isSaving.value = false
    return
  }

  if (
    !formData.value.province_name ||
    !formData.value.city_name ||
    !formData.value.district_name ||
    !formData.value.village_name
  ) {
    error.value = 'Provinsi, kota/kabupaten, kecamatan, dan kelurahan/desa wajib diisi'
    isSaving.value = false
    return
  }

  if (isNew && formData.value.phone && !/^(08|\+62)\d{8,12}$/.test(formData.value.phone.replace(/[\s-]/g, ''))) {
    error.value = 'Nomor telepon harus format Indonesia, contoh 081234567890'
    isSaving.value = false
    return
  }

  const requiredType = institutionalTypeFor(formData.value.type)
  if (requiredType && !(formData.value.institutional_number || '').trim()) {
    error.value = `Nomor ${requiredType} wajib diisi untuk anggota ${formData.value.type}`
    isSaving.value = false
    return
  }

  // D-NIK-4: NISN khusus Siswa, nama sekolah/universitas untuk
  // Siswa dan Mahasiswa.
  const nisn = (formData.value.nisn || '').replace(/\D/g, '')
  if (requiresNisn(formData.value.type)) {
    if (nisn.length !== 10) {
      error.value = 'NISN wajib diisi dan harus 10 digit angka'
      isSaving.value = false
      return
    }
  }

  if (requiresInstitutionName(formData.value.type) && !(formData.value.institution_name || '').trim()) {
    error.value = `${institutionNameLabel(formData.value.type)} wajib diisi untuk anggota ${formData.value.type}`
    isSaving.value = false
    return
  }

  // Jenis nomor selalu diturunkan dari tipe anggota, bukan dipilih bebas.
  // Umum tidak punya nomor institusi, NISN, maupun nama sekolah.
  formData.value.institutional_type = requiredType
  formData.value.nisn = requiresNisn(formData.value.type) ? nisn : ''
  if (!requiresInstitutionName(formData.value.type)) {
    formData.value.institution_name = ''
  }
  if (!requiredType) {
    formData.value.institutional_number = ''
  }

  // Mode "pakai akun existing": pastikan email sudah dicek dan bisa ditautkan
  if (!editingMember.value && accountMode.value === 'existing') {
    const email = (formData.value.email || '').trim()
    if (!email) {
      error.value = 'Email akun existing wajib diisi'
      isSaving.value = false
      return
    }
    if (!lookupResult.value || lookupEmail.value !== email) {
      await checkExistingAccount()
    }
    if (!lookupResult.value?.can_link) {
      error.value = lookupResult.value?.reason || 'Email tidak dapat ditautkan ke anggota. Periksa kembali.'
      isSaving.value = false
      return
    }
  }

  try {
    // NIK kosong tidak dikirim saat edit supaya data lama tidak tertimpa
    // nilai kosong (mis. staff tanpa izin melihat NIK penuh).
    const payload: MemberFormData = { ...formData.value }
    if (!(formData.value.nik || '').trim()) {
      delete payload.nik
    }

    if (editingMember.value) {
      await memberService.updateMember(editingMember.value.id, payload)
    } else {
      // Anggota tanpa akun: email & password tidak diperlukan sama sekali.
      // Mode existing: Member ditautkan ke akun yang sudah ada.
      const useExisting = accountMode.value === 'existing'
      const createPayload: MemberFormData = {
        ...payload,
        nik,
        create_account: accountMode.value === 'create',
        use_existing_account: useExisting
      }
      if (accountMode.value === 'none') {
        delete createPayload.email
        delete createPayload.password
      } else if (useExisting) {
        delete createPayload.password
      }
      await memberService.createMember(createPayload)
    }
    
    isFormModalOpen.value = false
    fetchMembers()
  } catch (err: any) {
    console.error('Error saving member:', err)
    error.value = err.response?.data?.message || 'Gagal menyimpan data member'
  } finally {
    isSaving.value = false
  }
}

// Buka modal tautkan akun untuk anggota tanpa akun
const openLinkModal = (member: Member) => {
  selectedMember.value = member
  accountEmail.value = member.email || ''
  accountPassword.value = ''
  accountError.value = null
  isLinkModalOpen.value = true
}

const handleLinkAccount = async () => {
  if (!selectedMember.value) return
  isSubmittingAccount.value = true
  accountError.value = null

  try {
    await memberService.linkAccount(selectedMember.value.id, {
      email: accountEmail.value,
      password: accountPassword.value
    })
    isLinkModalOpen.value = false
    fetchMembers()
  } catch (err: any) {
    accountError.value = err.response?.data?.message || 'Gagal menautkan akun'
  } finally {
    isSubmittingAccount.value = false
  }
}

// Buka modal reset password
const openResetModal = (member: Member) => {
  selectedMember.value = member
  newPassword.value = ''
  accountError.value = null
  isResetModalOpen.value = true
}

const handleResetPassword = async () => {
  if (!selectedMember.value) return
  isSubmittingAccount.value = true
  accountError.value = null

  try {
    await memberService.resetPassword(selectedMember.value.id, newPassword.value)
    isResetModalOpen.value = false
  } catch (err: any) {
    accountError.value = err.response?.data?.message || 'Gagal mereset password'
  } finally {
    isSubmittingAccount.value = false
  }
}

// Verifikasi identitas fisik (R4/R18)
const isVerifyModalOpen = ref(false)
const verifyType = ref('KTP')
const verifyNote = ref('')
const verifyConfirmed = ref(false)
const verifyError = ref<string | null>(null)
const isVerifying = ref(false)

const openVerifyModal = (member: Member) => {
  selectedMember.value = member
  verifyType.value = member.identity_checked_type || member.identity_type || 'KTP'
  verifyNote.value = ''
  verifyConfirmed.value = false
  verifyError.value = null
  isVerifyModalOpen.value = true
}

const handleVerifyIdentity = async () => {
  if (!selectedMember.value) return
  isVerifying.value = true
  verifyError.value = null

  try {
    const response = await memberService.verifyIdentity(selectedMember.value.id, {
      identity_checked_type: verifyType.value,
      identity_check_confirmed: verifyConfirmed.value,
      note: verifyNote.value.trim() || undefined
    })
    // Segarkan data di daftar dan detail agar status verifikasi terbaru.
    await fetchMembers()
    selectedMember.value = { ...selectedMember.value, ...response.data }
    isVerifyModalOpen.value = false
  } catch (err: any) {
    verifyError.value = err.response?.data?.message || 'Gagal mencatat verifikasi identitas'
  } finally {
    isVerifying.value = false
  }
}

// Riwayat anggota (R22)
const isAuditModalOpen = ref(false)
const auditLogs = ref<MemberAuditLogEntry[]>([])
const auditLoading = ref(false)
const auditError = ref<string | null>(null)

const actionLabel = (action: string): string => {
  switch (action) {
    case 'member.created':
      return 'Anggota didaftarkan'
    case 'member.updated':
      return 'Data diperbarui'
    case 'member.identity_verified':
      return 'Identitas diverifikasi'
    case 'member.account_linked':
      return 'Akun ditautkan'
    case 'member.password_reset':
      return 'Password direset petugas'
    case 'membership.expired':
      return 'Keanggotaan kedaluwarsa'
    default:
      return action
  }
}

const openAuditModal = async (member: Member) => {
  selectedMember.value = member
  auditLogs.value = []
  auditError.value = null
  isAuditModalOpen.value = true
  auditLoading.value = true

  try {
    const response = await memberService.getMemberAuditLogs(member.id)
    auditLogs.value = response.data?.logs ?? []
  } catch {
    auditError.value = 'Gagal memuat riwayat anggota.'
  } finally {
    auditLoading.value = false
  }
}

// Anggota tanpa akun tidak punya email login.
const hasAccount = (member: Member) => member.user_id != null

const handleDelete = async () => {
  if (!selectedMember.value) return
  
  try {
    await memberService.deleteMember(selectedMember.value.id)
    isDeleteDialogOpen.value = false
    fetchMembers()
  } catch (err: any) {
    console.error('Error deleting member:', err)
    error.value = err.response?.data?.message || 'Gagal menghapus member'
  }
}

const handleToggleBlock = async () => {
  if (!selectedMember.value) return
  
  try {
    const newStatus = selectedMember.value.status === 'active' ? 'blocked' : 'active'
    await memberService.updateStatus(selectedMember.value.id, newStatus)
    isBlockDialogOpen.value = false
    fetchMembers()
  } catch (err: any) {
    console.error('Error updating status:', err)
    error.value = err.response?.data?.message || 'Gagal mengubah status member'
  }
}

const getQRData = (member: Member) => {
  const data: Record<string, any> = {
    type: 'member',
    id: member.id,
    member_id: member.member_id || member.memberID,
    name: member.name,
    email: member.email
  }
  if (qrPassword.value) {
    data.password = qrPassword.value
  }
  return JSON.stringify(data)
}

const downloadQR = () => {
  const canvas = document.querySelector('#qr-canvas canvas') as HTMLCanvasElement
  if (canvas && selectedMember.value) {
    const link = document.createElement('a')
    link.download = `QR-${selectedMember.value.member_id || selectedMember.value.memberID}.png`
    link.href = canvas.toDataURL('image/png')
    link.click()
  }
}

const getTypeLabel = (type: string) => {
  const labels: Record<string, string> = {
    'mahasiswa': 'Mahasiswa',
    'siswa': 'Siswa',
    'staff': 'Staff',
    'umum': 'Umum'
  }
  return labels[type] || type
}

const getStatusVariant = (status: string): 'success' | 'warning' | 'info' | 'danger' | 'default' => {
  const variants: Record<string, 'success' | 'warning' | 'info' | 'danger' | 'default'> = {
    'active': 'success',
    'expired': 'warning',
    'blocked': 'danger',
    'pending': 'warning'
  }
  return variants[status] || 'default'
}

const getStatusLabel = (status: string) => {
  const labels: Record<string, string> = {
    'active': 'Aktif',
    'expired': 'Kedaluwarsa',
    'blocked': 'Diblokir',
    'pending': 'Pending'
  }
  return labels[status] || status
}

const formatCurrency = (value: number) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(value)
const formatDate = (date: string) => format(new Date(date), 'dd MMM yyyy', { locale: localeId })
const formatDateTime = (value?: string | null) =>
  value ? format(new Date(value), 'dd MMM yyyy HH:mm', { locale: localeId }) : '—'
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Manajemen Member</h1>
        <p class="text-gray-500">Kelola anggota perpustakaan</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" @click="fetchMembers" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton
          v-if="canSeeRegistrations"
          variant="secondary"
          @click="openRequestsModal"
        >
          <UserPlus class="w-4 h-4" />
          Pengajuan
          <span
            v-if="pendingRegistrations > 0"
            class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700"
          >
            {{ pendingRegistrations }}
          </span>
        </BaseButton>
        <BaseButton
          v-if="canSeeApplications"
          variant="secondary"
          @click="openApplicationsModal"
        >
          <ClipboardList class="w-4 h-4" />
          Pengajuan Mobile
          <span
            v-if="pendingApplications > 0"
            class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700"
          >
            {{ pendingApplications }}
          </span>
        </BaseButton>
        <BaseButton v-if="authStore.hasPermission('members.create')" @click="openAddModal">
          <Plus class="w-4 h-4" />
          Tambah Member
        </BaseButton>
      </div>
    </div>

    <MembershipRequestsModal
      :is-open="isRequestsModalOpen"
      @close="isRequestsModalOpen = false"
      @updated="loadPendingRegistrations"
    />

    <MembershipApplicationsModal
      :is-open="isApplicationsModalOpen"
      @close="isApplicationsModalOpen = false"
      @updated="loadPendingApplications"
    />

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <!-- Filters -->
    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari nama, email, atau NIM/NIP..." />
        </div>
        <div class="sm:w-40">
          <BaseSelect v-model="statusFilter" :options="statusOptions" />
        </div>
        <div class="sm:w-40">
          <BaseSelect v-model="typeFilter" :options="[{ value: '', label: 'Semua Tipe' }, ...typeOptions]" />
        </div>
      </div>
    </BaseCard>

    <!-- Data Table -->
    <BaseCard :no-padding="true">
      <DataTable :columns="columns" :data="members" :loading="isLoading">
        <template #photo="{ row }">
          <img 
            :src="row.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(row.name)}&background=10b981&color=fff`" 
            :alt="row.name" 
            class="w-10 h-10 rounded-full object-cover" 
          />
        </template>
        
        <template #member_id="{ row }">
          <span class="font-mono text-sm font-medium text-primary-600">{{ row.member_id || '-' }}</span>
        </template>
        
        <template #name="{ row }">
          <div class="font-medium text-gray-900">{{ row.name }}</div>
          <div class="text-sm text-gray-500">{{ row.phone || '-' }}</div>
        </template>
        
        <template #type="{ row }">
          <BaseBadge>{{ getTypeLabel(row.type) }}</BaseBadge>
        </template>
        
        <template #status="{ row }">
          <BaseBadge :variant="getStatusVariant(row.status)">
            {{ getStatusLabel(row.status) }}
          </BaseBadge>
        </template>
        
        <template #fines="{ row }">
          <div class="flex items-center gap-2">
            <span :class="(row.total_fines || 0) > 0 ? 'text-red-600 font-medium' : 'text-gray-500'">
              {{ (row.total_fines || 0) > 0 ? formatCurrency(row.total_fines) : '-' }}
            </span>
            <BaseButton 
              v-if="(row.total_fines || 0) > 0" 
              variant="ghost" 
              size="sm" 
              @click.stop="goToFines(row)"
              title="Kelola di Halaman Denda"
            >
              <HandCoins class="w-4 h-4 text-amber-600" />
            </BaseButton>
          </div>
        </template>
        
        <template #qr="{ row }">
          <BaseButton variant="ghost" size="sm" @click.stop="openQRModal(row)">
            <QrCode class="w-4 h-4" />
          </BaseButton>
        </template>
        
        <template #actions="{ row }">
          <div class="flex items-center gap-1">
            <BaseButton variant="ghost" size="sm" @click.stop="openDetailModal(row)">
              <Eye class="w-4 h-4" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('members.update')"
              variant="ghost"
              size="sm"
              @click.stop="openEditModal(row)"
            >
              <Edit class="w-4 h-4" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('members.status')"
              variant="ghost"
              size="sm"
              @click.stop="confirmToggleBlock(row)"
            >
              <Ban v-if="row.status === 'active'" class="w-4 h-4 text-amber-500" />
              <CheckCircle v-else class="w-4 h-4 text-green-500" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('members.delete')"
              variant="ghost"
              size="sm"
              @click.stop="confirmDelete(row)"
            >
              <Trash2 class="w-4 h-4 text-red-500" />
            </BaseButton>
          </div>
        </template>
      </DataTable>
      
      <!-- Pagination -->
      <div v-if="totalPages > 1" class="flex justify-center gap-2 p-4 border-t">
        <BaseButton 
          variant="secondary" 
          size="sm" 
          :disabled="currentPage === 1"
          @click="currentPage--; fetchMembers()"
        >
          Sebelumnya
        </BaseButton>
        <span class="px-4 py-2 text-sm text-gray-600">
          Halaman {{ currentPage }} dari {{ totalPages }}
        </span>
        <BaseButton 
          variant="secondary" 
          size="sm" 
          :disabled="currentPage === totalPages"
          @click="currentPage++; fetchMembers()"
        >
          Selanjutnya
        </BaseButton>
      </div>
    </BaseCard>

    <!-- Add/Edit Modal -->
    <BaseModal
      :is-open="isFormModalOpen"
      :title="editingMember ? 'Edit Member' : 'Tambah Member Baru'"
      size="lg"
      @close="isFormModalOpen = false"
    >
      <form @submit.prevent="handleSave" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <BaseInput v-model="formData.name" label="Nama Lengkap" placeholder="Masukkan nama" required />
          <BaseInput v-model="formData.phone" label="No. HP" type="tel" placeholder="08xxxxxxxxxx" required />
          <BaseSelect
            v-model="formData.identity_type"
            label="Jenis identitas"
            :options="identityTypeOptions"
            required
          />
          <BaseInput
            v-if="requiresNikDocument"
            v-model="formData.nik"
            label="NIK (sesuai KTP/KIA)"
            placeholder="16 digit angka"
            inputmode="numeric"
            maxlength="16"
            required
          />
          <BaseInput
            v-else
            v-model="formData.identity_number"
            label="Nomor dokumen identitas"
            placeholder="Nomor pada kartu/paspor"
          />
          <BaseInput
            v-model="formData.date_of_birth"
            label="Tanggal lahir"
            type="date"
            required
          />
          <BaseSelect v-model="formData.gender" label="Jenis kelamin" :options="genderOptions" />
          <BaseSelect v-model="formData.type" label="Tipe Member" :options="typeOptions" required />
          <BaseInput
            v-if="requiredInstitutionalType"
            v-model="formData.institutional_number"
            :label="institutionalLabel"
            :placeholder="institutionalPlaceholder"
            required
          />
          <BaseInput
            v-if="showNisn"
            v-model="formData.nisn"
            label="NISN"
            placeholder="10 digit angka"
            inputmode="numeric"
            maxlength="10"
            required
          />
          <BaseInput
            v-if="showInstitutionName"
            v-model="formData.institution_name"
            :label="institutionNameFieldLabel"
            :placeholder="institutionNamePlaceholder"
            required
          />
          <BaseInput
            v-if="accountMode !== 'none' || editingMember"
            v-model="formData.email"
            :label="!editingMember && accountMode === 'existing' ? 'Email Akun Existing' : 'Email'"
            type="email"
            placeholder="email@example.com"
            :required="!!editingMember || accountMode !== 'none'"
            @blur="checkExistingAccount"
          />
          <BaseInput
            v-if="!editingMember && accountMode === 'create'"
            v-model="formData.password"
            label="Password"
            type="password"
            placeholder="Minimal 8 karakter"
            required
          />
        </div>

        <!-- Status cek email akun existing -->
        <div
          v-if="!editingMember && accountMode === 'existing' && formData.email"
          class="rounded-xl border p-3 text-sm"
          :class="
            lookupLoading
              ? 'border-gray-200 bg-gray-50 text-gray-600'
              : lookupError
                ? 'border-red-200 bg-red-50 text-red-700'
                : lookupResult?.found && lookupResult?.can_link
                  ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                  : lookupResult?.found
                    ? 'border-red-200 bg-red-50 text-red-700'
                    : 'border-amber-200 bg-amber-50 text-amber-700'
          "
        >
          <p v-if="lookupLoading" class="flex items-center gap-2">
            <Loader2 class="h-4 w-4 animate-spin" /> Memeriksa email...
          </p>
          <p v-else-if="lookupError">{{ lookupError }}</p>
          <template v-else-if="lookupResult?.found">
            <p v-if="lookupResult.can_link" class="font-medium">
              ✓ Akun ditemukan: {{ lookupResult.user?.name }} ({{ lookupResult.user?.email }}) — siap ditautkan.
            </p>
            <p v-else>{{ lookupResult.reason }}</p>
          </template>
          <p v-else>{{ lookupResult?.reason || 'Belum ada akun dengan email ini.' }}</p>
        </div>
        <BaseInput v-model="formData.address" label="Alamat" placeholder="Masukkan alamat lengkap" required />

        <RegionSelect v-model="regionValue" :disabled="false" />

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <BaseInput
            v-model="formData.postal_code"
            label="Kode pos"
            placeholder="5 digit angka"
            inputmode="numeric"
            maxlength="5"
          />
        </div>

        <BaseInput v-model="formData.photo" label="URL Foto" placeholder="https://..." />


        <!-- Mode akun: buat baru / pakai existing / tanpa akun -->
        <div v-if="!editingMember" class="rounded-xl border border-gray-200 bg-gray-50 p-4">
          <p class="mb-2 text-sm font-medium text-gray-900">Akun aplikasi</p>
          <p class="mb-3 text-xs text-gray-500">
            Default: tanpa akun. Pilih "Buat akun baru" hanya bila anggota ingin memakai aplikasi mobile.
          </p>
          <div class="space-y-2">
            <label class="flex items-start gap-3 cursor-pointer">
              <input
                type="radio"
                name="account-mode"
                value="create"
                v-model="accountMode"
                class="mt-0.5 h-4 w-4 border-gray-300 text-emerald-600 focus:ring-emerald-500"
              />
              <span>
                <span class="block text-sm font-medium text-gray-900">Buat akun baru</span>
                <span class="block text-xs text-gray-500 mt-0.5">
                  Email dan password baru dibuatkan untuk anggota ini.
                </span>
              </span>
            </label>
            <label class="flex items-start gap-3 cursor-pointer">
              <input
                type="radio"
                name="account-mode"
                value="existing"
                v-model="accountMode"
                class="mt-0.5 h-4 w-4 border-gray-300 text-emerald-600 focus:ring-emerald-500"
              />
              <span>
                <span class="block text-sm font-medium text-gray-900">Pakai akun existing</span>
                <span class="block text-xs text-gray-500 mt-0.5">
                  Pemohon sudah pernah login dengan email (misal dari aplikasi mobile).
                  Member ditautkan ke akun itu — tanpa membuat akun baru, password tidak berubah.
                </span>
              </span>
            </label>
            <label class="flex items-start gap-3 cursor-pointer">
              <input
                type="radio"
                name="account-mode"
                value="none"
                v-model="accountMode"
                class="mt-0.5 h-4 w-4 border-gray-300 text-emerald-600 focus:ring-emerald-500"
              />
              <span>
                <span class="block text-sm font-medium text-gray-900">Daftarkan tanpa akun aplikasi (disarankan)</span>
                <span class="block text-xs text-gray-500 mt-0.5">
                  Untuk pengunjung yang tidak punya email. Anggota tetap mendapat nomor anggota
                  dan bisa meminjam lewat meja. Akun bisa ditautkan nanti.
                </span>
              </span>
            </label>
          </div>
        </div>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isFormModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="handleSave">
            {{ editingMember ? 'Simpan Perubahan' : 'Tambah Member' }}
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Detail Modal -->
    <BaseModal
      :is-open="isDetailModalOpen"
      :title="selectedMember?.name || 'Detail Member'"
      size="lg"
      @close="isDetailModalOpen = false"
    >
      <div v-if="selectedMember" class="space-y-6">
        <div class="flex gap-6">
          <img 
            :src="selectedMember.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(selectedMember.name)}&background=10b981&color=fff`" 
            :alt="selectedMember.name" 
            class="w-24 h-24 rounded-full object-cover shadow-md" 
          />
          <div class="space-y-2">
            <div class="flex items-center gap-2">
              <span class="text-xl font-bold text-gray-900">{{ selectedMember.name }}</span>
              <BaseBadge :variant="getStatusVariant(selectedMember.status)">
                {{ getStatusLabel(selectedMember.status) }}
              </BaseBadge>
            </div>
            <p class="text-gray-500">{{ selectedMember.email }}</p>
            <p class="text-gray-500">{{ selectedMember.phone || '-' }}</p>
            <BaseBadge>{{ getTypeLabel(selectedMember.type) }}</BaseBadge>
          </div>
        </div>
        
        <div class="grid grid-cols-4 gap-4 p-4 bg-gray-50 rounded-xl">
          <div class="text-center">
            <p class="text-lg font-bold text-primary-600 font-mono">{{ selectedMember.member_id || '-' }}</p>
            <p class="text-sm text-gray-500">ID Anggota</p>
          </div>
          <div class="text-center">
            <p
              :class="['text-lg font-bold', hasAccount(selectedMember) ? 'text-emerald-600' : 'text-gray-400']"
            >
              {{ hasAccount(selectedMember) ? 'Aktif' : 'Tanpa Akun' }}
            </p>
            <p class="text-sm text-gray-500">Akun Aplikasi</p>
          </div>
          <div class="text-center">
            <p class="text-2xl font-bold text-blue-600">{{ selectedMember.active_borrowings_count || 0 }}</p>
            <p class="text-sm text-gray-500">Pinjaman Aktif</p>
          </div>
          <div class="text-center">
            <p :class="['text-2xl font-bold', (selectedMember.total_fines || 0) > 0 ? 'text-red-600' : 'text-green-600']">
              {{ formatCurrency(selectedMember.total_fines || 0) }}
            </p>
            <p class="text-sm text-gray-500">Total Denda</p>
            <div v-if="(selectedMember.total_fines || 0) > 0" class="mt-2 flex justify-center">
              <BaseButton size="sm" @click="isDetailModalOpen = false; goToFines(selectedMember!)">
                <HandCoins class="w-3 h-3" />
                Kelola Denda
              </BaseButton>
            </div>
          </div>
        </div>
        
        <div>
          <p class="text-sm text-gray-500 mb-1">Alamat</p>
          <p class="text-gray-700">{{ selectedMember.address || '-' }}</p>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <p class="text-sm text-gray-500 mb-1">Identitas</p>
            <p class="text-gray-700">
              {{ selectedMember.identity_type || 'KTP' }}:
              {{ selectedMember.nik || selectedMember.nik_masked || selectedMember.identity_number || '-' }}
            </p>
          </div>
          <div>
            <p class="text-sm text-gray-500 mb-1">Verifikasi identitas</p>
            <p class="text-gray-700">
              <template v-if="selectedMember.identity_verified_at">
                Terverifikasi {{ selectedMember.identity_checked_type }} · {{ formatDate(selectedMember.identity_verified_at) }}
              </template>
              <template v-else>Belum diverifikasi</template>
            </p>
          </div>
          <div>
            <p class="text-sm text-gray-500 mb-1">Tanggal lahir</p>
            <p class="text-gray-700">{{ selectedMember.date_of_birth ? formatDate(selectedMember.date_of_birth) : '-' }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500 mb-1">Wilayah</p>
            <p class="text-gray-700">
              {{ [selectedMember.village_name, selectedMember.district_name, selectedMember.city_name, selectedMember.province_name]
                .filter(Boolean).join(', ') || '-' }}
              <span v-if="selectedMember.postal_code"> · {{ selectedMember.postal_code }}</span>
            </p>
          </div>
        </div>
        
        <div>
          <p class="text-sm text-gray-500 mb-1">Terdaftar Sejak</p>
          <p class="text-gray-700">{{ formatDate(selectedMember.created_at) }}</p>
        </div>

        <!-- Aksi akun: hanya tampil sesuai izin dan status akun -->
        <div class="flex flex-wrap gap-2 pt-2 border-t border-gray-100">
          <BaseButton
            v-if="!hasAccount(selectedMember) && authStore.hasPermission('members.create')"
            size="sm"
            @click="isDetailModalOpen = false; openLinkModal(selectedMember!)"
          >
            <UserPlus class="w-3 h-3" />
            Tautkan Akun
          </BaseButton>
          <BaseButton
            v-if="hasAccount(selectedMember) && authStore.hasPermission('members.reset_password')"
            size="sm"
            variant="secondary"
            @click="isDetailModalOpen = false; openResetModal(selectedMember!)"
          >
            <KeyRound class="w-3 h-3" />
            Reset Password
          </BaseButton>
          <BaseButton
            v-if="authStore.hasPermission('members.update')"
            size="sm"
            variant="secondary"
            @click="isDetailModalOpen = false; openVerifyModal(selectedMember!)"
          >
            <CheckCircle class="w-3 h-3" />
            Verifikasi Identitas
          </BaseButton>
          <BaseButton
            v-if="authStore.hasPermission('members.view')"
            size="sm"
            variant="secondary"
            @click="isDetailModalOpen = false; openAuditModal(selectedMember!)"
          >
            <ClipboardList class="w-3 h-3" />
            Riwayat
          </BaseButton>
        </div>
      </div>
    </BaseModal>

    <!-- Tautkan Akun Modal -->
    <BaseModal
      :is-open="isLinkModalOpen"
      title="Tautkan Akun Aplikasi"
      size="sm"
      @close="isLinkModalOpen = false"
    >
      <div v-if="selectedMember" class="space-y-4">
        <p class="text-sm text-gray-500">
          Anggota <span class="font-medium text-gray-900">{{ selectedMember.name }}</span>
          ({{ selectedMember.member_id }}) belum punya akun. Tautkan agar bisa memakai aplikasi mobile.
        </p>

        <div v-if="accountError" class="rounded-xl bg-red-50 border border-red-200 p-3 text-sm text-red-700">
          {{ accountError }}
        </div>

        <BaseInput v-model="accountEmail" label="Email" type="email" placeholder="email@example.com" required />
        <BaseInput
          v-model="accountPassword"
          label="Password"
          type="password"
          placeholder="Minimal 6 karakter"
          required
        />
      </div>
      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isLinkModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSubmittingAccount" @click="handleLinkAccount">Tautkan Akun</BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Reset Password Modal -->
    <BaseModal
      :is-open="isResetModalOpen"
      title="Reset Password Anggota"
      size="sm"
      @close="isResetModalOpen = false"
    >
      <div v-if="selectedMember" class="space-y-4">
        <p class="text-sm text-gray-500">
          Atur ulang password untuk
          <span class="font-medium text-gray-900">{{ selectedMember.name }}</span>.
          Anggota akan diminta login memakai password baru.
        </p>

        <div v-if="accountError" class="rounded-xl bg-red-50 border border-red-200 p-3 text-sm text-red-700">
          {{ accountError }}
        </div>

        <BaseInput
          v-model="newPassword"
          label="Password Baru"
          type="password"
          placeholder="Minimal 8 karakter"
          required
        />
      </div>
      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isResetModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSubmittingAccount" @click="handleResetPassword">Reset Password</BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Verifikasi Identitas Modal (dokumen asli diperiksa petugas) -->
    <BaseModal
      :is-open="isVerifyModalOpen"
      title="Verifikasi Identitas"
      size="sm"
      @close="isVerifyModalOpen = false"
    >
      <div v-if="selectedMember" class="space-y-4">
        <p class="text-sm text-gray-500">
          Periksa dokumen asli
          <span class="font-medium text-gray-900">{{ selectedMember.name }}</span>,
          lalu cocokkan dengan data yang tersimpan. Tidak ada foto dokumen yang diunggah.
        </p>

        <div class="rounded-xl bg-gray-50 border border-gray-200 p-3 text-sm text-gray-700">
          <p>NIK / nomor identitas: {{ selectedMember.nik || selectedMember.nik_masked || selectedMember.identity_number || '-' }}</p>
          <p>Tanggal lahir: {{ selectedMember.date_of_birth ? formatDate(selectedMember.date_of_birth) : '-' }}</p>
        </div>

        <div v-if="verifyError" class="rounded-xl bg-red-50 border border-red-200 p-3 text-sm text-red-700">
          {{ verifyError }}
        </div>

        <BaseSelect v-model="verifyType" label="Dokumen yang diperiksa" :options="identityTypeOptions" required />
        <BaseInput v-model="verifyNote" label="Catatan (opsional)" placeholder="Mis. KTP asli diperiksa di meja layanan" />

        <label class="flex items-start gap-2 cursor-pointer">
          <input
            type="checkbox"
            v-model="verifyConfirmed"
            class="mt-0.5 h-4 w-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
          />
          <span class="text-sm text-gray-700">
            Saya sudah memeriksa dokumen <span class="font-medium">asli</span> dan mencocokkannya
            dengan data di atas.
          </span>
        </label>
      </div>
      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isVerifyModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isVerifying" :disabled="!verifyConfirmed" @click="handleVerifyIdentity">Simpan Verifikasi</BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- R22: Riwayat perubahan & verifikasi anggota -->
    <BaseModal
      :is-open="isAuditModalOpen"
      title="Riwayat Anggota"
      size="lg"
      @close="isAuditModalOpen = false"
    >
      <div class="space-y-3">
        <p class="text-sm text-gray-600">
          Perubahan data dan verifikasi identitas
          <span class="font-medium text-gray-900">{{ selectedMember?.name }}</span>.
          NIK selalu tersamar di riwayat.
        </p>

        <p v-if="auditLoading" class="flex items-center gap-2 text-sm text-gray-500">
          <Loader2 class="h-4 w-4 animate-spin" /> Memuat riwayat...
        </p>
        <p v-else-if="auditError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
          {{ auditError }}
        </p>
        <p v-else-if="auditLogs.length === 0" class="py-8 text-center text-sm text-gray-500">
          Belum ada riwayat untuk anggota ini.
        </p>
        <ul v-else class="max-h-[55vh] divide-y divide-gray-100 overflow-y-auto">
          <li v-for="log in auditLogs" :key="log.id" class="py-2.5">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <span class="text-sm font-medium text-gray-900">{{ actionLabel(log.action) }}</span>
              <span class="text-xs text-gray-500">{{ formatDateTime(log.created_at) }}</span>
            </div>
            <p class="text-xs text-gray-500">
              {{ log.actor_type === 'system' ? 'Sistem' : log.actor_name || 'Tidak diketahui' }}
              <span v-if="log.changed_fields && log.changed_fields.length">
                · Kolom: {{ log.changed_fields.join(', ') }}
              </span>
            </p>
            <p v-if="log.notes" class="mt-0.5 text-xs text-gray-600">{{ log.notes }}</p>
          </li>
        </ul>
      </div>
      <template #footer>
        <div class="flex justify-end">
          <BaseButton variant="secondary" @click="isAuditModalOpen = false">Tutup</BaseButton>
        </div>
      </template>
    </BaseModal>
    <BaseModal
      :is-open="isQRModalOpen"
      title="QR Code Member"
      size="sm"
      @close="isQRModalOpen = false"
    >
      <div v-if="selectedMember" class="text-center space-y-4">
        <p class="font-medium text-gray-900">{{ selectedMember.name }}</p>
        <p class="text-sm text-gray-500">ID: {{ selectedMember.member_id || selectedMember.memberID }}</p>
        
        <!-- Password input for QR login -->
        <div class="text-left">
          <label class="block text-sm font-medium text-gray-700 mb-1">Password Member <span class="text-red-500">*</span></label>
          <input
            v-model="qrPassword"
            type="text"
            placeholder="Masukkan password member untuk QR login"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
          />
          <p class="text-xs text-gray-400 mt-1">Password diperlukan agar member dapat login via scan QR Code di aplikasi mobile</p>
        </div>

        <div id="qr-canvas" class="flex justify-center py-4">
          <QrcodeVue :value="getQRData(selectedMember)" :size="200" level="H" />
        </div>
        <p v-if="!qrPassword" class="text-xs text-amber-600 font-medium">⚠ QR belum berisi password — member tidak bisa login via QR scan</p>
        <p v-else class="text-xs text-green-600 font-medium">✓ QR sudah lengkap dengan password untuk login</p>
        <BaseButton @click="downloadQR" class="w-full">
          <Download class="w-4 h-4" />
          Download QR Code
        </BaseButton>
      </div>
    </BaseModal>

    <!-- Delete Confirmation -->
    <ConfirmDialog
      :is-open="isDeleteDialogOpen"
      title="Hapus Member"
      :message="`Apakah Anda yakin ingin menghapus member '${selectedMember?.name}'? Tindakan ini tidak dapat dibatalkan.`"
      type="danger"
      confirm-text="Hapus"
      @confirm="handleDelete"
      @cancel="isDeleteDialogOpen = false"
    />

    <!-- Block/Unblock Confirmation -->
    <ConfirmDialog
      :is-open="isBlockDialogOpen"
      :title="selectedMember?.status === 'active' ? 'Blokir Member' : 'Aktifkan Member'"
      :message="selectedMember?.status === 'active' 
        ? `Apakah Anda yakin ingin memblokir member '${selectedMember?.name}'?` 
        : `Apakah Anda yakin ingin mengaktifkan kembali member '${selectedMember?.name}'?`"
      :type="selectedMember?.status === 'active' ? 'warning' : 'success'"
      :confirm-text="selectedMember?.status === 'active' ? 'Blokir' : 'Aktifkan'"
      @confirm="handleToggleBlock"
      @cancel="isBlockDialogOpen = false"
    />
  </div>
</template>
