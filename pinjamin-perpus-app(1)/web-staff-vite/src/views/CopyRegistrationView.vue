<script setup lang="ts">
import CopySubNav from '@/components/copies/CopySubNav.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { bookService, copyService } from '@/services'
import type { Book } from '@/types'
import type { CopyCondition, CopyRegistrationResult, Location } from '@/services/copyService'
import { BaseButton, BaseCard, BaseInput, BaseSelect, SearchInput } from '@/components/common'
import { ArrowLeft, CheckCircle2, Copy as CopyIcon, RefreshCw } from 'lucide-vue-next'

const router = useRouter()

const books = ref<Book[]>([])
const locations = ref<Location[]>([])
const isSearchingBooks = ref(false)
const bookSearchTerm = ref('')

const bookId = ref('')
const quantity = ref(1)
const locationId = ref('')
const condition = ref<CopyCondition>('good')
const acquiredAt = ref('')
const acquisitionSource = ref('')
const acquisitionPrice = ref('')
const replacementPrice = ref('')
const notes = ref('')

const isSaving = ref(false)
const error = ref('')
const result = ref<CopyRegistrationResult | null>(null)

const conditionOptions = [
  // Blueprint v1.0: tiga kondisi, tanpa opsi kosong (default good).
  { value: 'good', label: 'Baik — langsung tersedia' },
  { value: 'fair', label: 'Cukup — langsung tersedia' },
  { value: 'damaged', label: 'Rusak — masuk pemeliharaan' }
]

const sourceOptions = [
  { value: '', label: 'Tidak dicatat' },
  { value: 'purchase', label: 'Pembelian' },
  { value: 'donation', label: 'Donasi' },
  { value: 'transfer', label: 'Transfer' },
  { value: 'other', label: 'Lainnya' }
]

const locationOptions = computed(() => [
  { value: '', label: 'Belum ditempatkan' },
  ...locations.value.map(location => ({ value: location.id.toString(), label: `${location.code} — ${location.name}` }))
])

const bookOptions = computed(() => {
  const options = books.value.map(book => ({
    value: book.id.toString(),
    label: `${book.title}${book.author ? ' — ' + book.author : ''}`
  }))

  if (bookId.value && !options.some(option => option.value === bookId.value)) {
    options.unshift({ value: bookId.value, label: `Buku #${bookId.value}` })
  }

  return [{ value: '', label: 'Pilih buku' }, ...options]
})

const selectedBook = computed(() => books.value.find(book => book.id.toString() === bookId.value) ?? null)

const searchBooks = async (term = '') => {
  isSearchingBooks.value = true
  try {
    const response = await bookService.getBooks({ search: term || undefined, per_page: 20 })
    if (response.success) books.value = response.data
  } catch (err) {
    console.error('Error searching books:', err)
  } finally {
    isSearchingBooks.value = false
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
  searchBooks()
  fetchLocations()
})

let searchTimer: ReturnType<typeof setTimeout> | null = null
watch(bookId, () => {
  if (searchTimer) clearTimeout(searchTimer)
})

const onBookSearch = (term: string) => {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => searchBooks(term), 350)
}

const resetForm = () => {
  bookId.value = ''
  bookSearchTerm.value = '' // Blueprint: reset menyeluruh (U-4)
  books.value = []
  quantity.value = 1
  locationId.value = ''
  condition.value = 'good'
  acquiredAt.value = ''
  acquisitionSource.value = ''
  acquisitionPrice.value = ''
  replacementPrice.value = ''
  notes.value = ''
  result.value = null
  error.value = ''
}

const submit = async () => {
  error.value = ''

  if (!bookId.value) {
    error.value = 'Pilih buku terlebih dahulu.'
    return
  }

  // Blueprint v1.0 §7.3: field wajib divalidasi di klien agar petugas
  // tidak menerima 422 setelah submit.
  if (!locationId.value) {
    error.value = 'Rak/lokasi wajib diisi.'
    return
  }
  if (!acquiredAt.value) {
    error.value = 'Tanggal perolehan wajib diisi.'
    return
  }
  if (!acquisitionSource.value) {
    error.value = 'Sumber perolehan wajib diisi.'
    return
  }

  const bookIdNumber = Number(bookId.value)

  const payload = {
    book_id: bookIdNumber,
    quantity: quantity.value,
    location_id: locationId.value ? Number(locationId.value) : null,
    condition: condition.value,
    acquired_at: acquiredAt.value || null,
    acquisition_source: (acquisitionSource.value || null) as 'purchase' | 'donation' | 'transfer' | 'other' | null,
    acquisition_price: acquisitionPrice.value ? Number(acquisitionPrice.value) : null,
    replacement_price: replacementPrice.value ? Number(replacementPrice.value) : null,
    notes: notes.value || null
  }

  isSaving.value = true

  try {
    const response = quantity.value > 1
      ? await copyService.createCopiesBulk(payload)
      : await copyService.createCopy(payload)

    if (response.success) {
      result.value = response.data
      await fetchLocations()
    }
  } catch (err: any) {
    console.error('Error registering copies:', err)
    const message = err?.response?.data?.message
    const code = err?.response?.data?.errors?.code
    error.value = [message, code ? `(${code})` : ''].filter(Boolean).join(' ') || 'Gagal mendaftarkan eksemplar.'
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <div class="space-y-6">
    <CopySubNav />
    <div class="flex items-center gap-3">
      <BaseButton variant="ghost" @click="router.push('/copies')">
        <ArrowLeft class="w-4 h-4" />
      </BaseButton>
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Registrasi Eksemplar</h1>
        <p class="text-gray-500">
          Kondisi baik/cukup langsung menjadi <span class="font-medium">Tersedia</span>; kondisi rusak masuk pemeliharaan.
        </p>
      </div>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 flex items-center justify-between">
      <span>{{ error }}</span>
      <button class="text-red-400 hover:text-red-600" @click="error = ''">&times;</button>
    </div>

    <div v-if="result" class="p-5 bg-green-50 border border-green-200 rounded-xl space-y-3">
      <div class="flex items-center gap-2 text-green-700 font-medium">
        <CheckCircle2 class="w-5 h-5" />
        {{ result.copies.length }} eksemplar berhasil didaftarkan
      </div>
      <div class="flex flex-wrap gap-2">
        <span
          v-for="code in result.generated_codes"
          :key="code"
          class="px-2.5 py-1 rounded-lg bg-white border border-green-200 font-mono text-sm text-green-800"
        >
          {{ code }}
        </span>
      </div>
      <p class="text-sm text-green-700">
        Batch <span class="font-mono text-xs">{{ result.batch }}</span> ·
        {{ result.copies.filter(copy => copy.circulation_status === 'available').length }} tersedia ·
        {{ result.copies.filter(copy => copy.circulation_status === 'maintenance').length }} pemeliharaan
      </p>
      <div class="flex flex-wrap gap-2 pt-1">
        <BaseButton variant="secondary" @click="router.push('/copies')">Lihat Daftar Eksemplar</BaseButton>
        <BaseButton @click="resetForm">Registrasi Lagi</BaseButton>
      </div>
    </div>

    <BaseCard v-if="!result">
      <form class="space-y-5" @submit.prevent="submit">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
          <div class="md:col-span-2 space-y-2">
            <label class="block text-sm font-medium text-gray-700">Cari buku</label>
            <SearchInput v-model="bookSearchTerm" placeholder="Cari judul, penulis, atau ISBN..." @update:model-value="onBookSearch" />
            <BaseSelect v-model="bookId" :options="bookOptions" :disabled="isSearchingBooks" required />
            <p v-if="selectedBook" class="text-xs text-gray-500">
              Stok judul saat ini: {{ selectedBook.stock }} · ISBN {{ selectedBook.isbn }}
            </p>
          </div>

          <BaseInput
            v-model="quantity"
            type="number"
            label="Jumlah eksemplar"
            :min="1"
            :max="100"
            required
          />
          <BaseSelect v-model="locationId" label="Lokasi rak (wajib)" :options="locationOptions" required />
          <BaseSelect v-model="condition" label="Kondisi awal (wajib)" :options="conditionOptions" required />
          <BaseInput v-model="acquiredAt" type="date" label="Tanggal perolehan (wajib)" required />
          <BaseSelect v-model="acquisitionSource" label="Sumber perolehan (wajib)" :options="sourceOptions" required />
          <BaseInput v-model="acquisitionPrice" type="number" label="Harga perolehan (Rp)" :min="0" />
          <BaseInput v-model="replacementPrice" type="number" label="Harga penggantian (Rp)" :min="0" />
          <div class="md:col-span-2">
            <BaseInput v-model="notes" label="Catatan" placeholder="Nomor faktur, kondisi khusus, dsb." />
          </div>
        </div>

        <div class="flex items-center justify-between pt-2 border-t">
          <p class="text-xs text-gray-500 flex items-center gap-1">
            <CopyIcon class="w-3.5 h-3.5" />
            Kode dibuat otomatis: PIP-EX-{id buku}-{urutan salinan}
          </p>
          <div class="flex gap-2">
            <BaseButton variant="secondary" type="button" @click="router.push('/copies')">Batal</BaseButton>
            <BaseButton type="submit" :loading="isSaving">
              <RefreshCw v-if="isSaving" class="w-4 h-4 animate-spin" />
              Simpan
            </BaseButton>
          </div>
        </div>
      </form>
    </BaseCard>
  </div>
</template>
