package com.pinjaminperpus.mobile_android.ui.screens.home

import android.content.Intent
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ModalBottomSheet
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
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeBanner
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeBookSheetContent
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeColors
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeEmptyRow
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeForYouRow
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeGallery
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeGenreMosaic
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeLoadingRow
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeNewArrivals
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomePopularList
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeReaderSearchCard
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeSearchHeader
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeSectionHeader
import com.pinjaminperpus.mobile_android.ui.screens.home.hometheme.HomeText
import com.pinjaminperpus.mobile_android.ui.viewmodel.HomeDiscoverViewModel

/**
 * Beranda — konversi prototipe "PinjamIn Perpus — Home" (393×852 dp).
 *
 * Urutan bagian sama dengan prototipe: header lengket → banner → grid kategori →
 * Pilihan Untukmu → Baru Hadir di Rak → Sedang Banyak Diminati → Jelajahi Buku Lainnya.
 * Navigasi bawah memakai BottomNavBar global aplikasi (prototipe menggambar sendiri).
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun HomeScreen(
    onBookClick: (Int) -> Unit,
    onNotificationClick: () -> Unit,
    onProfileClick: () -> Unit,
    onSearchClick: () -> Unit,
    onSeeAllClick: () -> Unit,
    onCategoryClick: (CategoryResponse) -> Unit,
    onForYouSeeAll: () -> Unit = onSeeAllClick,
    onNewArrivalsSeeAll: () -> Unit = onSeeAllClick,
    onPopularSeeAll: () -> Unit = onSeeAllClick,
    onOpenCollection: () -> Unit,
    onOpenReaderSearch: () -> Unit = {},
    onOpenCategoryGrid: () -> Unit = {},
    viewModel: HomeDiscoverViewModel = viewModel(
        factory = HomeDiscoverViewModel.factory(
            androidx.compose.ui.platform.LocalContext.current.applicationContext as android.app.Application
        )
    )
) {
    val context = LocalContext.current
    val state by viewModel.state.collectAsState()
    val listState = rememberLazyListState()
    var menuBook by remember { mutableStateOf<BookResponse?>(null) }
    var toast by remember { mutableStateOf<String?>(null) }

    val storageBase = remember { ApiConfig.getStorageBaseUrl() }

    fun coverUrl(book: BookResponse): String? = book.cover?.let { cover ->
        when {
            cover.startsWith("http") -> cover
            cover.startsWith("/") -> storageBase + cover.removePrefix("/")
            else -> storageBase + cover
        }
    }

    fun shareBook(book: BookResponse) {
        val intent = Intent(Intent.ACTION_SEND).apply {
            type = "text/plain"
            putExtra(Intent.EXTRA_TEXT, "${book.title} — ${book.author} · PinjamIn Perpus")
        }
        context.startActivity(Intent.createChooser(intent, "Bagikan buku"))
    }

    LaunchedEffect(Unit) {
        // Beranda selalu dibuka dari bagian atas.
        listState.scrollToItem(0)
        viewModel.load()
    }

    LaunchedEffect(state.message) {
        state.message?.let {
            toast = it
            viewModel.clearMessage()
        }
    }

    LaunchedEffect(toast) {
        if (toast != null) {
            kotlinx.coroutines.delay(2400)
            toast = null
        }
    }

    // Muat halaman berikutnya saat galeri hampir habis.
    val shouldLoadMore by remember {
        derivedStateOf {
            val lastVisible = listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0
            val total = listState.layoutInfo.totalItemsCount
            total > 0 && lastVisible >= total - 2
        }
    }
    LaunchedEffect(shouldLoadMore) {
        if (shouldLoadMore) viewModel.loadMoreGallery()
    }

    Box(
        Modifier
            .fillMaxSize()
            .background(HomeColors.Bg)
            .statusBarsPadding()
    ) {
        LazyColumn(
            state = listState,
            modifier = Modifier.fillMaxSize(),
            contentPadding = androidx.compose.foundation.layout.PaddingValues(bottom = 88.dp)
        ) {
            item(key = "header") {
                HomeSearchHeader(
                    onSearchClick = onSearchClick,
                    hasUnread = (state.profile?.unreadNotifications ?: 0) > 0 ||
                        (state.profile?.pendingFollowRequests ?: 0) > 0,
                    avatarUrl = state.profile?.avatarUrl,
                    displayName = state.profile?.displayName,
                    onNotifications = onNotificationClick,
                    onProfile = onProfileClick
                )
            }

            item(key = "banner") {
                HomeBanner(slides = HomeBanners.slides) { destination ->
                    when (destination) {
                        HomeBannerDestination.CATALOG -> onSeeAllClick()
                        HomeBannerDestination.GENRE -> onOpenCategoryGrid()
                        HomeBannerDestination.COLLECTION -> onOpenCollection()
                    }
                }
            }

            item(key = "genre") {
                Column(Modifier.padding(top = 16.dp)) {
                    HomeSectionHeader(
                        title = "Jelajahi Kategori",
                        subtitle = null,
                        onSeeAll = onOpenCategoryGrid
                    )
                    if (state.loading && state.categories.isEmpty()) {
                        HomeLoadingRow("Memuat kategori")
                    } else if (state.categories.isEmpty()) {
                        HomeEmptyRow("Belum ada kategori.")
                    } else {
                        HomeGenreMosaic(
                            categories = state.categories,
                            onCategoryClick = onCategoryClick
                        )
                    }
                }
            }

            item(key = "readers") {
                HomeReaderSearchCard(onClick = onOpenReaderSearch)
            }

            item(key = "foryou-header") {
                Spacer(Modifier.height(28.dp))
                HomeSectionHeader(
                    title = "Pilihan Untukmu",
                    subtitle = "Temukan bacaan yang mungkin kamu sukai.",
                    onSeeAll = onForYouSeeAll
                )
            }
            item(key = "foryou") {
                when {
                    state.loading && state.forYou.isEmpty() -> HomeLoadingRow("Menyiapkan pilihan")
                    state.forYou.isEmpty() -> HomeEmptyRow("Belum ada rekomendasi untukmu.")
                    else -> HomeForYouRow(
                        books = state.forYou,
                        coverUrlOf = { coverUrl(it) },
                        onOpen = { onBookClick(it.id) },
                        onLongPress = { menuBook = it }
                    )
                }
            }

            item(key = "new-header") {
                Spacer(Modifier.height(32.dp))
                HomeSectionHeader(
                    title = "Baru Hadir di Rak",
                    subtitle = "Kenali koleksi terbaru perpustakaan.",
                    onSeeAll = onNewArrivalsSeeAll
                )
            }
            item(key = "new") {
                when {
                    state.loading && state.newArrivals.isEmpty() -> HomeLoadingRow("Memuat koleksi terbaru")
                    state.newArrivals.isEmpty() -> HomeEmptyRow("Belum ada koleksi baru.")
                    else -> HomeNewArrivals(
                        books = state.newArrivals,
                        coverUrlOf = { coverUrl(it) },
                        onOpen = { onBookClick(it.id) },
                        onLongPress = { menuBook = it }
                    )
                }
            }

            item(key = "popular-header") {
                Spacer(Modifier.height(36.dp))
                HomeSectionHeader(
                    title = "Sedang Banyak Diminati",
                    subtitle = "Buku yang sedang menarik perhatian pembaca.",
                    onSeeAll = onPopularSeeAll
                )
            }
            item(key = "popular") {
                when {
                    state.loading && state.popular.isEmpty() -> HomeLoadingRow("Menghitung peminjaman")
                    state.popular.isEmpty() -> HomeEmptyRow("Belum ada data peminjaman.")
                    else -> HomePopularList(
                        books = state.popular,
                        coverUrlOf = { coverUrl(it) },
                        onOpen = { onBookClick(it.id) },
                        onLongPress = { menuBook = it }
                    )
                }
            }

            item(key = "gallery-header") {
                Spacer(Modifier.height(36.dp))
                HomeSectionHeader(
                    title = "Jelajahi Buku Lainnya",
                    subtitle = "Masih banyak cerita untuk ditemukan.",
                    onSeeAll = null
                )
            }
            item(key = "gallery") {
                if (state.gallery.isEmpty()) {
                    if (state.loading) HomeLoadingRow("Memuat buku") else HomeEmptyRow("Katalog masih kosong.")
                } else {
                    HomeGallery(
                        books = state.gallery,
                        coverUrlOf = { coverUrl(it) },
                        onOpen = { onBookClick(it.id) },
                        onLongPress = { menuBook = it }
                    )
                }
            }
            item(key = "gallery-footer") {
                if (state.galleryLoading) {
                    HomeLoadingRow("Memuat buku lainnya")
                } else if (state.galleryPage < state.galleryLastPage) {
                    Box(
                        Modifier
                            .fillMaxWidth()
                            .clickable { viewModel.loadMoreGallery() }
                            .padding(vertical = 24.dp),
                        contentAlignment = Alignment.Center
                    ) {
                        Text("Muat buku lainnya", style = HomeText.Link)
                    }
                } else {
                    Spacer(Modifier.height(24.dp))
                }
            }

            item(key = "error") {
                val error = state.error
                if (error != null && state.categories.isEmpty()) {
                    Column(Modifier.fillMaxWidth().padding(16.dp)) {
                        Text(error, style = HomeText.Empty)
                        Spacer(Modifier.height(8.dp))
                        Text(
                            "Coba lagi",
                            style = HomeText.Link,
                            modifier = Modifier.clickable { viewModel.load() }
                        )
                    }
                }
            }
        }

        // Toast ringan seperti prototipe
        val message = toast
        if (message != null) {
            Box(
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .padding(start = 16.dp, end = 16.dp, bottom = 92.dp)
                    .fillMaxWidth()
                    .background(HomeColors.Title, androidx.compose.foundation.shape.RoundedCornerShape(8.dp))
                    .padding(horizontal = 14.dp, vertical = 12.dp)
            ) {
                Text(
                    message,
                    style = HomeText.Loading.copy(color = HomeColors.White)
                )
            }
        }
    }

    // Menu tekan-lama buku
    val book = menuBook
    if (book != null) {
        ModalBottomSheet(
            onDismissRequest = { menuBook = null },
            containerColor = HomeColors.White
        ) {
            HomeBookSheetContent(
                book = book,
                coverUrl = coverUrl(book),
                onOpen = {
                    menuBook = null
                    onBookClick(book.id)
                },
                onSaveToCollection = {
                    menuBook = null
                    viewModel.saveToCollection(book.id)
                },
                onShare = {
                    menuBook = null
                    shareBook(book)
                }
            )
        }
    }
}
