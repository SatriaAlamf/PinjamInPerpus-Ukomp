package com.pinjaminperpus.mobile_android.ui.screens.catalog

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.outlined.FilterList
import androidx.compose.material.icons.outlined.SwapVert
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatActiveFilterChip
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatBookGridTile
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatBookListRow
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatCategoryChips
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatChip
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatCollectionCard
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatColors
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatControlButton
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatEmptyState
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatField
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatGhostButton
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatGridSkeleton
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatPrimaryButton
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatRadioRow
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatSearchHeader
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatSectionHeader
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatSkeletonBox
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatText
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatViewToggle
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatYearRange
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatalogFilters
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatalogFilterOptions
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatalogSort
import com.pinjaminperpus.mobile_android.ui.viewmodel.CatalogViewModel

/**
 * Katalog — konversi prototipe "Katalog PinjamIn Perpus" (14 frame).
 *
 * Dua mode dalam satu layar:
 *  - Discovery (frame 1): pencarian, chip kategori, koleksi tematik, rating tertinggi, buku terbaru.
 *  - Hasil (frame 8/9/10/13/14): grid atau list, filter lanjutan (frame 11), urutkan (frame 12),
 *    chip filter aktif, jumlah hasil, state kosong / memuat / galat.
 *
 * Frame yang dibuang karena tidak ada padanan backend: hero editorial "Pilihan Minggu Ini",
 * grid "Suasana", filter Koleksi & Lokasi, dan "Paling Banyak Disimpan".
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CatalogScreen(
    catalogViewModel: CatalogViewModel,
    onBookClick: (String) -> Unit,
    onNotificationClick: () -> Unit,
    onQrScanClick: () -> Unit = {},
    onOpenReader: (String) -> Unit = {},
    onOpenCollection: (String) -> Unit = {},
    initialCategoryId: Int? = null,
    initialCategoryName: String? = null,
    initialSortKey: String? = null,
    initialMode: String? = null
) {
    val categories by catalogViewModel.categories.collectAsState()
    val books by catalogViewModel.books.collectAsState()
    val isLoading by catalogViewModel.isLoading.collectAsState()
    val isLoadingMore by catalogViewModel.isLoadingMore.collectAsState()
    val error by catalogViewModel.error.collectAsState()
    val totalBooks by catalogViewModel.totalBooks.collectAsState()
    val searchQuery by catalogViewModel.searchQuery.collectAsState()
    val selectedCategoryId by catalogViewModel.selectedCategoryId.collectAsState()
    val filters by catalogViewModel.filters.collectAsState()
    val sort by catalogViewModel.sort.collectAsState()
    val gridView by catalogViewModel.gridView.collectAsState()
    val languages by catalogViewModel.languages.collectAsState()
    val favoriteIds by catalogViewModel.favoriteIds.collectAsState()
    val newArrivals by catalogViewModel.newArrivals.collectAsState()
    val topRated by catalogViewModel.topRated.collectAsState()
    val collections by catalogViewModel.collections.collectAsState()
    val discoveryLoading by catalogViewModel.discoveryLoading.collectAsState()
    val feedMode by catalogViewModel.feedMode.collectAsState()

    val context = LocalContext.current
    val storageBase = remember { ApiConfig.getStorageBaseUrl() }

    var resultsMode by remember { mutableStateOf(initialCategoryId != null) }
    var showFilter by remember { mutableStateOf(false) }
    var showSort by remember { mutableStateOf(false) }
    val listState = rememberLazyListState()
    val searchFocus = remember { androidx.compose.ui.focus.FocusRequester() }
    var wantFocus by remember { mutableStateOf(false) }

    LaunchedEffect(wantFocus, resultsMode) {
        if (wantFocus && resultsMode) {
            runCatching { searchFocus.requestFocus() }
            wantFocus = false
        }
    }

    // Kategori dari Beranda: langsung tampilkan hasil tersaring satu kategori.
    LaunchedEffect(initialCategoryId, initialCategoryName) {
        if (initialCategoryId != null) {
            catalogViewModel.setFilters(
                CatalogFilters(categoryId = initialCategoryId, categoryName = initialCategoryName)
            )
            resultsMode = true
        }
    }

    // Rak dari Beranda: "Baru Hadir di Rak" → terbaru, "Sedang Banyak Diminati" → paling dipinjam,
    // "Pilihan Untukmu" → rekomendasi backend.
    LaunchedEffect(initialSortKey, initialMode) {
        when {
            initialMode == "for-you" -> {
                catalogViewModel.openForYou()
                resultsMode = true
            }
            CatalogSort.fromKey(initialSortKey) != null -> {
                catalogViewModel.setSortOption(CatalogSort.fromKey(initialSortKey)!!)
                resultsMode = true
            }
        }
    }

    fun coverUrl(book: BookResponse): String? = book.cover?.let { cover ->
        when {
            cover.startsWith("http") -> cover
            cover.startsWith("/") -> storageBase + cover.removePrefix("/")
            else -> storageBase + cover
        }
    }

    val shouldLoadMore by remember {
        derivedStateOf {
            val last = listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0
            val total = listState.layoutInfo.totalItemsCount
            total > 0 && last >= total - 3
        }
    }
    LaunchedEffect(shouldLoadMore, resultsMode) {
        if (resultsMode && shouldLoadMore) catalogViewModel.loadMore()
    }

    val activeFilterCount = filters.activeCount

    Box(
        Modifier
            .fillMaxSize()
            .background(CatColors.Bg)
            .statusBarsPadding()
    ) {
        Column(Modifier.fillMaxSize()) {
            CatSearchHeader(
                query = searchQuery,
                onQueryChange = {
                    catalogViewModel.setSearchQuery(it)
                    if (it.isNotBlank()) resultsMode = true
                },
                onScanClick = onQrScanClick,
                editable = resultsMode,
                focusRequester = searchFocus,
                onActivate = {
                    resultsMode = true
                    wantFocus = true
                },
                onBackClick = if (resultsMode) {
                    {
                        resultsMode = false
                        catalogViewModel.setSearchQuery("")
                        catalogViewModel.clearFilters()
                        catalogViewModel.setSelectedCategory(null)
                        catalogViewModel.closeFeedMode()
                        catalogViewModel.setSortOption(CatalogSort.RELEVANCE)
                    }
                } else null
            )

            if (!resultsMode) {
                DiscoveryContent(
                    categories = categories,
                    selectedCategoryId = selectedCategoryId,
                    onSelectCategory = { category ->
                        catalogViewModel.setSelectedCategory(category?.id, category?.name)
                        resultsMode = true
                    },
                    collections = collections,
                    onOpenCollection = { slug -> onOpenCollection(slug) },
                    topRated = topRated,
                    newArrivals = newArrivals,
                    books = books,
                    loading = discoveryLoading || isLoading,
                    coverUrlOf = { coverUrl(it) },
                    favoriteIds = favoriteIds,
                    onOpenBook = { onBookClick(it.id.toString()) },
                    onToggleFavorite = { catalogViewModel.toggleFavorite(it.id) },
                    onSeeAll = { resultsMode = true }
                )
            } else {
                ResultsContent(
                    listState = listState,
                    books = books,
                    totalBooks = totalBooks,
                    loading = isLoading,
                    loadingMore = isLoadingMore,
                    error = error,
                    query = searchQuery,
                    gridView = gridView,
                    filters = filters,
                    sort = sort,
                    feedMode = feedMode,
                    languageOptions = languages,
                    favoriteIds = favoriteIds,
                    coverUrlOf = { coverUrl(it) },
                    onOpenBook = { onBookClick(it.id.toString()) },
                    onToggleFavorite = { catalogViewModel.toggleFavorite(it.id) },
                    onOpenFilter = { showFilter = true },
                    onOpenSort = { showSort = true },
                    onSetGrid = { catalogViewModel.setGridView(it) },
                    onRemoveFilter = { catalogViewModel.setFilters(it) },
                    onClearAllFilters = { catalogViewModel.clearFilters() },
                    onRetry = { catalogViewModel.refresh() }
                )
            }
        }
    }

    if (showFilter) {
        CatalogFilterSheet(
            current = filters,
            categories = categories,
            languages = languages,
            resultCount = totalBooks,
            onDismiss = { showFilter = false },
            onApply = {
                catalogViewModel.setFilters(it)
                showFilter = false
            }
        )
    }

    if (showSort) {
        CatalogSortSheet(
            current = sort,
            onDismiss = { showSort = false },
            onSelect = {
                catalogViewModel.setSortOption(it)
                showSort = false
            }
        )
    }
}

// ==================== DISCOVERY ====================

@Composable
private fun DiscoveryContent(
    categories: List<com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse>,
    selectedCategoryId: Int?,
    onSelectCategory: (com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse?) -> Unit,
    collections: List<com.pinjaminperpus.mobile_android.data.remote.response.ReadingListResponse>,
    onOpenCollection: (String) -> Unit,
    topRated: List<BookResponse>,
    newArrivals: List<BookResponse>,
    books: List<BookResponse>,
    loading: Boolean,
    coverUrlOf: (BookResponse) -> String?,
    favoriteIds: Set<Int>,
    onOpenBook: (BookResponse) -> Unit,
    onToggleFavorite: (BookResponse) -> Unit,
    onSeeAll: () -> Unit
) {
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
        CatCategoryChips(
            categories = categories,
            selectedId = selectedCategoryId,
            onSelect = onSelectCategory
        )
        Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))

        // Koleksi tematik (reading list publik)
        if (collections.isNotEmpty()) {
            Spacer(Modifier.height(28.dp))
            CatSectionHeader(
                title = "Koleksi Pilihan",
                subtitle = "Kumpulan buku dari pembaca dan pustakawan.",
                linkLabel = "Lihat semua",
                onLink = { onOpenCollection(collections.first().slug) }
            )
            Row(
                modifier = Modifier.horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp),
                horizontalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                collections.forEach { list ->
                    CatCollectionCard(list = list, onOpen = { onOpenCollection(list.slug) })
                }
            }
        }

        // Rating tertinggi
        if (topRated.isNotEmpty()) {
            Spacer(Modifier.height(28.dp))
            CatSectionHeader(
                title = "Rating Tertinggi",
                subtitle = "Buku yang paling disukai pembaca.",
                onLink = onSeeAll
            )
            Row(
                modifier = Modifier.horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp),
                horizontalArrangement = Arrangement.spacedBy(14.dp)
            ) {
                topRated.forEach { book ->
                    Column(Modifier.width(118.dp)) {
                        CatBookGridTile(
                            book = book,
                            coverUrl = coverUrlOf(book),
                            favorite = favoriteIds.contains(book.id),
                            onOpen = { onOpenBook(book) },
                            onToggleFavorite = { onToggleFavorite(book) }
                        )
                    }
                }
            }
        }

        // Buku terbaru
        if (newArrivals.isNotEmpty()) {
            Spacer(Modifier.height(32.dp))
            CatSectionHeader(
                title = "Baru di Rak",
                subtitle = "Koleksi terbaru perpustakaan.",
                onLink = onSeeAll
            )
            Row(
                modifier = Modifier.horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp),
                horizontalArrangement = Arrangement.spacedBy(14.dp)
            ) {
                newArrivals.forEach { book ->
                    Column(Modifier.width(118.dp)) {
                        CatBookGridTile(
                            book = book,
                            coverUrl = coverUrlOf(book),
                            favorite = favoriteIds.contains(book.id),
                            onOpen = { onOpenBook(book) },
                            onToggleFavorite = { onToggleFavorite(book) }
                        )
                    }
                }
            }
        }

        Spacer(Modifier.height(32.dp))
        CatSectionHeader(
            title = "Semua Buku",
            subtitle = if (loading) "Memuat katalog…" else "${books.size} judul siap dijelajahi.",
            onLink = onSeeAll
        )

        when {
            loading && books.isEmpty() -> CatGridSkeleton(rows = 2)
            books.isEmpty() -> CatEmptyState(
                title = "Katalog masih kosong",
                body = "Belum ada buku yang bisa ditampilkan saat ini."
            )
            else -> {
                books.take(6).chunked(2).forEach { row ->
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp),
                        horizontalArrangement = Arrangement.spacedBy(14.dp)
                    ) {
                        row.forEach { book ->
                            Box(Modifier.weight(1f)) {
                                CatBookGridTile(
                                    book = book,
                                    coverUrl = coverUrlOf(book),
                                    favorite = favoriteIds.contains(book.id),
                                    onOpen = { onOpenBook(book) },
                                    onToggleFavorite = { onToggleFavorite(book) }
                                )
                            }
                        }
                        repeat(2 - row.size) { Spacer(Modifier.weight(1f)) }
                    }
                }
                Spacer(Modifier.height(8.dp))
                Box(Modifier.fillMaxWidth().padding(16.dp)) {
                    CatGhostButton("Lihat semua buku", onSeeAll, Modifier.fillMaxWidth())
                }
            }
        }
        Spacer(Modifier.height(24.dp))
    }
}

// ==================== HASIL ====================

@Composable
private fun ResultsContent(
    listState: androidx.compose.foundation.lazy.LazyListState,
    books: List<BookResponse>,
    totalBooks: Int,
    loading: Boolean,
    loadingMore: Boolean,
    error: String?,
    query: String,
    gridView: Boolean,
    filters: CatalogFilters,
    sort: CatalogSort,
    feedMode: String?,
    languageOptions: List<String>,
    favoriteIds: Set<Int>,
    coverUrlOf: (BookResponse) -> String?,
    onOpenBook: (BookResponse) -> Unit,
    onToggleFavorite: (BookResponse) -> Unit,
    onOpenFilter: () -> Unit,
    onOpenSort: () -> Unit,
    onSetGrid: (Boolean) -> Unit,
    onRemoveFilter: (CatalogFilters) -> Unit,
    onClearAllFilters: () -> Unit,
    onRetry: () -> Unit
) {
    // Mode "Untukmu": isi sudah dipilih backend, jadi filter/urutan disembunyikan agar tidak menipu.
    if (feedMode == "for-you") {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .background(CatColors.GreenTint)
                .padding(horizontal = 16.dp, vertical = 12.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Text("UNTUKMU", style = CatText.Kicker)
            Text(
                "Dipilih dari riwayat baca dan koleksimu.",
                style = CatText.Meta,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
            Spacer(Modifier.weight(1f))
            CatViewToggle(gridActive = gridView, onGrid = { onSetGrid(true) }, onList = { onSetGrid(false) })
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))
    } else {
    // Bilah kontrol: filter, urutkan, tampilan
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .background(CatColors.Surface)
            .padding(horizontal = 16.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        CatControlButton(
            icon = Icons.Outlined.FilterList,
            label = "Filter",
            badge = filters.activeCount,
            onClick = onOpenFilter
        )
        CatControlButton(
            icon = Icons.Outlined.SwapVert,
            label = sort.label,
            onClick = onOpenSort
        )
        Spacer(Modifier.weight(1f))
        CatViewToggle(gridActive = gridView, onGrid = { onSetGrid(true) }, onList = { onSetGrid(false) })
    }
    Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))
    }

    // Chip filter aktif
    if (!filters.isEmpty) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .horizontalScroll(rememberScrollState())
                .background(CatColors.Surface)
                .padding(horizontal = 16.dp, vertical = 10.dp),
            horizontalArrangement = Arrangement.spacedBy(8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            filters.labelList().forEachIndexed { index, label ->
                CatActiveFilterChip(label = label) {
                    onRemoveFilter(filters.withoutIndexedLabel(label))
                }
            }
            Text(
                "Hapus semua",
                style = CatText.Link.copy(fontSize = 13.sp),
                modifier = Modifier.padding(start = 6.dp).clickable(onClick = onClearAllFilters)
            )
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))
    }

    // Jumlah hasil
    Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 14.dp)) {
        Text(
            buildString {
                if (feedMode == "for-you") append("$totalBooks rekomendasi") else append("$totalBooks judul")
                if (query.isNotBlank()) append(" untuk “$query”")
            },
            style = CatText.Count
        )
    }

    when {
        loading && books.isEmpty() -> CatGridSkeleton(rows = 3)

        error != null && books.isEmpty() -> CatEmptyState(
            title = "Koneksi bermasalah",
            body = error,
            primaryLabel = "Coba lagi",
            onPrimary = onRetry
        )

        books.isEmpty() -> CatEmptyState(
            title = "Tidak ada hasil",
            body = "Coba kata kunci lain atau longgarkan filter yang aktif.",
            primaryLabel = "Hapus semua filter",
            onPrimary = onClearAllFilters
        )

        else -> LazyColumn(
            state = listState,
            modifier = Modifier.fillMaxSize(),
            contentPadding = androidx.compose.foundation.layout.PaddingValues(bottom = 88.dp)
        ) {
            if (gridView) {
                items(books.chunked(2).size) { rowIndex ->
                    val row = books.chunked(2)[rowIndex]
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp),
                        horizontalArrangement = Arrangement.spacedBy(14.dp)
                    ) {
                        row.forEach { book ->
                            Box(Modifier.weight(1f)) {
                                CatBookGridTile(
                                    book = book,
                                    coverUrl = coverUrlOf(book),
                                    favorite = favoriteIds.contains(book.id),
                                    onOpen = { onOpenBook(book) },
                                    onToggleFavorite = { onToggleFavorite(book) }
                                )
                            }
                        }
                        repeat(2 - row.size) { Spacer(Modifier.weight(1f)) }
                    }
                }
            } else {
                items(books.size) { index ->
                    val book = books[index]
                    CatBookListRow(
                        book = book,
                        coverUrl = coverUrlOf(book),
                        favorite = favoriteIds.contains(book.id),
                        onOpen = { onOpenBook(book) },
                        onToggleFavorite = { onToggleFavorite(book) }
                    )
                }
            }

            item(key = "footer") {
                if (loadingMore) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(vertical = 24.dp),
                        horizontalArrangement = Arrangement.Center
                    ) {
                        androidx.compose.material3.CircularProgressIndicator(
                            color = CatColors.Green,
                            strokeWidth = 2.dp,
                            modifier = Modifier.height(18.dp)
                        )
                    }
                } else {
                    Spacer(Modifier.height(24.dp))
                }
            }
        }
    }
}

/** Salinan filter tanpa satu label tertentu (dipakai chip yang dilepas). */
private fun CatalogFilters.withoutIndexedLabel(label: String): CatalogFilters {
    var next = this
    if (categoryName == label) next = next.copy(categoryId = null, categoryName = null)
    if (label == "Tersedia") next = next.copy(availableOnly = false)
    if (language == label) next = next.copy(language = null)
    if (yearFrom != null || yearTo != null) {
        val yearLabel = when {
            yearFrom != null && yearTo != null -> "$yearFrom–$yearTo"
            yearFrom != null -> "≥ $yearFrom"
            else -> "≤ $yearTo"
        }
        if (label == yearLabel) next = next.copy(yearFrom = null, yearTo = null)
    }
    if (pagesMin != null || pagesMax != null) {
        val pageLabel = when {
            pagesMin != null && pagesMax != null -> "$pagesMin–$pagesMax hlm"
            pagesMin != null -> "≥ $pagesMin hlm"
            else -> "≤ $pagesMax hlm"
        }
        if (label == pageLabel) next = next.copy(pagesMin = null, pagesMax = null)
    }
    if (label == "Penulis: $author") next = next.copy(author = null)
    if (label == "Penerbit: $publisher") next = next.copy(publisher = null)
    return next
}

// ==================== SHEET FILTER (frame 11) ====================

@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
private fun CatalogFilterSheet(
    current: CatalogFilters,
    categories: List<com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse>,
    languages: List<String>,
    resultCount: Int,
    onDismiss: () -> Unit,
    onApply: (CatalogFilters) -> Unit
) {
    var draft by remember { mutableStateOf(current) }
    var yearFrom by remember { mutableStateOf(current.yearFrom ?: CatalogFilterOptions.years.first) }
    var yearTo by remember { mutableStateOf(current.yearTo ?: CatalogFilterOptions.years.last) }

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        containerColor = CatColors.Surface,
        sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    ) {
        Column(Modifier.fillMaxWidth()) {
            Row(
                modifier = Modifier.fillMaxWidth().padding(start = 20.dp, end = 8.dp, bottom = 8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text("Filter", style = CatText.SheetTitle)
                if (draft.activeCount > 0) {
                    Spacer(Modifier.width(8.dp))
                    Text("· ${draft.activeCount} aktif", style = CatText.Meta)
                }
                Spacer(Modifier.weight(1f))
                Text(
                    "Tutup",
                    style = CatText.Link,
                    modifier = Modifier.clickable(onClick = onDismiss).padding(8.dp)
                )
            }
            Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))

            Column(
                Modifier
                    .fillMaxWidth()
                    .heightIn(max = 528.dp)
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 16.dp)
            ) {
                Spacer(Modifier.height(16.dp))
                Text("Ketersediaan", style = CatText.GroupTitle)
                CatRadioRow("Semua buku", null, !draft.availableOnly) {
                    draft = draft.copy(availableOnly = false)
                }
                CatRadioRow("Tersedia untuk dipinjam", null, draft.availableOnly) {
                    draft = draft.copy(availableOnly = true)
                }

                Spacer(Modifier.height(16.dp))
                Text("Kategori", style = CatText.GroupTitle)
                Spacer(Modifier.height(8.dp))
                Row(
                    modifier = Modifier.horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    CatChip("Semua kategori", draft.categoryId == null) {
                        draft = draft.copy(categoryId = null, categoryName = null)
                    }
                    categories.forEach { category ->
                        CatChip(category.name, draft.categoryId == category.id) {
                            draft = draft.copy(categoryId = category.id, categoryName = category.name)
                        }
                    }
                }

                if (languages.isNotEmpty()) {
                    Spacer(Modifier.height(16.dp))
                    Text("Bahasa", style = CatText.GroupTitle)
                    Spacer(Modifier.height(8.dp))
                    Row(
                        modifier = Modifier.horizontalScroll(rememberScrollState()),
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        CatChip("Semua", draft.language == null) { draft = draft.copy(language = null) }
                        languages.forEach { language ->
                            CatChip(language, draft.language == language) {
                                draft = draft.copy(language = language)
                            }
                        }
                    }
                }

                Spacer(Modifier.height(16.dp))
                Text("Tahun terbit", style = CatText.GroupTitle)
                CatYearRange(from = yearFrom, to = yearTo) { from, to ->
                    yearFrom = from
                    yearTo = to
                    draft = draft.copy(yearFrom = from, yearTo = to)
                }

                Spacer(Modifier.height(16.dp))
                Text("Jumlah halaman", style = CatText.GroupTitle)
                Spacer(Modifier.height(8.dp))
                FlowRow(
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    CatalogFilterOptions.pageRanges.forEach { range ->
                        val active = draft.pagesMin == range.min && draft.pagesMax == range.max
                        CatChip(range.label, active) {
                            draft = if (active) {
                                draft.copy(pagesMin = null, pagesMax = null)
                            } else {
                                draft.copy(pagesMin = range.min, pagesMax = range.max)
                            }
                        }
                    }
                }

                Spacer(Modifier.height(16.dp))
                Text("Penulis", style = CatText.GroupTitle)
                Spacer(Modifier.height(8.dp))
                CatField(
                    value = draft.author.orEmpty(),
                    onValueChange = { draft = draft.copy(author = it.ifBlank { null }) },
                    placeholder = "Nama penulis"
                )

                Spacer(Modifier.height(16.dp))
                Text("Penerbit", style = CatText.GroupTitle)
                Spacer(Modifier.height(8.dp))
                CatField(
                    value = draft.publisher.orEmpty(),
                    onValueChange = { draft = draft.copy(publisher = it.ifBlank { null }) },
                    placeholder = "Nama penerbit"
                )
                Spacer(Modifier.height(24.dp))
            }

            Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))
            Row(
                modifier = Modifier.fillMaxWidth().padding(16.dp),
                horizontalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                CatGhostButton(
                    "Reset",
                    onClick = {
                        draft = CatalogFilters()
                        yearFrom = CatalogFilterOptions.years.first
                        yearTo = CatalogFilterOptions.years.last
                    },
                    modifier = Modifier.width(112.dp)
                )
                CatPrimaryButton(
                    label = "Terapkan · tampilkan $resultCount judul",
                    onClick = { onApply(draft) },
                    modifier = Modifier.weight(1f)
                )
            }
        }
    }
}

// ==================== SHEET URUTKAN (frame 12) ====================

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun CatalogSortSheet(
    current: CatalogSort,
    onDismiss: () -> Unit,
    onSelect: (CatalogSort) -> Unit
) {
    ModalBottomSheet(
        onDismissRequest = onDismiss,
        containerColor = CatColors.Surface,
        sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    ) {
        Column(Modifier.fillMaxWidth().padding(bottom = 24.dp)) {
            Row(
                modifier = Modifier.fillMaxWidth().padding(start = 20.dp, end = 8.dp, bottom = 8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text("Urutkan", style = CatText.SheetTitle)
                Spacer(Modifier.weight(1f))
                Text(
                    "Tutup",
                    style = CatText.Link,
                    modifier = Modifier.clickable(onClick = onDismiss).padding(8.dp)
                )
            }
            Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))

            CatalogSort.entries.forEach { option ->
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clickable { onSelect(option) }
                        .padding(horizontal = 16.dp, vertical = 14.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Column(Modifier.weight(1f)) {
                        Text(option.label, style = CatText.Suggestion)
                        if (option.hint != null) {
                            Text(option.hint, style = CatText.Meta)
                        }
                    }
                    if (option == current) {
                        androidx.compose.material3.Icon(
                            Icons.Filled.Check,
                            contentDescription = null,
                            tint = CatColors.Green,
                            modifier = Modifier.height(18.dp)
                        )
                    }
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))
            }
        }
    }
}
