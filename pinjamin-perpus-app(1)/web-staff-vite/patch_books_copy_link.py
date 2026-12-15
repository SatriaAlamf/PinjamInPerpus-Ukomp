import io

# ---------------- CopiesView.vue ----------------
p = 'src/views/CopiesView.vue'
s = io.open(p, encoding='utf-8').read()

# import useRoute/useRouter
if "from 'vue-router'" not in s:
    s = s.replace("import { computed, onMounted, ref, watch } from 'vue'",
                  "import { computed, onMounted, ref, watch } from 'vue'\nimport { useRoute, useRouter } from 'vue-router'", 1)

anchor = "const fetchCopies = async () => {"
new_state = """const route = useRoute()
const router = useRouter()

const bookFilter = ref<number | null>(route.query.book_id ? Number(route.query.book_id) : null)

const bookFilterLabel = computed(() => {
  const first = copies.value[0]?.book?.title
  if (first) return first
  return bookFilter.value ? `Judul #${bookFilter.value}` : ''
})

const clearBookFilter = () => {
  bookFilter.value = null
  router.replace({ path: '/copies' })
  currentPage.value = 1
  fetchCopies()
}

""" + anchor
assert anchor in s
s = s.replace(anchor, new_state, 1)

s = s.replace("""      location_id: locationFilter.value ? Number(locationFilter.value) : undefined,""",
              """      location_id: locationFilter.value ? Number(locationFilter.value) : undefined,
      book_id: bookFilter.value ?? undefined,""", 1)

# chip in filter card: insert after <BaseCard> opening of filter card
old = """    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari kode eksemplar atau judul..." />"""
new = """    <BaseCard>
      <div v-if="bookFilter" class="mb-4 flex items-center gap-2 p-3 bg-primary-50 border border-primary-100 rounded-lg">
        <span class="text-sm text-primary-700">
          Menampilkan eksemplar untuk: <strong>{{ bookFilterLabel }}</strong>
        </span>
        <button class="text-xs text-primary-600 underline" @click="clearBookFilter">Tampilkan semua</button>
      </div>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari kode eksemplar atau judul..." />"""
assert old in s
s = s.replace(old, new, 1)
io.open(p, 'w', encoding='utf-8', newline='').write(s)

# ---------------- BooksView.vue ----------------
p = 'src/views/BooksView.vue'
s = io.open(p, encoding='utf-8').read()

s = s.replace("import { Plus, Edit, Trash2, QrCode, Eye, Download, RefreshCw, BookOpen, Star } from 'lucide-vue-next'",
              "import { Plus, Edit, Trash2, QrCode, Eye, Download, RefreshCw, BookOpen, Star, Library } from 'lucide-vue-next'", 1)

old_actions = """            <BaseButton
              v-if="authStore.hasPermission('books.delete')"
              variant="ghost"
              size="sm"
              @click.stop="confirmDelete(row)"
            >
              <Trash2 class="w-4 h-4 text-red-500" />
            </BaseButton>"""
new_actions = """            <BaseButton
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
            </BaseButton>"""
assert old_actions in s
s = s.replace(old_actions, new_actions, 1)
io.open(p, 'w', encoding='utf-8', newline='').write(s)

print('books/copies nav patched')
