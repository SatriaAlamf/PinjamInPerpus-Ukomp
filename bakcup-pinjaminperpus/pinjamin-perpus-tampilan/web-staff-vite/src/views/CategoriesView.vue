<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { categoryService, bookService } from '@/services'
import type { Category } from '@/types'
import type { CategoryFormData } from '@/services/categoryService'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, SearchInput, ConfirmDialog } from '@/components/common'
import { 
  Plus, 
  Edit, 
  Trash2, 
  BookOpen, 
  FileText, 
  BookMarked, 
  Atom, 
  Clock, 
  Cpu, 
  Feather, 
  GraduationCap,
  Palette,
  Tag,
  RefreshCw
} from 'lucide-vue-next'
import { format } from 'date-fns'
import { id as localeId } from 'date-fns/locale'

// State
const categories = ref<(Category & { books_count?: number })[]>([])
const totalBooks = ref(0)
const searchQuery = ref('')
const isFormModalOpen = ref(false)
const isDeleteDialogOpen = ref(false)
const editingCategory = ref<Category | null>(null)
const selectedCategory = ref<Category | null>(null)
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref<string | null>(null)
const deleteError = ref('')

// Form state
const formData = ref<CategoryFormData>({
  name: '',
  code: '',
  description: ''
})

// Available icons (for display purposes)
const iconOptions = [
  { value: 'BookOpen', label: 'Buku Terbuka', component: BookOpen },
  { value: 'FileText', label: 'Dokumen', component: FileText },
  { value: 'BookMarked', label: 'Buku Ditandai', component: BookMarked },
  { value: 'Atom', label: 'Atom', component: Atom },
  { value: 'Clock', label: 'Jam', component: Clock },
  { value: 'Cpu', label: 'CPU', component: Cpu },
  { value: 'Feather', label: 'Pena', component: Feather },
  { value: 'GraduationCap', label: 'Toga', component: GraduationCap },
  { value: 'Tag', label: 'Tag', component: Tag },
]

// Color options
const colorOptions = [
  { value: '#3b82f6', label: 'Biru' },
  { value: '#10b981', label: 'Hijau' },
  { value: '#8b5cf6', label: 'Ungu' },
  { value: '#f59e0b', label: 'Kuning' },
  { value: '#ef4444', label: 'Merah' },
  { value: '#06b6d4', label: 'Cyan' },
  { value: '#ec4899', label: 'Pink' },
  { value: '#84cc16', label: 'Lime' },
  { value: '#f97316', label: 'Oranye' },
  { value: '#6366f1', label: 'Indigo' },
]

// Fetch categories
const fetchCategories = async () => {
  isLoading.value = true
  error.value = null
  
  try {
    const response = await categoryService.getCategories()
    if (response.success) {
      categories.value = response.data
      totalBooks.value = categories.value.reduce((sum, c) => sum + (c.books_count || 0), 0)
    }
  } catch (err: any) {
    console.error('Error fetching categories:', err)
    error.value = 'Gagal memuat data kategori'
  } finally {
    isLoading.value = false
  }
}

onMounted(() => {
  fetchCategories()
})

// Computed
const filteredCategories = computed(() => {
  if (!searchQuery.value) return categories.value
  
  const query = searchQuery.value.toLowerCase()
  return categories.value.filter(c => 
    c.name.toLowerCase().includes(query) ||
    (c.description?.toLowerCase().includes(query))
  )
})

const columns = [
  { key: 'icon', label: 'Ikon', width: '80px' },
  { key: 'name', label: 'Nama Kategori', sortable: true },
  { key: 'code', label: 'Kode' },
  { key: 'description', label: 'Deskripsi' },
  { key: 'bookCount', label: 'Jumlah Buku', sortable: true },
  { key: 'actions', label: 'Aksi', width: '120px' }
]

// Methods
const getIconComponent = (index: number) => {
  return iconOptions[index % iconOptions.length]?.component || BookOpen
}

const getColor = (index: number) => {
  return colorOptions[index % colorOptions.length]?.value || '#3b82f6'
}

const openAddModal = () => {
  editingCategory.value = null
  formData.value = {
    name: '',
    code: '',
    description: ''
  }
  isFormModalOpen.value = true
}

const openEditModal = (category: Category) => {
  editingCategory.value = category
  formData.value = {
    name: category.name,
    code: category.code || '',
    description: category.description || ''
  }
  isFormModalOpen.value = true
}

const openDeleteDialog = (category: Category) => {
  selectedCategory.value = category
  deleteError.value = ''
  isDeleteDialogOpen.value = true
}

const handleSubmit = async () => {
  isSaving.value = true
  error.value = null
  
  try {
    if (editingCategory.value) {
      await categoryService.updateCategory(editingCategory.value.id, formData.value)
    } else {
      await categoryService.createCategory(formData.value)
    }
    
    isFormModalOpen.value = false
    fetchCategories()
  } catch (err: any) {
    console.error('Error saving category:', err)
    error.value = err.response?.data?.message || 'Gagal menyimpan kategori'
  } finally {
    isSaving.value = false
  }
}

const handleDelete = async () => {
  if (!selectedCategory.value) return
  
  isSaving.value = true
  
  try {
    await categoryService.deleteCategory(selectedCategory.value.id)
    isDeleteDialogOpen.value = false
    selectedCategory.value = null
    fetchCategories()
  } catch (err: any) {
    console.error('Error deleting category:', err)
    deleteError.value = err.response?.data?.message || 'Tidak dapat menghapus kategori yang masih memiliki buku'
  } finally {
    isSaving.value = false
  }
}

const formatDate = (date: string) => {
  return format(new Date(date), 'dd MMM yyyy', { locale: localeId })
}
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Manajemen Kategori</h1>
        <p class="text-gray-500">Kelola kategori buku perpustakaan</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" @click="fetchCategories" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton @click="openAddModal">
          <Plus class="w-4 h-4 mr-2" />
          Tambah Kategori
        </BaseButton>
      </div>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <BaseCard class="!p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-primary-100 rounded-xl">
            <Tag class="w-6 h-6 text-primary-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Total Kategori</p>
            <p class="text-2xl font-bold text-gray-900">{{ categories.length }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="!p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-blue-100 rounded-xl">
            <BookOpen class="w-6 h-6 text-blue-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Total Buku</p>
            <p class="text-2xl font-bold text-gray-900">{{ totalBooks }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="!p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-green-100 rounded-xl">
            <Palette class="w-6 h-6 text-green-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Warna Tersedia</p>
            <p class="text-2xl font-bold text-gray-900">{{ colorOptions.length }}</p>
          </div>
        </div>
      </BaseCard>
    </div>

    <!-- Category Cards Grid -->
    <div v-if="isLoading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div v-for="i in 4" :key="i" class="bg-white rounded-xl border border-gray-200 p-5 animate-pulse">
        <div class="h-12 w-12 bg-gray-200 rounded-xl mb-4"></div>
        <div class="h-5 bg-gray-200 rounded w-3/4 mb-2"></div>
        <div class="h-4 bg-gray-200 rounded w-full mb-4"></div>
        <div class="h-8 bg-gray-200 rounded w-1/2"></div>
      </div>
    </div>

    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div 
        v-for="(category, index) in categories" 
        :key="category.id"
        class="bg-white rounded-xl border border-gray-200 p-5 hover:shadow-md transition-shadow"
      >
        <div class="flex items-start justify-between mb-4">
          <div 
            class="p-3 rounded-xl"
            :style="{ backgroundColor: getColor(index) + '20' }"
          >
            <component 
              :is="getIconComponent(index)" 
              class="w-6 h-6"
              :style="{ color: getColor(index) }"
            />
          </div>
          <div class="flex gap-1">
            <button 
              @click="openEditModal(category)"
              class="p-2 text-gray-400 hover:text-primary-600 hover:bg-primary-50 rounded-lg transition-colors"
            >
              <Edit class="w-4 h-4" />
            </button>
            <button 
              @click="openDeleteDialog(category)"
              class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
            >
              <Trash2 class="w-4 h-4" />
            </button>
          </div>
        </div>
        
        <h3 class="font-semibold text-gray-900 mb-1">{{ category.name }}</h3>
        <p class="text-xs text-gray-400 mb-2 font-mono">{{ category.code }}</p>
        <p class="text-sm text-gray-500 mb-3 line-clamp-2">{{ category.description || 'Tidak ada deskripsi' }}</p>
        
        <div class="flex items-center justify-between pt-3 border-t border-gray-100">
          <span class="text-sm text-gray-500">Jumlah buku</span>
          <span 
            class="px-2.5 py-1 text-sm font-medium rounded-full"
            :style="{ 
              backgroundColor: getColor(index) + '20',
              color: getColor(index)
            }"
          >
            {{ category.books_count || 0 }} buku
          </span>
        </div>
      </div>
    </div>

    <!-- Table Section -->
    <BaseCard title="Daftar Kategori">
      <template #actions>
        <SearchInput
          v-model="searchQuery"
          placeholder="Cari kategori..."
          class="w-64"
        />
      </template>

      <DataTable
        :columns="columns"
        :data="filteredCategories"
        :searchable="false"
        :loading="isLoading"
      >
        <template #icon="{ row }">
          <div 
            class="p-2 rounded-lg w-fit"
            :style="{ backgroundColor: getColor(row.id) + '20' }"
          >
            <component 
              :is="getIconComponent(row.id)" 
              class="w-5 h-5"
              :style="{ color: getColor(row.id) }"
            />
          </div>
        </template>
        
        <template #name="{ row }">
          <div class="flex items-center gap-2">
            <div 
              class="w-3 h-3 rounded-full"
              :style="{ backgroundColor: getColor(row.id) }"
            />
            <span class="font-medium text-gray-900">{{ row.name }}</span>
          </div>
        </template>

        <template #code="{ row }">
          <span class="font-mono text-sm text-gray-600">{{ row.code }}</span>
        </template>

        <template #description="{ row }">
          <span class="text-gray-600 line-clamp-1">{{ row.description || '-' }}</span>
        </template>

        <template #bookCount="{ row }">
          <BaseBadge :variant="(row.books_count || 0) > 0 ? 'success' : 'default'">
            {{ row.books_count || 0 }} buku
          </BaseBadge>
        </template>

        <template #actions="{ row }">
          <div class="flex items-center gap-1">
            <button 
              @click="openEditModal(row)"
              class="p-2 text-gray-400 hover:text-primary-600 hover:bg-primary-50 rounded-lg transition-colors"
              title="Edit"
            >
              <Edit class="w-4 h-4" />
            </button>
            <button 
              @click="openDeleteDialog(row)"
              class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
              title="Hapus"
            >
              <Trash2 class="w-4 h-4" />
            </button>
          </div>
        </template>
      </DataTable>
    </BaseCard>

    <!-- Form Modal -->
    <BaseModal
      :isOpen="isFormModalOpen"
      :title="editingCategory ? 'Edit Kategori' : 'Tambah Kategori Baru'"
      @close="isFormModalOpen = false"
    >
      <form @submit.prevent="handleSubmit" class="space-y-5">
        <BaseInput
          v-model="formData.name"
          label="Nama Kategori"
          placeholder="Masukkan nama kategori"
          required
        />

        <BaseInput
          v-model="formData.code"
          label="Kode Kategori"
          placeholder="Contoh: FIK, NON, SAI"
          required
        />

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-2">
            Deskripsi
          </label>
          <textarea
            v-model="formData.description"
            rows="3"
            class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            placeholder="Deskripsi singkat kategori..."
          ></textarea>
        </div>

        <div class="flex justify-end gap-3 pt-4">
          <BaseButton variant="secondary" @click="isFormModalOpen = false">
            Batal
          </BaseButton>
          <BaseButton type="submit" :loading="isSaving">
            {{ editingCategory ? 'Simpan Perubahan' : 'Tambah Kategori' }}
          </BaseButton>
        </div>
      </form>
    </BaseModal>

    <!-- Delete Dialog -->
    <ConfirmDialog
      :isOpen="isDeleteDialogOpen"
      title="Hapus Kategori"
      :message="deleteError || `Apakah Anda yakin ingin menghapus kategori '${selectedCategory?.name}'?`"
      :confirmText="deleteError ? 'Tutup' : 'Hapus'"
      :confirmVariant="deleteError ? 'secondary' : 'danger'"
      :showCancel="!deleteError"
      :loading="isSaving"
      @confirm="deleteError ? (isDeleteDialogOpen = false) : handleDelete()"
      @cancel="isDeleteDialogOpen = false"
    />
  </div>
</template>
