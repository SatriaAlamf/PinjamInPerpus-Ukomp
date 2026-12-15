package com.pinjaminperpus.mobile_android.ui.screens.detail

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.expandVertically
import androidx.compose.animation.shrinkVertically
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.outlined.FavoriteBorder
import androidx.compose.material.icons.outlined.KeyboardArrowDown
import androidx.compose.material.icons.outlined.KeyboardArrowRight
import androidx.compose.material.icons.outlined.LocationOn
import androidx.compose.material.icons.outlined.MenuBook
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.*
import kotlin.math.roundToInt

// ====================================================================================
// HERO
// ====================================================================================

@Composable
fun HeroSection(
    book: BookResponse,
    coverUrl: String?,
    averageRating: Float,
    ratingsCount: Int,
    hasRatings: Boolean,
    onAuthorClick: () -> Unit
) {
    Row(
        Modifier
            .fillMaxWidth()
            .padding(start = 20.dp, end = 20.dp, top = 24.dp),
        horizontalArrangement = Arrangement.spacedBy(18.dp)
    ) {
        DetailCover(
            book = book,
            coverUrl = coverUrl
        )

        Column(Modifier.weight(1f).padding(top = 2.dp)) {
            Text(
                text = (book.category?.name ?: "Katalog").uppercase(),
                style = DetailText.Kicker,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
            Spacer(Modifier.height(8.dp))
            Text(
                text = book.title,
                style = DetailText.HeroTitle,
                maxLines = 4,
                overflow = TextOverflow.Ellipsis
            )
            Spacer(Modifier.height(6.dp))
            Row(
                Modifier
                    .clip(RoundedCornerShape(6.dp))
                    .clickable(onClick = onAuthorClick)
                    .padding(vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(
                    text = book.author,
                    fontSize = 14.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = DetailColors.Ink,
                    fontFamily = ManropeFamily,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f, fill = false)
                )
                Icon(
                    imageVector = Icons.Outlined.KeyboardArrowRight,
                    contentDescription = null,
                    tint = DetailColors.Muted,
                    modifier = Modifier.size(16.dp)
                )
            }

            if (hasRatings) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(7.dp),
                    modifier = Modifier.padding(vertical = 2.dp)
                ) {
                    Text(
                        text = formatOneDecimal(averageRating.toDouble()),
                        fontSize = 15.sp,
                        fontWeight = FontWeight.ExtraBold,
                        color = DetailColors.Ink,
                        fontFamily = ManropeFamily
                    )
                    DetailStarRow(value = averageRating, size = 14.dp)
                }
                Text(
                    text = ratingsCountLabel(ratingsCount),
                    fontSize = 12.5.sp,
                    color = DetailColors.Muted,
                    fontFamily = ManropeFamily
                )
            } else {
                Text(
                    text = "Belum ada rating",
                    fontSize = 12.5.sp,
                    color = DetailColors.Muted,
                    fontFamily = ManropeFamily,
                    modifier = Modifier.padding(vertical = 6.dp)
                )
            }

            Spacer(Modifier.height(10.dp))
            Column(
                Modifier
                    .fillMaxWidth()
                    .padding(top = 12.dp)
            ) {
                Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
                Spacer(Modifier.height(12.dp))
                val metaLine = buildList {
                    book.publishYear?.let { add(it.toString()) }
                    book.pages?.takeIf { it > 0 }?.let { add("$it halaman") }
                    book.language?.takeIf { it.isNotBlank() }?.let { add(it) }
                }.joinToString(" · ")
                if (metaLine.isNotEmpty()) {
                    Text(metaLine, style = DetailText.Meta)
                }
                book.publisher?.takeIf { it.isNotBlank() }?.let {
                    Text(it, style = DetailText.Meta)
                }
            }
        }
    }
}

// ====================================================================================
// AKSI PERSONAL: RATING + BUKU SAYA
// ====================================================================================

/** Label status bacaan backend → teks manusia. */
fun collectionStatusLabel(status: String?): String = when (status) {
    "want_to_read" -> "Ingin Dibaca"
    "currently_reading" -> "Sedang Dibaca"
    "read" -> "Selesai Dibaca"
    "paused" -> "Dijeda"
    "did_not_finish" -> "Tidak Selesai"
    else -> ""
}

/** Daftar status yang bisa dipilih (mengikuti kode backend). */
val COLLECTION_STATUSES = listOf(
    "want_to_read" to "Ingin Dibaca",
    "currently_reading" to "Sedang Dibaca",
    "read" to "Selesai Dibaca",
    "paused" to "Dijeda",
    "did_not_finish" to "Tidak Selesai"
)

@Composable
fun PersonalActions(
    myRating: Double,
    inCollection: Boolean,
    collectionFavorite: Boolean,
    collectionStatus: String?,
    onRate: () -> Unit,
    onCollection: () -> Unit
) {
    Row(
        Modifier
            .fillMaxWidth()
            .padding(start = 20.dp, end = 20.dp, top = 22.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        // --- Rating ---
        Row(
            Modifier
                .weight(1f)
                .height(54.dp)
                .clip(RoundedCornerShape(10.dp))
                .background(if (myRating > 0) DetailColors.Surface else Color.Transparent)
                .border(1.dp, DetailColors.Control, RoundedCornerShape(10.dp))
                .clickable(onClick = onRate)
                .padding(horizontal = 12.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            if (myRating > 0) {
                DetailStarSolid(size = 22.dp)
            } else {
                DetailStar(
                    fraction = 0f,
                    size = 22.dp,
                    emptyColor = Color.Transparent,
                    strokeColor = DetailColors.Muted
                )
            }
            Column {
                Text(
                    text = if (myRating > 0) "Ratingmu" else "Rating",
                    fontSize = 11.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = DetailColors.Muted,
                    fontFamily = ManropeFamily,
                    lineHeight = 14.sp
                )
                Text(
                    text = if (myRating > 0) "${formatOneDecimal(myRating)} · Ubah" else "Beri Rating",
                    fontSize = 13.5.sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = DetailColors.Ink,
                    fontFamily = ManropeFamily,
                    lineHeight = 18.sp,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }
        }

        // --- Buku Saya ---
        Row(
            Modifier
                .weight(1f)
                .height(54.dp)
                .clip(RoundedCornerShape(10.dp))
                .background(if (inCollection) DetailColors.GreenSoft else Color.Transparent)
                .border(
                    1.dp,
                    if (inCollection) DetailColors.GreenBorder else DetailColors.Control,
                    RoundedCornerShape(10.dp)
                )
                .clickable(onClick = onCollection)
                .padding(horizontal = 12.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            if (inCollection) {
                Icon(
                    imageVector = Icons.Outlined.MenuBook,
                    contentDescription = null,
                    tint = DetailColors.GreenDeep,
                    modifier = Modifier.size(22.dp)
                )
            } else {
                Icon(
                    imageVector = Icons.Outlined.MenuBook,
                    contentDescription = null,
                    tint = DetailColors.Muted,
                    modifier = Modifier.size(22.dp)
                )
            }
            Column(Modifier.weight(1f, fill = false)) {
                Text(
                    text = "Buku Saya",
                    fontSize = 11.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = DetailColors.Muted,
                    fontFamily = ManropeFamily,
                    lineHeight = 14.sp
                )
                Text(
                    text = if (inCollection) collectionStatusLabel(collectionStatus) else "Tambah",
                    fontSize = 13.5.sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = DetailColors.Ink,
                    fontFamily = ManropeFamily,
                    lineHeight = 18.sp,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }
            if (inCollection && collectionFavorite) {
                Icon(
                    imageVector = Icons.Filled.Favorite,
                    contentDescription = "Favorit",
                    tint = DetailColors.Green,
                    modifier = Modifier.size(16.dp)
                )
            }
        }
    }
}

// ====================================================================================
// KETERSEDIAAN
// ====================================================================================

@Composable
fun AvailabilitySection(
    book: BookResponse,
    availability: com.pinjaminperpus.mobile_android.data.remote.response.CopyAvailability?,
    onOpenDetail: () -> Unit
) {
    val available = book.availableStock
    val total = book.stock
    val isAvailable = available > 0
    val racks = availability?.byLocation.orEmpty()

    Column(Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, top = 30.dp)) {
        Text("Ketersediaan", style = DetailText.SectionTitle)
        Spacer(Modifier.height(12.dp))

        Column(
            Modifier
                .fillMaxWidth()
                .clickable(onClick = onOpenDetail)
        ) {
            Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
            Row(
                Modifier
                    .fillMaxWidth()
                    .padding(vertical = 16.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(14.dp)
            ) {
                Row(verticalAlignment = Alignment.Bottom) {
                    Text(
                        text = available.toString(),
                        style = DetailText.BigNumber,
                        color = if (isAvailable) DetailColors.Green else DetailColors.MutedDeep
                    )
                    Spacer(Modifier.width(6.dp))
                    Text(
                        text = "/ $total",
                        fontSize = 13.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = DetailColors.Muted,
                        fontFamily = ManropeFamily,
                        modifier = Modifier.padding(bottom = 4.dp)
                    )
                }
                Column(Modifier.weight(1f)) {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(6.dp)
                    ) {
                        Box(
                            Modifier
                                .size(7.dp)
                                .background(
                                    if (isAvailable) DetailColors.Green else DetailColors.Warn,
                                    CircleShape
                                )
                        )
                        Text(
                            text = if (isAvailable) "Tersedia" else "Stok habis",
                            fontSize = 12.sp,
                            fontWeight = FontWeight.Bold,
                            color = if (isAvailable) DetailColors.GreenDeep else DetailColors.WarnText,
                            fontFamily = ManropeFamily
                        )
                    }
                    Spacer(Modifier.height(4.dp))
                    Text(
                        text = if (isAvailable) {
                            buildString {
                                append("${book.copiesAvailable} dari ${book.copiesTotal} eksemplar siap dipinjam")
                                if (book.copiesOnLoan != null && book.copiesOnLoan > 0) {
                                    append(" · ${book.copiesOnLoan} sedang dipinjam")
                                }
                            }
                        } else {
                            "Belum ada stok tersedia saat ini."
                        },
                        style = DetailText.LabelSmall.copy(
                            color = DetailColors.InkSoft,
                            lineHeight = 18.sp
                        )
                    )
                }
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = "Detail",
                        fontSize = 13.sp,
                        fontWeight = FontWeight.Bold,
                        color = DetailColors.GreenDeep,
                        fontFamily = ManropeFamily
                    )
                    Icon(
                        imageVector = Icons.Outlined.KeyboardArrowRight,
                        contentDescription = null,
                        tint = DetailColors.GreenDeep,
                        modifier = Modifier.size(16.dp)
                    )
                }
            }

            // Lokasi rak tiap kelompok eksemplar (maks. 2 baris ringkas).
            if (racks.isNotEmpty()) {
                Column(Modifier.padding(bottom = 14.dp)) {
                    racks.take(2).forEach { rack ->
                        Row(
                            Modifier.fillMaxWidth().padding(vertical = 5.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Icon(
                                imageVector = Icons.Outlined.LocationOn,
                                contentDescription = null,
                                tint = DetailColors.Green,
                                modifier = Modifier.size(16.dp)
                            )
                            Text(
                                text = rack.rackLabel,
                                fontSize = 13.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = DetailColors.Ink,
                                fontFamily = ManropeFamily,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                                modifier = Modifier.weight(1f)
                            )
                            Text(
                                text = buildString {
                                    append("${rack.available} tersedia")
                                    if (rack.total > rack.available) append(" · ${rack.total} unit")
                                },
                                fontSize = 12.5.sp,
                                fontWeight = FontWeight.Bold,
                                color = if (rack.available > 0) DetailColors.GreenDeep else DetailColors.Muted,
                                fontFamily = ManropeFamily
                            )
                        }
                    }
                    if (racks.size > 2) {
                        Text(
                            text = "+${racks.size - 2} rak lainnya",
                            fontSize = 12.sp,
                            color = DetailColors.Muted,
                            fontFamily = ManropeFamily,
                            modifier = Modifier.padding(start = 24.dp, top = 2.dp)
                        )
                    }
                }
            }
            Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
        }
    }
}

// ====================================================================================
// INFORMASI BUKU (grid 2 kolom)
// ====================================================================================

@Composable
fun BibliographySection(
    book: BookResponse,
    expanded: Boolean,
    onToggle: () -> Unit
) {
    val rows = buildList {
        book.isbn?.takeIf { it.isNotBlank() }?.let { add("ISBN" to it) }
        book.publisher?.takeIf { it.isNotBlank() }?.let { add("Penerbit" to it) }
        book.language?.takeIf { it.isNotBlank() }?.let { add("Bahasa" to it) }
        book.publishYear?.let { add("Tahun Terbit" to it.toString()) }
        book.pages?.takeIf { it > 0 }?.let { add("Jumlah Halaman" to "$it halaman") }
        book.category?.name?.takeIf { it.isNotBlank() }?.let { add("Kategori" to it) }
        add("Penulis" to book.author)
        if (book.copiesTotal > 0) {
            add("Eksemplar" to "${book.copiesTotal} unit")
        }
        add("Total Dipinjam" to "${book.totalBorrowed} kali")
    }
    val visible = if (expanded) rows else rows.take(4)
    val chevron by animateFloatAsState(
        targetValue = if (expanded) 180f else 0f,
        animationSpec = tween(250),
        label = "bibChevron"
    )

    Column(Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, top = 30.dp)) {
        Text("Informasi Buku", style = DetailText.SectionTitle)
        Spacer(Modifier.height(4.dp))

        visible.chunked(2).forEach { pair ->
            Row(Modifier.fillMaxWidth()) {
                pair.forEachIndexed { index, (label, value) ->
                    Column(
                        Modifier
                            .weight(1f)
                            .padding(end = if (index == 0) 20.dp else 0.dp)
                    ) {
                        Box(Modifier.fillMaxWidth().height(1.dp).background(Color.Transparent))
                        Column(Modifier.fillMaxWidth().padding(vertical = 13.dp)) {
                            Text(
                                text = label,
                                fontSize = 11.sp,
                                fontWeight = FontWeight.SemiBold,
                                letterSpacing = 0.04.em,
                                color = DetailColors.Muted,
                                fontFamily = ManropeFamily
                            )
                            Spacer(Modifier.height(3.dp))
                            Text(
                                text = value,
                                fontSize = 13.5.sp,
                                fontWeight = FontWeight.Bold,
                                lineHeight = 18.sp,
                                color = DetailColors.Ink,
                                fontFamily = ManropeFamily
                            )
                        }
                        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
                    }
                }
                if (pair.size == 1) {
                    Spacer(Modifier.weight(1f))
                }
            }
        }

        if (rows.size > 4) {
            Row(
                Modifier
                    .height(44.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable(onClick = onToggle),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(4.dp)
            ) {
                Text(
                    text = if (expanded) "Tampilkan lebih sedikit" else "Lihat Semua Informasi",
                    fontSize = 14.sp,
                    fontWeight = FontWeight.Bold,
                    color = DetailColors.GreenDeep,
                    fontFamily = ManropeFamily
                )
                Icon(
                    imageVector = Icons.Outlined.KeyboardArrowDown,
                    contentDescription = null,
                    tint = DetailColors.GreenDeep,
                    modifier = Modifier.size(16.dp).rotate(chevron)
                )
            }
        }
    }
}

// ====================================================================================
// TAB STICKY
// ====================================================================================

@Composable
fun TabStrip(
    selectedTab: Int,
    commentCount: Int,
    commentsLoading: Boolean,
    onSelect: (Int) -> Unit
) {
    val shift by animateFloatAsState(
        targetValue = if (selectedTab == 1) 1f else 0f,
        animationSpec = tween(280),
        label = "tabShift"
    )
    Column(Modifier.fillMaxWidth().background(DetailColors.Paper)) {
        BoxWithConstraints(Modifier.fillMaxWidth().height(49.dp).padding(horizontal = 20.dp)) {
            val tabWidthPx = constraints.maxWidth / 2f
            Row(Modifier.fillMaxSize()) {
                TabLabel(
                    text = "Sinopsis",
                    selected = selectedTab == 0,
                    modifier = Modifier.weight(1f),
                    onClick = { onSelect(0) }
                )
                TabLabel(
                    text = "Komentar" + if (!commentsLoading && commentCount > 0) " · $commentCount" else "",
                    selected = selectedTab == 1,
                    modifier = Modifier.weight(1f),
                    onClick = { onSelect(1) }
                )
            }
            Box(
                Modifier
                    .align(Alignment.BottomStart)
                    .offset { IntOffset((tabWidthPx * shift).roundToInt(), 0) }
                    .width(maxWidth / 2)
                    .height(2.5.dp)
                    .clip(RoundedCornerShape(2.dp))
                    .background(DetailColors.Green)
            )
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
    }
}

@Composable
private fun TabLabel(
    text: String,
    selected: Boolean,
    modifier: Modifier = Modifier,
    onClick: () -> Unit
) {
    Box(
        modifier
            .fillMaxHeight()
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        Text(
            text = text,
            fontSize = 15.sp,
            fontWeight = FontWeight.Bold,
            color = if (selected) DetailColors.Ink else DetailColors.Muted,
            fontFamily = ManropeFamily
        )
    }
}

// ====================================================================================
// SINOPSIS
// ====================================================================================

@Composable
fun SynopsisSection(
    book: BookResponse,
    expanded: Boolean,
    onToggle: () -> Unit
) {
    val description = book.description?.trim().orEmpty()
    val chevron by animateFloatAsState(
        targetValue = if (expanded) 180f else 0f,
        animationSpec = tween(250),
        label = "synChevron"
    )

    Column(
        Modifier
            .fillMaxWidth()
            .padding(start = 20.dp, end = 20.dp, top = 24.dp)
    ) {
        Text("Sinopsis", style = DetailText.SectionTitle)
        Spacer(Modifier.height(12.dp))
        Text(
            text = description.ifEmpty { "Sinopsis untuk buku ini belum tersedia." },
            style = DetailText.Body,
            maxLines = if (expanded) Int.MAX_VALUE else 5,
            overflow = TextOverflow.Ellipsis
        )
        if (description.length > 220) {
            Row(
                Modifier
                    .padding(top = 6.dp)
                    .height(44.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable(onClick = onToggle),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(4.dp)
            ) {
                Text(
                    text = if (expanded) "Tampilkan lebih sedikit" else "Baca Selengkapnya",
                    fontSize = 14.sp,
                    fontWeight = FontWeight.Bold,
                    color = DetailColors.GreenDeep,
                    fontFamily = ManropeFamily
                )
                Icon(
                    imageVector = Icons.Outlined.KeyboardArrowDown,
                    contentDescription = null,
                    tint = DetailColors.GreenDeep,
                    modifier = Modifier.size(16.dp).rotate(chevron)
                )
            }
        }
    }
}

/** Animasi fade-in sederhana untuk konten tab (setara `dcFade`). */
@Composable
fun FadeInContent(visible: Boolean, content: @Composable () -> Unit) {
    AnimatedVisibility(
        visible = visible,
        enter = fadeIn(tween(280)) + expandVertically(tween(280)),
        exit = fadeOut(tween(180)) + shrinkVertically(tween(180))
    ) { content() }
}
