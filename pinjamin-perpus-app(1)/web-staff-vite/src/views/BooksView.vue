<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { bookService, categoryService } from '@/services'
import type { Book, Category } from '@/types'
import type { BookFormData } from '@/services/bookService'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, BaseSelect, SearchInput, ConfirmDialog } from '@/components/common'
import { Plus, Edit, Trash2, QrCode, Eye, Download, RefreshCw, BookOpen, Star, Library } from 'lucide-vue-next'
import QrcodeVue from 'qrcode.vue'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const authStore = useAuthStore()

// State
const books = ref<any[]>([])
const categories = ref<Category[]>([])
const searchQuery = ref('')
const categoryFilter = ref('')
const isFormModalOpen = ref(false)
const isDetailModalOpen = ref(false)
const isQRModalOpen = ref(false)
const isDeleteDialogOpen = ref(false)
const editingBook = ref<any>(null)
const selectedBook = ref<any>(null)
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref('')
const successMessage = ref('')

// Pagination
const currentPage = ref(1)
const totalPages = ref(1)
const totalItems = ref(0)
const perPage = ref(15)

// Form state - matches backend field names exactly
const formData = ref<BookFormData>({
  isbn: '',
  title: '',
  author: '',
  publisher: '',
  publish_year: new Date().getFullYear(),
  category_id: 0,
  description: '',
  cover: '',
  stock: 1,
  pages: undefined,
  language: 'Indonesia'
})

// Fetch books
const fetchBooks = async () => {
  isLoading.value = true
  error.value = ''
  
  try {
    const response = await bookService.getBooks({
      search: searchQuery.value || undefined,
      category_id: categoryFilter.value ? Number(categoryFilter.value) : undefined,
      page: currentPage.value,
      per_page: perPage.value
    })
    
    if (response.success) {
      books.value = response.data
      totalPages.value = response.pagination?.last_page || 1
      totalItems.value = response.pagination?.total || 0
    }
  } catch (err: any) {
    console.error('Error fetching books:', err)
    error.value = 'Gagal memuat data buku'
  } finally {
    isLoading.value = false
  }
}

// Fetch categories
const fetchCategories = async () => {
  try {
    const response = await categoryService.getCategories()
    if (response.success) {
      categories.value = response.data
    }
  } catch (err) {
    console.error('Error fetching categories:', err)
  }
}

onMounted(() => {
  fetchBooks()
  fetchCategories()
})

// Watch for filter changes
watch([searchQuery, categoryFilter], () => {
  currentPage.value = 1
  fetchBooks()
})

// Computed
const categoryOptions = computed(() => 
  categories.value.map(c => ({ value: c.id.toString(), label: c.name }))
)

const columns = [
  { key: 'cover', label: 'Cover', width: '70px' },
  { key: 'title', label: 'Judul & Penulis', sortable: true },
  { key: 'publisher', label: 'Penerbit' },
  { key: 'category', label: 'Kategori', sortable: true },
  { key: 'isbn', label: 'ISBN' },
  { key: 'year', label: 'Tahun' },
  { key: 'pages', label: 'Hal.' },
  { key: 'language', label: 'Bahasa' },
  { key: 'stock', label: 'Stok', sortable: true },
  { key: 'rating', label: 'Rating' },
  { key: 'status', label: 'Status' },
  { key: 'qr', label: 'QR', width: '50px' },
  { key: 'actions', label: 'Aksi', width: '120px' }
]

// Methods
const clearMessages = () => {
  error.value = ''
  successMessage.value = ''
}

const openAddModal = () => {
  editingBook.value = null
  formData.value = {
    isbn: '',
    title: '',
    author: '',
    publisher: '',
    publish_year: new Date().getFullYear(),
    category_id: categories.value[0]?.id || 0,
    description: '',
    cover: '',
    stock: 1,
    pages: undefined,
    language: 'Indonesia'
  }
  clearMessages()
  isFormModalOpen.value = true
}

const openEditModal = (book: any) => {
  editingBook.value = book
  formData.value = {
    isbn: book.isbn || '',
    title: book.title || '',
    author: book.author || '',
    publisher: book.publisher || '',
    publish_year: book.publish_year || new Date().getFullYear(),
    category_id: book.category_id || 0,
    description: book.description || '',
    cover: book.cover || '',
    stock: book.stock || 1,
    pages: book.pages || undefined,
    language: book.language || 'Indonesia'
  }
  clearMessages()
  isFormModalOpen.value = true
}

const goToEditPage = (book: any) => {
  router.push(`/books/${book.id}/edit`)
}

const openDetailModal = (book: any) => {
  selectedBook.value = book
  isDetailModalOpen.value = true
}

const openQRModal = (book: any) => {
  selectedBook.value = book
  isQRModalOpen.value = true
}

const confirmDelete = (book: any) => {
  selectedBook.value = book
  isDeleteDialogOpen.value = true
}

const handleSave = async () => {
  isSaving.value = true
  clearMessages()
  
  try {
    if (editingBook.value) {
      const res = await bookService.updateBook(editingBook.value.id, formData.value)
      if (res.success) successMessage.value = 'Buku berhasil diperbarui'
    } else {
      const res = await bookService.createBook(formData.value)
      if (res.success) successMessage.value = 'Buku berhasil ditambahkan'
    }
    
    isFormModalOpen.value = false
    fetchBooks()
  } catch (err: any) {
    console.error('Error saving book:', err)
    error.value = err.response?.data?.message || 'Gagal menyimpan data buku'
  } finally {
    isSaving.value = false
  }
}

const handleDelete = async () => {
  if (!selectedBook.value) return
  clearMessages()
  
  try {
    await bookService.deleteBook(selectedBook.value.id)
    isDeleteDialogOpen.value = false
    successMessage.value = 'Buku berhasil dihapus'
    fetchBooks()
  } catch (err: any) {
    console.error('Error deleting book:', err)
    error.value = err.response?.data?.message || 'Gagal menghapus buku'
  }
}

const getCategoryName = (categoryId: number) => {
  const category = categories.value.find(c => c.id === categoryId)
  return category?.name || '-'
}

const getQRData = (book: any) => {
  return JSON.stringify({
    type: 'book',
    id: book.id,
    isbn: book.isbn,
    title: book.title
  })
}

const downloadQR = () => {
  const canvas = document.querySelector('#qr-canvas canvas') as HTMLCanvasElement
  if (canvas && selectedBook.value) {
    const link = document.createElement('a')
    link.download = `QR-${selectedBook.value.isbn}.png`
    link.href = canvas.toDataURL('image/png')
    link.click()
  }
}

const coverFallback = 'data:image/svg+xml;charset=UTF-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%2240%22%20height%3D%2256%22%20viewBox%3D%220%200%2040%2056%22%3E%3Crect%20fill%3D%22%23e5e7eb%22%20width%3D%2240%22%20height%3D%2256%22%2F%3E%3Ctext%20fill%3D%22%239ca3af%22%20font-family%3D%22sans-serif%22%20font-size%3D%228%22%20text-anchor%3D%22middle%22%20x%3D%2220%22%20y%3D%2232%22%3ENo%3C%2Ftext%3E%3C%2Fsvg%3E'

const onCoverError = (e: Event) => {
  (e.target as HTMLImageElement).src = coverFallback
}
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Manajemen Buku</h1>
        <p class="text-gray-500">Kelola koleksi buku perpustakaan ({{ totalItems }} buku)</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" @click="fetchBooks" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton variant="secondary" @click="router.push('/media-library')">
          Storage Media
        </BaseButton>
        <BaseButton v-if="authStore.hasPermission('books.create')" @click="openAddModal">
          <Plus class="w-4 h-4" />
          Tambah Buku
        </BaseButton>
      </div>
    </div>

    <!-- Success Message -->
    <div v-if="successMessage" class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-600 flex items-center justify-between">
      <span>{{ successMessage }}</span>
      <button @click="successMessage = ''" class="text-green-400 hover:text-green-600">&times;</button>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 flex items-center justify-between">
      <span>{{ error }}</span>
      <button @click="error = ''" class="text-red-400 hover:text-red-600">&times;</button>
    </div>

    <!-- Filters -->
    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari judul, penulis, atau ISBN..." />
        </div>
        <div class="sm:w-48">
          <BaseSelect
            v-model="categoryFilter"
            :options="[{ value: '', label: 'Semua Kategori' }, ...categoryOptions]"
          />
        </div>
      </div>
    </BaseCard>

    <!-- Data Table -->
    <BaseCard :no-padding="true">
      <div v-if="books.length === 0 && !isLoading" class="p-8 text-center">
        <BookOpen class="w-12 h-12 text-gray-300 mx-auto mb-4" />
        <p class="text-gray-500">Tidak ada buku ditemukan</p>
      </div>
      <DataTable v-else :columns="columns" :data="books" :loading="isLoading">
        <template #cover="{ row }">
          <img 
            :src="row.cover || coverFallback" 
            :alt="row.title" 
            class="w-10 h-14 object-cover rounded shadow-sm"
            @error="onCoverError"
          />
        </template>
        
        <template #title="{ row }">
          <div>
            <div class="font-medium text-gray-900">{{ row.title }}</div>
            <div class="text-xs text-gray-500">{{ row.author }}</div>
          </div>
        </template>
        
        <template #publisher="{ row }">
          <span class="text-sm text-gray-600">{{ row.publisher || '-' }}</span>
        </template>
        
        <template #category="{ row }">
          <BaseBadge variant="default">
            {{ row.category?.name || getCategoryName(row.category_id) }}
          </BaseBadge>
        </template>
        
        <template #isbn="{ row }">
          <span class="text-xs font-mono text-gray-500">{{ row.isbn }}</span>
        </template>

        <template #year="{ row }">
          <span class="text-sm text-gray-600">{{ row.publish_year || '-' }}</span>
        </template>

        <template #pages="{ row }">
          <span class="text-sm text-gray-600">{{ row.pages || '-' }}</span>
        </template>

        <template #language="{ row }">
          <span class="text-sm text-gray-600">{{ row.language || '-' }}</span>
        </template>
        
        <template #stock="{ row }">
          <div class="text-center">
            <span class="font-medium" :class="(row.available_stock ?? 0) > 0 ? 'text-green-600' : 'text-red-500'">{{ row.available_stock ?? 0 }}</span>
            <span class="text-gray-400">/{{ row.stock }}</span>
          </div>
        </template>

        <template #rating="{ row }">
          <div v-if="(row.average_rating ?? 0) > 0" class="flex items-center gap-1">
            <Star class="w-3.5 h-3.5 text-amber-400 fill-amber-400" />
            <span class="text-sm font-medium">{{ row.average_rating }}</span>
          </div>
          <span v-else class="text-gray-400 text-sm">-</span>
        </template>
        
        <template #status="{ row }">
          <BaseBadge :variant="(row.available_stock ?? 0) > 0 ? 'success' : 'warning'">
            {{ (row.available_stock ?? 0) > 0 ? 'Tersedia' : 'Habis' }}
          </BaseBadge>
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
              v-if="authStore.hasPermission('books.update')"
              variant="ghost"
              size="sm"
              @click.stop="goToEditPage(row)"
            >
              <Edit class="w-4 h-4" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('copies.view')"
              variant="ghost"
              size="sm"
              title="Eksemplar per judul"
              @click.stop="router.push({ path: '/copies', query: { book_id: row.id } })"
            >
              <Library class="w-4 h-4 text-blue-600" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('books.delete')"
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
      <div v-if="totalPages > 1" class="flex items-center justify-between p-4 border-t">
        <div class="text-sm text-gray-500">
          Halaman {{ currentPage }} dari {{ totalPages }} ({{ totalItems }} buku)
        </div>
        <div class="flex gap-2">
          <BaseButton 
            variant="secondary" 
            size="sm" 
            :disabled="currentPage === 1"
            @click="currentPage--; fetchBooks()"
          >
            Sebelumnya
          </BaseButton>
          <BaseButton 
            variant="secondary" 
            size="sm" 
            :disabled="currentPage === totalPages"
            @click="currentPage++; fetchBooks()"
          >
            Selanjutnya
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <!-- Add/Edit Modal -->
    <BaseModal
      :is-open="isFormModalOpen"
      :title="editingBook ? 'Edit Buku' : 'Tambah Buku Baru'"
      size="lg"
      @close="isFormModalOpen = false"
    >
      <form @submit.prevent="handleSave" class="space-y-4">
        <!-- Cover preview -->
        <div v-if="formData.cover" class="flex justify-center">
          <img 
            :src="formData.cover" 
            alt="Preview Cover" 
            class="w-24 h-36 object-cover rounded-lg shadow-md"
            @error="onCoverError"
          />
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <BaseInput v-model="formData.title" label="Judul Buku" placeholder="Masukkan judul" required />
          <BaseInput v-model="formData.author" label="Penulis" placeholder="Masukkan nama penulis" required />
          <BaseInput v-model="formData.publisher" label="Penerbit" placeholder="Masukkan penerbit" required />
          <BaseInput v-model.number="formData.publish_year" label="Tahun Terbit" type="number" required />
          <BaseInput v-model="formData.isbn" label="ISBN" placeholder="978-xxx-xxx" required />
          <BaseSelect 
            v-model="formData.category_id" 
            label="Kategori" 
            :options="categoryOptions.map(o => ({ value: Number(o.value), label: o.label }))" 
            required 
          />
          <BaseInput v-model.number="formData.stock" label="Jumlah Stok" type="number" required />
          <BaseInput v-model.number="formData.pages" label="Jumlah Halaman" type="number" />
          <BaseInput v-model="formData.language" label="Bahasa" placeholder="Indonesia" />
          <BaseInput v-model="formData.cover" label="URL Cover" placeholder="https://..." />
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Deskripsi</label>
          <textarea
            v-model="formData.description"
            rows="3"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
            placeholder="Deskripsi singkat buku..."
          ></textarea>
        </div>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isFormModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="handleSave">
            {{ editingBook ? 'Simpan Perubahan' : 'Tambah Buku' }}
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Detail Modal -->
    <BaseModal
      :is-open="isDetailModalOpen"
      :title="selectedBook?.title || 'Detail Buku'"
      size="lg"
      @close="isDetailModalOpen = false"
    >
      <div v-if="selectedBook" class="space-y-6">
        <div class="flex gap-6">
          <img 
            :src="selectedBook.cover || coverFallback" 
            :alt="selectedBook.title" 
            class="w-32 h-48 object-cover rounded-lg shadow-md flex-shrink-0"
            @error="onCoverError"
          />
          <div class="space-y-2.5 min-w-0">
            <div>
              <p class="text-sm text-gray-500">Penulis</p>
              <p class="font-medium">{{ selectedBook.author }}</p>
            </div>
            <div>
              <p class="text-sm text-gray-500">Penerbit</p>
              <p class="font-medium">{{ selectedBook.publisher || '-' }}</p>
            </div>
            <div class="flex gap-6">
              <div>
                <p class="text-sm text-gray-500">Tahun Terbit</p>
                <p class="font-medium">{{ selectedBook.publish_year || '-' }}</p>
              </div>
              <div>
                <p class="text-sm text-gray-500">Halaman</p>
                <p class="font-medium">{{ selectedBook.pages || '-' }}</p>
              </div>
              <div>
                <p class="text-sm text-gray-500">Bahasa</p>
                <p class="font-medium">{{ selectedBook.language || '-' }}</p>
              </div>
            </div>
            <div>
              <p class="text-sm text-gray-500">ISBN</p>
              <p class="font-medium font-mono text-sm">{{ selectedBook.isbn }}</p>
            </div>
            <div>
              <p class="text-sm text-gray-500">Kategori</p>
              <BaseBadge variant="default">
                {{ selectedBook.category?.name || getCategoryName(selectedBook.category_id) }}
              </BaseBadge>
            </div>
            <div v-if="(selectedBook.average_rating ?? 0) > 0" class="flex items-center gap-1.5">
              <Star class="w-4 h-4 text-amber-400 fill-amber-400" />
              <span class="font-medium">{{ selectedBook.average_rating }}</span>
              <span class="text-gray-400 text-sm">({{ selectedBook.review_count || 0 }} ulasan)</span>
            </div>
          </div>
        </div>

        <div v-if="selectedBook.description" class="border-t pt-4">
          <p class="text-sm text-gray-500 mb-1">Deskripsi</p>
          <p class="text-gray-700 text-sm leading-relaxed">{{ selectedBook.description }}</p>
        </div>

        <div class="grid grid-cols-4 gap-4 p-4 bg-gray-50 rounded-xl">
          <div class="text-center">
            <p class="text-2xl font-bold text-primary-600">{{ selectedBook.stock || 0 }}</p>
            <p class="text-xs text-gray-500">Total Stok</p>
          </div>
          <div class="text-center">
            <p class="text-2xl font-bold text-green-600">{{ selectedBook.available_stock ?? 0 }}</p>
            <p class="text-xs text-gray-500">Tersedia</p>
          </div>
          <div class="text-center">
            <p class="text-2xl font-bold text-amber-600">{{ selectedBook.borrowed_count ?? 0 }}</p>
            <p class="text-xs text-gray-500">Dipinjam</p>
          </div>
          <div class="text-center">
            <p class="text-2xl font-bold text-purple-600">{{ selectedBook.total_borrowed ?? 0 }}</p>
            <p class="text-xs text-gray-500">Total Pinjam</p>
          </div>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-end">
          <BaseButton variant="secondary" @click="isDetailModalOpen = false">Tutup</BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- QR Modal -->
    <BaseModal
      :is-open="isQRModalOpen"
      title="QR Code Buku"
      size="sm"
      @close="isQRModalOpen = false"
    >
      <div v-if="selectedBook" class="text-center space-y-4">
        <p class="font-medium text-gray-900">{{ selectedBook.title }}</p>
        <p class="text-sm text-gray-500">ISBN: {{ selectedBook.isbn }}</p>
        <div id="qr-canvas" class="flex justify-center py-4">
          <QrcodeVue :value="getQRData(selectedBook)" :size="200" level="H" />
        </div>
        <BaseButton @click="downloadQR" class="w-full">
          <Download class="w-4 h-4" />
          Download QR Code
        </BaseButton>
      </div>
    </BaseModal>

    <!-- Delete Confirmation -->
    <ConfirmDialog
      :is-open="isDeleteDialogOpen"
      title="Hapus Buku"
      :message="`Apakah Anda yakin ingin menghapus buku '${selectedBook?.title}'? Tindakan ini tidak dapat dibatalkan.`"
      type="danger"
      confirm-text="Hapus"
      @confirm="handleDelete"
      @cancel="isDeleteDialogOpen = false"
    />
  </div>
</template>
