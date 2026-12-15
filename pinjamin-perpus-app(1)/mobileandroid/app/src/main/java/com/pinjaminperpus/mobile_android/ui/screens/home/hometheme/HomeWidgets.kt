package com.pinjaminperpus.mobile_android.ui.screens.home.hometheme

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.horizontalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.Loop
import androidx.compose.material.icons.filled.Star
import androidx.compose.material.icons.outlined.BookmarkAdd
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.PersonSearch
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.Share
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.RectangleShape
import androidx.compose.ui.graphics.lerp
import androidx.compose.runtime.remember
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import kotlinx.coroutines.launch
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse
import com.pinjaminperpus.mobile_android.ui.screens.home.HomeBannerSlide
import com.pinjaminperpus.mobile_android.ui.screens.home.HomeModels

/** Header lengket: kolom cari 48dp + tombol notifikasi + avatar profil. */
@Composable
fun HomeSearchHeader(
    onSearchClick: () -> Unit,
    hasUnread: Boolean,
    avatarUrl: String?,
    displayName: String?,
    onNotifications: () -> Unit,
    onProfile: () -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .background(HomeColors.White)
            .padding(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        Row(
            modifier = Modifier
                .weight(1f)
                .height(48.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(HomeColors.Bg)
                .border(1.dp, HomeColors.Line, RoundedCornerShape(12.dp))
                .clickable(onClick = onSearchClick)
                .padding(horizontal = 14.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Icon(
                Icons.Outlined.Search,
                contentDescription = null,
                tint = HomeColors.Muted,
                modifier = Modifier.size(20.dp)
            )
            Text(
                "Cari buku, penulis, atau ISBN...",
                style = HomeText.SearchPlaceholder,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
        }

        Box(
            modifier = Modifier
                .size(44.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(HomeColors.White)
                .border(1.dp, HomeColors.Line, RoundedCornerShape(12.dp))
                .clickable(onClick = onNotifications),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Outlined.Notifications,
                contentDescription = "Notifikasi",
                tint = HomeColors.Body,
                modifier = Modifier.size(22.dp)
            )
            if (hasUnread) {
                Box(
                    modifier = Modifier
                        .align(Alignment.TopEnd)
                        .padding(top = 9.dp, end = 10.dp)
                        .size(9.dp)
                        .clip(CircleShape)
                        .background(HomeColors.Green)
                        .border(2.dp, HomeColors.White, CircleShape)
                )
            }
        }

        Box(
            modifier = Modifier
                .size(44.dp)
                .clip(CircleShape)
                .background(HomeColors.GreenTint)
                .clickable(onClick = onProfile),
            contentAlignment = Alignment.Center
        ) {
            if (!avatarUrl.isNullOrBlank()) {
                AsyncImage(
                    model = avatarUrl,
                    contentDescription = "Profil",
                    contentScale = ContentScale.Crop,
                    modifier = Modifier.fillMaxSize()
                )
            } else {
                Text(
                    com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfFormat
                        .initials(displayName),
                    style = HomeText.BookTitle.copy(
                        color = HomeColors.GreenDeep,
                        fontSize = androidx.compose.ui.unit.TextUnit(15f, androidx.compose.ui.unit.TextUnitType.Sp)
                    )
                )
            }
        }
    }
    Box(Modifier.fillMaxWidth().height(1.dp).background(HomeColors.Line))
}

/** Banner 196dp dengan pager + titik indikator. */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun HomeBanner(slides: List<HomeBannerSlide>, onDestination: (com.pinjaminperpus.mobile_android.ui.screens.home.HomeBannerDestination) -> Unit) {
    if (slides.isEmpty()) return
    val pagerState = rememberPagerState(pageCount = { slides.size })
    val scope = androidx.compose.runtime.rememberCoroutineScope()

    Column(Modifier.background(HomeColors.White)) {
        HorizontalPager(
            state = pagerState,
            modifier = Modifier
                .fillMaxWidth()
                .height(196.dp)
        ) { page ->
            val slide = slides[page]
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .clip(RoundedCornerShape(0.dp))
                    .background(Brush.linearGradient(slide.background))
                    .clickable { onDestination(slide.destination) }
            ) {
                Column(
                    modifier = Modifier
                        .fillMaxSize()
                        .padding(16.dp)
                        .width(206.dp),
                    verticalArrangement = Arrangement.Center
                ) {
                    Text(slide.kicker, style = HomeText.Kicker.copy(color = slide.kickerColor))
                    Spacer(Modifier.height(6.dp))
                    Text(slide.title, style = HomeText.BannerTitle, maxLines = 2)
                    Spacer(Modifier.height(6.dp))
                    Text(slide.subtitle, style = HomeText.BannerSub.copy(color = slide.subtitleColor), maxLines = 2)
                    Spacer(Modifier.height(10.dp))
                    Row(
                        modifier = Modifier
                            .height(36.dp)
                            .clip(RoundedCornerShape(8.dp))
                            .background(HomeColors.White)
                            .clickable { onDestination(slide.destination) }
                            .padding(horizontal = 14.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Text(slide.cta, style = HomeText.Cta)
                        Spacer(Modifier.width(6.dp))
                        Icon(
                            Icons.AutoMirrored.Filled.KeyboardArrowRight,
                            contentDescription = null,
                            tint = HomeColors.GreenDeep,
                            modifier = Modifier.size(16.dp)
                        )
                    }
                }
            }
        }

        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(top = 6.dp, bottom = 6.dp),
            horizontalArrangement = Arrangement.Center
        ) {
            slides.indices.forEach { index ->
                val active = index == pagerState.currentPage
                Box(
                    modifier = Modifier
                        .padding(horizontal = 2.dp)
                        .height(28.dp)
                        .width(34.dp)
                        .clickable {
                            scope.launch { pagerState.animateScrollToPage(index) }
                        },
                    contentAlignment = Alignment.Center
                ) {
                    Box(
                        Modifier
                            .height(3.dp)
                            .width(if (active) 24.dp else 12.dp)
                            .clip(RoundedCornerShape(2.dp))
                            .background(if (active) HomeColors.Green else Color(0xFFC9CEC9))
                    )
                }
            }
        }
    }
}

/** Judul bagian + subjudul + tautan "Lihat semua". */
@Composable
fun HomeSectionHeader(
    title: String,
    subtitle: String?,
    onSeeAll: (() -> Unit)? = null,
    linkLabel: String = "Lihat semua"
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 16.dp, end = 16.dp, bottom = 12.dp),
        verticalAlignment = Alignment.Bottom
    ) {
        Column(Modifier.weight(1f)) {
            Text(title, style = HomeText.SectionTitle)
            if (subtitle != null) {
                Spacer(Modifier.height(2.dp))
                Text(subtitle, style = HomeText.SectionSub)
            }
        }
        if (onSeeAll != null) {
            Text(
                linkLabel,
                style = HomeText.Link,
                modifier = Modifier
                    .clickable(onClick = onSeeAll)
                    .padding(start = 12.dp, top = 12.dp, bottom = 2.dp)
            )
        }
    }
}

/**
 * Pintasan "Cari Pembaca" — terbuka untuk semua tingkat akun (tamu maupun anggota).
 * Satu kartu ramping agar tidak menambah bagian baru di Beranda.
 */
@Composable
fun HomeReaderSearchCard(onClick: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 16.dp, end = 16.dp, top = 20.dp)
            .clip(RoundedCornerShape(14.dp))
            .background(HomeColors.GreenTint)
            .border(1.dp, HomeColors.Line, RoundedCornerShape(14.dp))
            .clickable(onClick = onClick)
            .padding(horizontal = 14.dp, vertical = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Box(
            modifier = Modifier
                .size(40.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(HomeColors.White),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Outlined.PersonSearch,
                contentDescription = null,
                tint = HomeColors.GreenDeep,
                modifier = Modifier.size(20.dp)
            )
        }

        Column(Modifier.weight(1f)) {
            Text(
                "Cari Pembaca",
                style = HomeText.SectionSub.copy(
                    fontWeight = androidx.compose.ui.text.font.FontWeight.Bold,
                    color = HomeColors.GreenDeep
                )
            )
            Text(
                "Temukan pembaca lain lewat nama atau username.",
                style = HomeText.SectionSub,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis
            )
        }

        Icon(
            Icons.AutoMirrored.Filled.KeyboardArrowRight,
            contentDescription = null,
            tint = HomeColors.GreenDeep,
            modifier = Modifier.size(20.dp)
        )
    }
}

/**
 * Mosaik kategori: kanvas dua baris ramping (76dp) dengan kolom 88dp dan
 * jarak 6dp, mengalir mendatar. Ubin pertama besar (2×2), sisanya pita lebar
 * (2×1), pita tegak (1×2), dan ubin kecil (1×1) yang disusun first-fit
 * sehingga tidak menyisakan lubang.
 *
 * Sudut ubin lurus tanpa radius dan grafisnya sengaja minimal: satu warna
 * kategori + satu bentuk geometris senada.
 *
 * Gambar berasal dari `cover_url` (diunggah staf di web-staff). Bila kosong,
 * dipakai warna kategori beserta satu aksen geometris yang deterministik.
 */
@Composable
fun HomeGenreMosaic(
    categories: List<CategoryResponse>,
    onCategoryClick: (CategoryResponse) -> Unit
) {
    if (categories.isEmpty()) return
    val gap = 6.dp
    val columnWidth = 88.dp
    val rowHeight = 76.dp
    val cells = remember(categories) { mosaicCells(categories.size) }
    val columns = cells.maxOf { it.column + it.columnSpan }
    val scroll = rememberScrollState()

    Box(
        modifier = Modifier
            .fillMaxWidth()
            .horizontalScroll(scroll)
            .padding(horizontal = 16.dp)
    ) {
        Box(
            modifier = Modifier
                .width(columnWidth * columns + gap * (columns - 1))
                .height(rowHeight * MOSAIC_ROWS + gap * (MOSAIC_ROWS - 1))
        ) {
            cells.forEachIndexed { index, cell ->
                val category = categories[index]
                GenreTile(
                    category = category,
                    big = cell.columnSpan == 2 && cell.rowSpan == 2,
                    onClick = { onCategoryClick(category) },
                    modifier = Modifier
                        .offset(
                            x = (columnWidth + gap) * cell.column,
                            y = (rowHeight + gap) * cell.row
                        )
                        .width(columnWidth * cell.columnSpan + gap * (cell.columnSpan - 1))
                        .height(rowHeight * cell.rowSpan + gap * (cell.rowSpan - 1))
                )
            }
        }
    }
}

private const val MOSAIC_ROWS = 2

private data class MosaicCell(
    val column: Int,
    val row: Int,
    val columnSpan: Int,
    val rowSpan: Int
)

/**
 * Pola ubin prototipe: satu blok 2×2, lalu berulang [2×1, 1×1, 1×1, 1×2, 2×1, 1×1].
 * Penempatan memakai first-fit kolom demi kolom pada dua baris.
 */
private fun mosaicCells(count: Int): List<MosaicCell> {
    val taken = Array(MOSAIC_ROWS) { mutableListOf<Boolean>() }
    fun free(column: Int, row: Int): Boolean {
        val list = taken[row]
        return column >= list.size || !list[column]
    }
    fun occupy(column: Int, row: Int, columnSpan: Int) {
        val list = taken[row]
        while (list.size < column + columnSpan) list.add(false)
        for (c in column until column + columnSpan) list[c] = true
    }

    val cells = ArrayList<MosaicCell>(count)
    for (index in 0 until count) {
        val (columnSpan, rowSpan) = if (index == 0) 2 to 2 else when ((index - 1) % 6) {
            0 -> 2 to 1
            3 -> 1 to 2
            4 -> 2 to 1
            else -> 1 to 1
        }
        var placed: MosaicCell? = null
        var column = 0
        while (placed == null) {
            for (row in 0..(MOSAIC_ROWS - rowSpan)) {
                val fits = (0 until columnSpan).all { offset ->
                    (row until row + rowSpan).all { r -> free(column + offset, r) }
                }
                if (fits) {
                    placed = MosaicCell(column, row, columnSpan, rowSpan)
                    break
                }
            }
            column++
        }
        val cell = placed!!
        for (r in cell.row until cell.row + cell.rowSpan) occupy(cell.column, r, cell.columnSpan)
        cells.add(cell)
    }
    return cells
}

@Composable
private fun GenreTile(
    category: CategoryResponse,
    big: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Box(
        modifier = modifier
            .clip(RectangleShape)
            .clickable(onClick = onClick)
    ) {
        if (!category.coverUrl.isNullOrBlank()) {
            AsyncImage(
                model = category.coverUrl,
                contentDescription = category.name,
                contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize()
            )
        } else {
            CategoryArt(category = category, modifier = Modifier.fillMaxSize())
        }
        // Scrim tipis agar label putih tetap terbaca di semua warna kategori.
        Box(
            Modifier
                .fillMaxSize()
                .background(
                    Brush.verticalGradient(
                        0f to Color.Transparent,
                        0.45f to Color.Black.copy(alpha = 0.10f),
                        1f to Color.Black.copy(alpha = 0.66f)
                    )
                )
        )
        Text(
            category.name,
            style = if (big) HomeText.TileLabelBig else HomeText.TileLabel,
            maxLines = 2,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier
                .align(Alignment.BottomStart)
                .padding(
                    start = if (big) 11.dp else 8.dp,
                    end = 6.dp,
                    bottom = if (big) 10.dp else 6.dp
                )
        )
    }
}

/**
 * Aksen grafis minimal untuk ubin kategori (dipakai hanya bila staf belum
 * mengunggah `cover_url`): latar satu warna kategori yang digelapkan, plus satu
 * lingkaran nada senada di sudut kanan bawah. Ukurannya bergeser sedikit per
 * kategori (deterministik dari id + nama) agar rak tidak monoton, tetapi tetap
 * tenang dan rapi.
 */
@Composable
private fun CategoryArt(category: CategoryResponse, modifier: Modifier = Modifier) {
    val base = HomeModels.categoryColor(category)
    val seed = remember(category.id, category.name) {
        (category.name + category.id).hashCode() and 0x7FFFFFFF
    }
    val background = remember(base) { lerp(base, Color(0xFF0E1412), 0.72f) }
    val shape = remember(base) { lerp(base, Color(0xFFFFFFFF), 0.34f) }
    val ratio = 0.30f + (seed % 4) * 0.05f

    Canvas(modifier) {
        drawRect(background)
        drawCircle(
            color = shape,
            radius = minOf(size.width, size.height) * ratio,
            center = Offset(size.width * 0.96f, size.height * 0.20f)
        )
    }
}

/**
 * Sampul 2:3: memakai gambar backend bila ada, selain itu sampul generatif
 * (gradasi palet + judul serif + penulis kapital) seperti `.cv` prototipe.
 */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun HomeBookCover(
    book: BookResponse,
    coverUrl: String?,
    width: Dp? = null,
    onOpen: () -> Unit,
    onLongPress: () -> Unit,
    modifier: Modifier = Modifier
) {
    val base = if (width != null) modifier.width(width) else modifier
    Box(
        modifier = base
            .aspectRatio(2f / 3f)
            .clip(RoundedCornerShape(6.dp))
            .combinedClickable(onClick = onOpen, onLongClick = onLongPress)
    ) {
        if (!coverUrl.isNullOrBlank()) {
            AsyncImage(
                model = coverUrl,
                contentDescription = book.title,
                contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize()
            )
        } else {
            val palette = coverPalette(book.title)
            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .background(Brush.linearGradient(palette))
                    .padding(horizontal = 9.dp, vertical = 12.dp),
                verticalArrangement = Arrangement.SpaceBetween
            ) {
                Text(
                    book.author.uppercase(),
                    style = HomeText.CoverAuthor.copy(color = HomeColors.CoverInk),
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    book.title,
                    style = HomeText.CoverTitle,
                    maxLines = 3,
                    overflow = TextOverflow.Ellipsis
                )
            }
        }
    }
}

private fun coverPalette(seed: String): List<Color> {
    val options = listOf(
        listOf(Color(0xFF1D2F4E), Color(0xFF2B4570)),
        listOf(Color(0xFF141516), Color(0xFF3A3D40)),
        listOf(Color(0xFFB0623F), Color(0xFFE0A176)),
        listOf(Color(0xFF0F0B2E), Color(0xFF3B2E86)),
        listOf(Color(0xFF12251B), Color(0xFF3E7D5B)),
        listOf(Color(0xFF0E7C86), Color(0xFF1AB0A0)),
        listOf(Color(0xFF2B3A55), Color(0xFF4F6B8A)),
        listOf(Color(0xFF6B3F5E), Color(0xFF9A5B7B)),
        listOf(Color(0xFF8A6A1F), Color(0xFFC79A3A))
    )
    var hash = 0
    for (c in seed) hash = (hash * 31 + c.code) and 0x7FFFFFFF
    return options[hash % options.size]
}

/**
 * Baris "Pilihan Untukmu": lebar sampul bervariasi (172 → 128 → 152 → 132 →
 * 160 → 124, berulang) dengan rasio tetap 2:3, sehingga tinggi cover ikut
 * beragam tetapi tetap rata atas.
 */
@Composable
fun HomeForYouRow(
    books: List<BookResponse>,
    coverUrlOf: (BookResponse) -> String?,
    onOpen: (BookResponse) -> Unit,
    onLongPress: (BookResponse) -> Unit
) {
    val widths = listOf(172.dp, 128.dp, 152.dp, 132.dp, 160.dp, 124.dp)
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .horizontalScroll(rememberScrollState())
            .padding(start = 16.dp, end = 16.dp, bottom = 4.dp),
        horizontalArrangement = Arrangement.spacedBy(14.dp),
        verticalAlignment = Alignment.Top
    ) {
        books.forEachIndexed { index, book ->
            val featured = index == 0
            Column(Modifier.width(widths[index % widths.size])) {
                HomeBookCover(
                    book = book,
                    coverUrl = coverUrlOf(book),
                    onOpen = { onOpen(book) },
                    onLongPress = { onLongPress(book) },
                    modifier = Modifier.fillMaxWidth()
                )
                Spacer(Modifier.height(10.dp))
                Text(
                    book.title,
                    style = HomeText.BookTitle,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    book.author,
                    style = HomeText.BookAuthor,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                if (featured) {
                    Spacer(Modifier.height(6.dp))
                    BookTag(book.category?.name ?: "Rekomendasi")
                }
            }
        }
    }
}

@Composable
fun BookTag(text: String) {
    Box(
        modifier = Modifier
            .clip(RoundedCornerShape(4.dp))
            .background(HomeColors.TagBg)
            .padding(horizontal = 7.dp, vertical = 2.dp)
    ) {
        Text(text, style = HomeText.Tag)
    }
}

/** "Baru Hadir di Rak": dua kolom dengan kolom kanan turun 44dp. */
@Composable
fun HomeNewArrivals(
    books: List<BookResponse>,
    coverUrlOf: (BookResponse) -> String?,
    onOpen: (BookResponse) -> Unit,
    onLongPress: (BookResponse) -> Unit
) {
    val left = books.filterIndexed { index, _ -> index % 2 == 0 }
    val right = books.filterIndexed { index, _ -> index % 2 == 1 }

    Row(
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp),
        horizontalArrangement = Arrangement.spacedBy(14.dp),
        verticalAlignment = Alignment.Top
    ) {
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(22.dp)) {
            left.forEach { book ->
                Column {
                    HomeBookCover(
                        book = book,
                        coverUrl = coverUrlOf(book),
                        onOpen = { onOpen(book) },
                        onLongPress = { onLongPress(book) },
                        modifier = Modifier.fillMaxWidth()
                    )
                    Spacer(Modifier.height(10.dp))
                    Text(book.title, style = HomeText.BookTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    Text(book.author, style = HomeText.BookAuthor, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Spacer(Modifier.height(6.dp))
                    BookTag("Baru")
                }
            }
        }
        Column(
            Modifier.weight(1f).padding(top = 44.dp),
            verticalArrangement = Arrangement.spacedBy(22.dp)
        ) {
            right.forEach { book ->
                Column {
                    HomeBookCover(
                        book = book,
                        coverUrl = coverUrlOf(book),
                        onOpen = { onOpen(book) },
                        onLongPress = { onLongPress(book) },
                        modifier = Modifier.fillMaxWidth()
                    )
                    Spacer(Modifier.height(10.dp))
                    Text(book.title, style = HomeText.BookTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    Text(book.author, style = HomeText.BookAuthor, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Spacer(Modifier.height(6.dp))
                    BookTag("Baru")
                }
            }
        }
    }
}

/** "Sedang Banyak Diminati": peringkat serif + sampul 62dp + jumlah pinjam bulan ini. */
@Composable
fun HomePopularList(
    books: List<BookResponse>,
    coverUrlOf: (BookResponse) -> String?,
    onOpen: (BookResponse) -> Unit,
    onLongPress: (BookResponse) -> Unit
) {
    Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp)) {
        books.forEachIndexed { index, book ->
            Column {
                Box(Modifier.fillMaxWidth().height(1.dp).background(if (index == 0) Color.Transparent else HomeColors.Line))
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clickable { onOpen(book) }
                        .padding(vertical = 14.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    Text(HomeModels.rankLabel(index), style = HomeText.Rank, modifier = Modifier.width(40.dp))
                    HomeBookCover(
                        book = book,
                        coverUrl = coverUrlOf(book),
                        width = 62.dp,
                        onOpen = { onOpen(book) },
                        onLongPress = { onLongPress(book) }
                    )
                    Column(Modifier.weight(1f)) {
                        Text(book.title, style = HomeText.RowTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
                        Spacer(Modifier.height(2.dp))
                        Text(book.author, style = HomeText.RowAuthor, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Spacer(Modifier.height(8.dp))
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(
                                Icons.Filled.Loop,
                                contentDescription = null,
                                tint = HomeColors.Green,
                                modifier = Modifier.size(13.dp)
                            )
                            Spacer(Modifier.width(6.dp))
                            Text(
                                HomeModels.borrowCountLabel(book.borrowingsThisMonth),
                                style = HomeText.RowCount
                            )
                        }
                    }
                }
            }
        }
    }
}

/** "Jelajahi Buku Lainnya": dua kolom (1.08 : 1) dengan kolom kanan turun 48dp. */
@Composable
fun HomeGallery(
    books: List<BookResponse>,
    coverUrlOf: (BookResponse) -> String?,
    onOpen: (BookResponse) -> Unit,
    onLongPress: (BookResponse) -> Unit
) {
    // Kolom kiri 6 item, kanan 6 item agar tinggi seimbang; sisa muat berikutnya.
    val half = (books.size + 1) / 2
    val left = books.take(half)
    val right = books.drop(half)

    Row(
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        verticalAlignment = Alignment.Top
    ) {
        Column(Modifier.weight(1.08f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            left.forEach { book ->
                HomeBookCover(
                    book = book,
                    coverUrl = coverUrlOf(book),
                    onOpen = { onOpen(book) },
                    onLongPress = { onLongPress(book) },
                    modifier = Modifier.fillMaxWidth()
                )
            }
        }
        Column(
            Modifier.weight(1f).padding(top = 48.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            right.forEach { book ->
                HomeBookCover(
                    book = book,
                    coverUrl = coverUrlOf(book),
                    onOpen = { onOpen(book) },
                    onLongPress = { onLongPress(book) },
                    modifier = Modifier.fillMaxWidth()
                )
            }
        }
    }
}

@Composable
fun HomeLoadingRow(text: String) {
    Row(
        modifier = Modifier.fillMaxWidth().padding(vertical = 28.dp),
        horizontalArrangement = Arrangement.Center,
        verticalAlignment = Alignment.CenterVertically
    ) {
        androidx.compose.material3.CircularProgressIndicator(
            color = HomeColors.Green,
            strokeWidth = 2.dp,
            modifier = Modifier.size(16.dp)
        )
        Spacer(Modifier.width(10.dp))
        Text(text, style = HomeText.Loading)
    }
}

@Composable
fun HomeEmptyRow(text: String) {
    Text(
        text,
        style = HomeText.Empty,
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 20.dp)
    )
}

@Composable
fun HomeRatingStars(rating: Float) {
    if (rating <= 0f) return
    Row(verticalAlignment = Alignment.CenterVertically) {
        Icon(
            Icons.Filled.Star,
            contentDescription = null,
            tint = Color(0xFF8A6A1F),
            modifier = Modifier.size(12.dp)
        )
        Spacer(Modifier.width(4.dp))
        Text(
            String.format("%.1f", rating).replace('.', ','),
            style = HomeText.BookAuthor.copy(color = Color(0xFF8A6A1F), fontWeight = androidx.compose.ui.text.font.FontWeight.Bold)
        )
    }
}

/** Aksi cepat pada menu tekan-lama buku (semua endpoint nyata). */
@Composable
fun HomeBookSheetContent(
    book: BookResponse,
    coverUrl: String?,
    onOpen: () -> Unit,
    onSaveToCollection: () -> Unit,
    onShare: () -> Unit
) {
    Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 24.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            HomeBookCover(
                book = book,
                coverUrl = coverUrl,
                width = 44.dp,
                onOpen = onOpen,
                onLongPress = {}
            )
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(book.title, style = HomeText.SheetTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(book.author, style = HomeText.BookAuthor, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        Spacer(Modifier.height(8.dp))
        Box(Modifier.fillMaxWidth().height(1.dp).background(HomeColors.Line))
        Spacer(Modifier.height(6.dp))
        SheetAction(Icons.Outlined.BookmarkAdd, "Simpan ke Buku Saya", onSaveToCollection)
        SheetAction(Icons.Outlined.Share, "Bagikan Buku", onShare)
    }
}

@Composable
private fun SheetAction(icon: androidx.compose.ui.graphics.vector.ImageVector, label: String, onClick: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .height(52.dp)
            .clickable(onClick = onClick),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        Icon(icon, contentDescription = null, tint = HomeColors.Green, modifier = Modifier.size(22.dp))
        Text(label, style = HomeText.SheetAction)
    }
}
