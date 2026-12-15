<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { reportService, dashboardService, bookService, memberService, borrowingService } from '@/services'
import { BaseButton, BaseCard, BaseSelect } from '@/components/common'
import { LineChart, BarChart, DoughnutChart } from '@/components/charts'
import { Download, FileSpreadsheet, FileText, Calendar, TrendingUp, Book, Users, RefreshCw } from 'lucide-vue-next'
import { format, subDays } from 'date-fns'
import { id as localeId } from 'date-fns/locale'
import * as XLSX from 'xlsx'
import jsPDF from 'jspdf'
import autoTable from 'jspdf-autotable'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()

// State
const selectedPeriod = ref('7days')
const isExporting = ref(false)
const isLoading = ref(false)
const error = ref('')

// Data
const borrowingTrends = ref<Array<{ date: string; borrowed: number; returned: number }>>([])
const categoryDistribution = ref<Array<{ label: string; value: number }>>([])
const topBooks = ref<Array<{ label: string; value: number }>>([])
const topBorrowedBooks = ref<Array<{ id: number; title: string; author: string; borrowed: number }>>([])
const topActiveMembers = ref<Array<{ member: { id: number; name: string; member_id?: string; nik?: string | null; institutional_type?: string | null; institutional_number?: string | null; photo?: string }; count: number }>>([])

// For export
const allBooks = ref<any[]>([])
const allMembers = ref<any[]>([])
const allBorrowings = ref<any[]>([])

const periodOptions = [
  { value: '7days', label: '7 Hari Terakhir' },
  { value: '30days', label: '30 Hari Terakhir' },
  { value: '90days', label: '3 Bulan Terakhir' },
  { value: '365days', label: '1 Tahun Terakhir' }
]

// Fetch data
const fetchReportData = async () => {
  isLoading.value = true
  error.value = ''
  
  try {
    // Get period days
    const days = parseInt(selectedPeriod.value) || 7
    
    // Fetch dashboard statistics
    const [trendsRes, categoryRes] = await Promise.all([
      dashboardService.getBorrowingTrends(days),
      dashboardService.getCategoryDistribution()
    ])
    
    if (trendsRes.success && trendsRes.data) {
      borrowingTrends.value = trendsRes.data.map((t: any) => ({
        date: t.date,
        borrowed: t.borrowings || t.borrowed || 0,
        returned: t.returns || t.returned || 0
      }))
    }
    
    if (categoryRes.success && categoryRes.data) {
      categoryDistribution.value = categoryRes.data.map((c: any) => ({
        label: c.category || c.label || c.name,
        value: c.count || c.value || 0
      }))
    }
    
    // Fetch top books
    const booksRes = await bookService.getBooks({ per_page: 10 })
    if (booksRes.success && booksRes.data) {
      const booksArray: any[] = Array.isArray(booksRes.data) ? booksRes.data : (booksRes.data as any).data || []
      topBorrowedBooks.value = booksArray.map((b: any) => ({
        id: b.id,
        title: b.title,
        author: b.author,
        borrowed: b.borrowed || (b.total_copies - b.available_copies) || 0
      }))
      topBooks.value = booksArray.map((b: any) => ({
        label: b.title,
        value: b.borrowed || (b.total_copies - b.available_copies) || 0
      }))
    }
    
    // Fetch all data for export (limited)
    const [allBooksRes, allMembersRes, allBorrowingsRes] = await Promise.all([
      bookService.getBooks({ per_page: 1000 }),
      memberService.getMembers({ per_page: 1000 }),
      borrowingService.getBorrowings({ per_page: 1000 })
    ])
    
    if (allBooksRes.success) {
      const data = allBooksRes.data as any
      allBooks.value = Array.isArray(data) ? data : data?.data || []
    }
    if (allMembersRes.success) {
      const data = allMembersRes.data as any
      allMembers.value = Array.isArray(data) ? data : data?.data || []
    }
    if (allBorrowingsRes.success) {
      const data = allBorrowingsRes.data as any
      allBorrowings.value = Array.isArray(data) ? data : data?.data || []
    }
    
    // Calculate top active members from borrowings
    const memberBorrowCounts = new Map<number, { member: any; count: number }>()
    allBorrowings.value.forEach((b: any) => {
      if (b.member) {
        const existing = memberBorrowCounts.get(b.member.id)
        if (existing) {
          existing.count++
        } else {
          memberBorrowCounts.set(b.member.id, { member: b.member, count: 1 })
        }
      }
    })
    
    topActiveMembers.value = [...memberBorrowCounts.values()]
      .sort((a, b) => b.count - a.count)
      .slice(0, 10)
    
  } catch (err: any) {
    error.value = err.message || 'Gagal memuat data laporan'
    console.error('Error fetching report data:', err)
  } finally {
    isLoading.value = false
  }
}

// Chart computed
const trendLabels = computed(() => 
  borrowingTrends.value.map(t => format(new Date(t.date), 'dd MMM', { locale: localeId }))
)

const trendDatasets = computed(() => [
  {
    label: 'Peminjaman',
    data: borrowingTrends.value.map(t => t.borrowed),
    borderColor: '#10b981',
    backgroundColor: 'rgba(16, 185, 129, 0.1)'
  },
  {
    label: 'Pengembalian',
    data: borrowingTrends.value.map(t => t.returned),
    borderColor: '#3b82f6',
    backgroundColor: 'rgba(59, 130, 246, 0.1)'
  }
])

const categoryLabels = computed(() => categoryDistribution.value.map(c => c.label))
const categoryData = computed(() => categoryDistribution.value.map(c => c.value))

const topBookLabels = computed(() => topBooks.value.map(b => b.label.length > 20 ? b.label.substring(0, 20) + '...' : b.label))
const topBookData = computed(() => topBooks.value.map(b => b.value))

// Export Functions
const exportBorrowingsExcel = async () => {
  isExporting.value = true
  
  try {
    const data = allBorrowings.value.map((b: any) => ({
      'ID': b.id,
      'Member': b.member?.name || '',
      'Buku': b.book?.title || '',
      'Tanggal Pinjam': b.borrow_date ? format(new Date(b.borrow_date), 'dd/MM/yyyy') : '',
      'Jatuh Tempo': b.due_date ? format(new Date(b.due_date), 'dd/MM/yyyy') : '',
      'Tanggal Kembali': b.return_date ? format(new Date(b.return_date), 'dd/MM/yyyy') : '-',
      'Status': b.status === 'borrowed' ? 'Dipinjam' : b.status === 'returned' ? 'Dikembalikan' : 'Terlambat',
      'Denda (Rp)': b.fine_amount || 0
    }))
    
    const ws = XLSX.utils.json_to_sheet(data)
    const wb = XLSX.utils.book_new()
    XLSX.utils.book_append_sheet(wb, ws, 'Peminjaman')
    XLSX.writeFile(wb, `Laporan_Peminjaman_${format(new Date(), 'yyyy-MM-dd')}.xlsx`)
  } catch (err) {
    console.error('Error exporting:', err)
    error.value = 'Gagal export data'
  } finally {
    isExporting.value = false
  }
}

const exportBooksExcel = async () => {
  isExporting.value = true
  
  try {
    const data = allBooks.value.map((b: any) => ({
      'ID': b.id,
      'Judul': b.title,
      'Penulis': b.author,
      'Penerbit': b.publisher,
      'Tahun': b.publish_year,
      'ISBN': b.isbn,
      'Kategori': b.category?.name || '',
      'Total Stok': b.stock,
      'Dipinjam': b.borrowed || 0,
      'Tersedia': (b.stock || 0) - (b.borrowed || 0)
    }))
    
    const ws = XLSX.utils.json_to_sheet(data)
    const wb = XLSX.utils.book_new()
    XLSX.utils.book_append_sheet(wb, ws, 'Buku')
    XLSX.writeFile(wb, `Data_Buku_${format(new Date(), 'yyyy-MM-dd')}.xlsx`)
  } catch (err) {
    console.error('Error exporting:', err)
    error.value = 'Gagal export data'
  } finally {
    isExporting.value = false
  }
}

const exportMembersExcel = async () => {
  isExporting.value = true
  
  try {
    const data = allMembers.value.map((m: any) => ({
      'ID': m.id,
      'NIK': m.nik || '',
      'NIS/NIM/NIP': m.institutional_number || '',
      'Nama': m.name,
      'Email': m.email,
      'No. HP': m.phone,
      'Alamat': m.address,
      'Tipe': m.type,
      'Status': m.status === 'active' ? 'Aktif' : 'Diblokir',
      'Tunggakan (Rp)': m.total_fines || 0,
      'Terdaftar': m.created_at ? format(new Date(m.created_at), 'dd/MM/yyyy') : ''
    }))
    
    const ws = XLSX.utils.json_to_sheet(data)
    const wb = XLSX.utils.book_new()
    XLSX.utils.book_append_sheet(wb, ws, 'Member')
    XLSX.writeFile(wb, `Data_Member_${format(new Date(), 'yyyy-MM-dd')}.xlsx`)
  } catch (err) {
    console.error('Error exporting:', err)
    error.value = 'Gagal export data'
  } finally {
    isExporting.value = false
  }
}

const exportBorrowingsPDF = async () => {
  isExporting.value = true
  
  try {
    const doc = new jsPDF()
    
    // Header
    doc.setFontSize(18)
    doc.text('Laporan Peminjaman Perpustakaan', 14, 22)
    doc.setFontSize(11)
    doc.text(`Tanggal: ${format(new Date(), 'dd MMMM yyyy', { locale: localeId })}`, 14, 30)
    
    // Table
    const tableData = allBorrowings.value.map((b: any) => [
      b.member?.name || '',
      b.book?.title || '',
      b.borrow_date ? format(new Date(b.borrow_date), 'dd/MM/yy') : '',
      b.return_date ? format(new Date(b.return_date), 'dd/MM/yy') : '-',
      b.status === 'borrowed' ? 'Dipinjam' : b.status === 'returned' ? 'Kembali' : 'Telat',
      `Rp ${(b.fine_amount || 0).toLocaleString('id-ID')}`
    ])
    
    autoTable(doc, {
      head: [['Member', 'Buku', 'Pinjam', 'Kembali', 'Status', 'Denda']],
      body: tableData,
      startY: 40,
      styles: { fontSize: 8 },
      headStyles: { fillColor: [16, 185, 129] }
    })
    
    doc.save(`Laporan_Peminjaman_${format(new Date(), 'yyyy-MM-dd')}.pdf`)
  } catch (err) {
    console.error('Error exporting:', err)
    error.value = 'Gagal export PDF'
  } finally {
    isExporting.value = false
  }
}

const formatCurrency = (value: number) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(value)

// On mounted
onMounted(() => {
  fetchReportData()
})

// Watch period changes
watch(selectedPeriod, () => {
  fetchReportData()
})
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Laporan & Statistik</h1>
        <p class="text-gray-500">Analisis data perpustakaan</p>
      </div>
      <div class="flex items-center gap-3">
        <BaseButton variant="ghost" @click="fetchReportData" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <Calendar class="w-5 h-5 text-gray-400" />
        <BaseSelect v-model="selectedPeriod" :options="periodOptions" class="w-48" />
      </div>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <!-- Loading State -->
    <div v-if="isLoading" class="flex items-center justify-center py-12">
      <RefreshCw class="w-8 h-8 text-primary-500 animate-spin" />
    </div>

    <template v-else>
      <!-- Charts Section -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Trend Chart -->
        <BaseCard title="Tren Peminjaman & Pengembalian">
          <template #header>
            <div class="flex items-center justify-between w-full">
              <div class="flex items-center gap-2">
                <TrendingUp class="w-5 h-5 text-primary-500" />
                <h3 class="font-semibold text-gray-900">Tren Peminjaman & Pengembalian</h3>
              </div>
            </div>
          </template>
          <LineChart :labels="trendLabels" :datasets="trendDatasets" :height="280" />
        </BaseCard>

        <!-- Category Distribution -->
        <BaseCard>
          <template #header>
            <div class="flex items-center gap-2">
              <Book class="w-5 h-5 text-primary-500" />
              <h3 class="font-semibold text-gray-900">Distribusi Kategori Buku</h3>
            </div>
          </template>
          <DoughnutChart :labels="categoryLabels" :data="categoryData" :height="280" />
        </BaseCard>
      </div>

      <!-- Top Books Chart -->
      <BaseCard>
        <template #header>
          <div class="flex items-center gap-2">
            <Book class="w-5 h-5 text-amber-500" />
            <h3 class="font-semibold text-gray-900">Buku Terpopuler</h3>
          </div>
        </template>
        <BarChart :labels="topBookLabels" :data="topBookData" label="Jumlah Dipinjam" :height="300" />
      </BaseCard>

      <!-- Top Lists -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Top 10 Books -->
        <BaseCard :no-padding="true">
          <template #header>
            <div class="flex items-center gap-2">
              <Book class="w-5 h-5 text-primary-500" />
              <h3 class="font-semibold text-gray-900">Top 10 Buku Terpopuler</h3>
            </div>
          </template>
          <div class="divide-y divide-gray-100">
            <div
              v-for="(book, index) in topBorrowedBooks"
              :key="book.id"
              class="flex items-center gap-4 px-6 py-3 hover:bg-gray-50"
            >
              <div class="w-8 h-8 rounded-full bg-primary-100 flex items-center justify-center font-bold text-primary-600">
                {{ index + 1 }}
              </div>
              <div class="flex-1 min-w-0">
                <p class="font-medium text-gray-900 truncate">{{ book.title }}</p>
                <p class="text-sm text-gray-500">{{ book.author }}</p>
              </div>
              <div class="text-right">
                <p class="font-semibold text-gray-900">{{ book.borrowed }}</p>
                <p class="text-xs text-gray-500">kali dipinjam</p>
              </div>
            </div>
            <div v-if="topBorrowedBooks.length === 0" class="p-8 text-center text-gray-500">
              Belum ada data
            </div>
          </div>
        </BaseCard>

        <!-- Top 10 Members -->
        <BaseCard :no-padding="true">
          <template #header>
            <div class="flex items-center gap-2">
              <Users class="w-5 h-5 text-blue-500" />
              <h3 class="font-semibold text-gray-900">Top 10 Member Teraktif</h3>
            </div>
          </template>
          <div class="divide-y divide-gray-100">
            <div
              v-for="(item, index) in topActiveMembers"
              :key="item.member?.id"
              class="flex items-center gap-4 px-6 py-3 hover:bg-gray-50"
            >
              <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center font-bold text-blue-600">
                {{ index + 1 }}
              </div>
              <img 
                :src="item.member?.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(item.member?.name || 'U')}&background=random`" 
                class="w-10 h-10 rounded-full object-cover" 
              />
              <div class="flex-1 min-w-0">
                <p class="font-medium text-gray-900 truncate">{{ item.member?.name }}</p>
                <p class="text-sm text-gray-500">
                  {{ item.member?.institutional_number || item.member?.member_id || '' }}
                </p>
              </div>
              <div class="text-right">
                <p class="font-semibold text-gray-900">{{ item.count }}</p>
                <p class="text-xs text-gray-500">peminjaman</p>
              </div>
            </div>
            <div v-if="topActiveMembers.length === 0" class="p-8 text-center text-gray-500">
              Belum ada data
            </div>
          </div>
        </BaseCard>
      </div>

      <!-- Export Section -->
      <BaseCard title="Export Laporan">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <!-- Export Borrowings -->
          <div class="p-4 border border-gray-200 rounded-xl hover:border-primary-300 hover:bg-primary-50/50 transition-colors">
            <div class="flex items-center gap-3 mb-3">
              <div class="p-2 bg-green-100 rounded-lg">
                <FileSpreadsheet class="w-5 h-5 text-green-600" />
              </div>
              <div>
                <h4 class="font-medium text-gray-900">Laporan Peminjaman</h4>
                <p class="text-xs text-gray-500">Export data peminjaman</p>
              </div>
            </div>
            <div class="flex gap-2">
              <BaseButton v-if="authStore.hasPermission('reports.export')" size="sm" class="flex-1" :loading="isExporting" @click="exportBorrowingsExcel">
                <Download class="w-4 h-4" />
                Excel
              </BaseButton>
              <BaseButton v-if="authStore.hasPermission('reports.export')" size="sm" variant="secondary" class="flex-1" :loading="isExporting" @click="exportBorrowingsPDF">
                <FileText class="w-4 h-4" />
                PDF
              </BaseButton>
            </div>
          </div>

          <!-- Export Books -->
          <div class="p-4 border border-gray-200 rounded-xl hover:border-primary-300 hover:bg-primary-50/50 transition-colors">
            <div class="flex items-center gap-3 mb-3">
              <div class="p-2 bg-blue-100 rounded-lg">
                <Book class="w-5 h-5 text-blue-600" />
              </div>
              <div>
                <h4 class="font-medium text-gray-900">Data Buku</h4>
                <p class="text-xs text-gray-500">Export seluruh data buku</p>
              </div>
            </div>
            <BaseButton v-if="authStore.hasPermission('reports.export')" size="sm" class="w-full" :loading="isExporting" @click="exportBooksExcel">
              <Download class="w-4 h-4" />
              Export Excel
            </BaseButton>
          </div>

          <!-- Export Members -->
          <div class="p-4 border border-gray-200 rounded-xl hover:border-primary-300 hover:bg-primary-50/50 transition-colors">
            <div class="flex items-center gap-3 mb-3">
              <div class="p-2 bg-purple-100 rounded-lg">
                <Users class="w-5 h-5 text-purple-600" />
              </div>
              <div>
                <h4 class="font-medium text-gray-900">Data Member</h4>
                <p class="text-xs text-gray-500">Export seluruh data member</p>
              </div>
            </div>
            <BaseButton v-if="authStore.hasPermission('reports.export')" size="sm" class="w-full" :loading="isExporting" @click="exportMembersExcel">
              <Download class="w-4 h-4" />
              Export Excel
            </BaseButton>
          </div>
        </div>
      </BaseCard>
    </template>
  </div>
</template>
