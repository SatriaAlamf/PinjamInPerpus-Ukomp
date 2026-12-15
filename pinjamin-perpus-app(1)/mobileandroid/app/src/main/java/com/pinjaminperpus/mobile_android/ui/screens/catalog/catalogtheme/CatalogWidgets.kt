package com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.ui.focus.focusRequester
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.filled.FavoriteBorder
import androidx.compose.material.icons.filled.GridView
import androidx.compose.material.icons.filled.ViewList
import androidx.compose.material.icons.outlined.FilterList
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.SwapVert
import androidx.compose.material.icons.outlined.QrCodeScanner
import androidx.compose.material3.Icon
import androidx.compose.material3.RangeSlider
import androidx.compose.material3.SliderDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListResponse

/**
 * Header katalog. Di tampilan Discovery kolom cari bersifat tautan (seperti `<a class="search">`
 * pada prototipe); di mode Hasil kolom ini benar-benar bisa diketik.
 */
@Composable
fun CatSearchHeader(
    query: String,
    onQueryChange: (String) -> Unit,
    onScanClick: () -> Unit,
    onBackClick: (() -> Unit)? = null,
    onClear: () -> Unit = { onQueryChange("") },
    editable: Boolean = true,
    onActivate: () -> Unit = {},
    focusRequester: androidx.compose.ui.focus.FocusRequester? = null
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .background(CatColors.Surface)
            .padding(start = if (onBackClick != null) 8.dp else 16.dp, end = 16.dp, top = 16.dp, bottom = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        if (onBackClick != null) {
            Box(
                modifier = Modifier
                    .size(44.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable(onClick = onBackClick),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    Icons.AutoMirrored.Filled.ArrowBack,
                    contentDescription = "Kembali",
                    tint = CatColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
        }

        Row(
            modifier = Modifier
                .weight(1f)
                .height(48.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(if (editable && query.isNotBlank()) CatColors.Surface else CatColors.Bg)
                .border(
                    1.dp,
                    if (editable && query.isNotBlank()) CatColors.Green else CatColors.Line,
                    RoundedCornerShape(12.dp)
                )
                .clickable(enabled = !editable, onClick = onActivate)
                .padding(horizontal = 14.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Icon(
                Icons.Outlined.Search,
                contentDescription = null,
                tint = CatColors.Muted,
                modifier = Modifier.size(20.dp)
            )
            Box(Modifier.weight(1f)) {
                if (!editable) {
                    Text(
                        if (query.isBlank()) "Cari judul, penulis, ISBN, atau topik..." else query,
                        style = if (query.isBlank()) CatText.SearchPlaceholder else CatText.SearchValue,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                } else {
                    if (query.isEmpty()) {
                        Text("Cari judul, penulis, ISBN, atau topik...", style = CatText.SearchPlaceholder, maxLines = 1)
                    }
                    BasicTextField(
                        value = query,
                        onValueChange = onQueryChange,
                        singleLine = true,
                        textStyle = CatText.SearchValue,
                        cursorBrush = SolidColor(CatColors.Green),
                        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                        modifier = Modifier
                            .fillMaxWidth()
                            .then(
                                if (focusRequester != null) Modifier.focusRequester(focusRequester) else Modifier
                            )
                    )
                }
            }
            if (editable && query.isNotEmpty()) {
                Icon(
                    Icons.Filled.Close,
                    contentDescription = "Hapus kata kunci",
                    tint = CatColors.Muted,
                    modifier = Modifier
                        .size(18.dp)
                        .clickable(onClick = onClear)
                )
            }
        }

        Box(
            modifier = Modifier
                .size(44.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(CatColors.Surface)
                .border(1.dp, CatColors.Line, RoundedCornerShape(12.dp))
                .clickable(onClick = onScanClick),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Outlined.QrCodeScanner,
                contentDescription = "Pindai ISBN",
                tint = CatColors.Body,
                modifier = Modifier.size(22.dp)
            )
        }
    }
    Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))
}

/** Chip kategori (horizontal). */
@Composable
fun CatCategoryChips(
    categories: List<CategoryResponse>,
    selectedId: Int?,
    onSelect: (CategoryResponse?) -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .horizontalScroll(rememberScrollState())
            .background(CatColors.Surface)
            .padding(horizontal = 16.dp, vertical = 12.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        CatChip("Semua", selectedId == null) { onSelect(null) }
        categories.forEach { category ->
            CatChip(category.name, selectedId == category.id) { onSelect(category) }
        }
    }
}

@Composable
fun CatChip(label: String, active: Boolean, onClick: () -> Unit) {
    Box(
        modifier = Modifier
            .height(40.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(if (active) CatColors.GreenTint else CatColors.Surface)
            .border(
                1.dp,
                if (active) CatColors.Green else CatColors.Line,
                RoundedCornerShape(8.dp)
            )
            .clickable(onClick = onClick)
            .padding(horizontal = 14.dp),
        contentAlignment = Alignment.Center
    ) {
        Text(label, style = if (active) CatText.ChipActive else CatText.Chip, maxLines = 1)
    }
}

/** Judul bagian dengan subjudul + tautan kanan. */
@Composable
fun CatSectionHeader(
    title: String,
    subtitle: String? = null,
    linkLabel: String = "Lihat semua",
    onLink: (() -> Unit)? = null
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 16.dp, end = 16.dp, bottom = 12.dp),
        verticalAlignment = Alignment.Bottom
    ) {
        Column(Modifier.weight(1f)) {
            Text(title, style = CatText.SectionTitle)
            if (subtitle != null) {
                Spacer(Modifier.height(2.dp))
                Text(subtitle, style = CatText.SectionSub)
            }
        }
        if (onLink != null) {
            Text(
                linkLabel,
                style = CatText.Link,
                modifier = Modifier
                    .clickable(onClick = onLink)
                    .padding(start = 12.dp, top = 12.dp, bottom = 2.dp)
            )
        }
    }
}

/** Sampul 2:3 dengan tombol favorit di pojok. */
@Composable
fun CatCover(
    title: String?,
    author: String?,
    coverUrl: String?,
    modifier: Modifier = Modifier,
    favorite: Boolean = false,
    onToggleFavorite: (() -> Unit)? = null
) {
    Box(modifier = modifier.aspectRatio(2f / 3f)) {
        if (!coverUrl.isNullOrBlank()) {
            AsyncImage(
                model = coverUrl,
                contentDescription = title,
                contentScale = ContentScale.Crop,
                modifier = Modifier
                    .fillMaxSize()
                    .clip(RoundedCornerShape(6.dp))
            )
        } else {
            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .clip(RoundedCornerShape(6.dp))
                    .background(Brush.linearGradient(coverPalette(title.orEmpty())))
                    .padding(horizontal = 9.dp, vertical = 10.dp),
                verticalArrangement = Arrangement.SpaceBetween
            ) {
                Text(
                    (author ?: "").uppercase(),
                    style = CatText.CoverAuthor,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    title.orEmpty(),
                    style = CatText.CoverTitle,
                    maxLines = 3,
                    overflow = TextOverflow.Ellipsis
                )
            }
        }

        if (onToggleFavorite != null) {
            Box(
                modifier = Modifier
                    .align(Alignment.TopEnd)
                    .padding(6.dp)
                    .size(34.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .background(Color(0xF0FFFFFF))
                    .clickable(onClick = onToggleFavorite),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    if (favorite) Icons.Filled.Favorite else Icons.Filled.FavoriteBorder,
                    contentDescription = if (favorite) "Hapus dari favorit" else "Simpan ke favorit",
                    tint = if (favorite) CatColors.Green else CatColors.Body,
                    modifier = Modifier.size(17.dp)
                )
            }
        }
    }
}

private fun coverPalette(seed: String): List<Color> {
    val options = listOf(
        listOf(Color(0xFF2F4A3A), Color(0xFF4F6B6A)),
        listOf(Color(0xFFB0623F), Color(0xFFE0A176)),
        listOf(Color(0xFF2B3A55), Color(0xFF4F6B8A)),
        listOf(Color(0xFF8A6A1F), Color(0xFFC79A3A)),
        listOf(Color(0xFF6B3F5E), Color(0xFF9A5B7B)),
        listOf(Color(0xFF0E7C86), Color(0xFF1AB0A0)),
        listOf(Color(0xFF3C3C3C), Color(0xFF6B6B6B)),
        listOf(Color(0xFF556B2F), Color(0xFF8AA34F))
    )
    var hash = 0
    for (c in seed) hash = (hash * 31 + c.code) and 0x7FFFFFFF
    return options[hash % options.size]
}

/** Baris ketersediaan: "3/5 tersedia" atau "Sedang tidak tersedia". */
@Composable
fun CatAvailability(book: BookResponse) {
    val total = if (book.copiesTotal > 0) book.copiesTotal else book.stock
    val available = if (book.availableStock > 0 || book.copiesTotal > 0) book.availableStock else book.stock
    val isAvailable = available > 0

    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(
            Modifier
                .size(7.dp)
                .clip(CircleShape)
                .background(if (isAvailable) CatColors.Green else CatColors.UnavailableDot)
        )
        Spacer(Modifier.width(6.dp))
        Text(
            if (isAvailable) "$available/$total tersedia" else "Sedang tidak tersedia",
            style = if (isAvailable) CatText.Available else CatText.Unavailable,
            maxLines = 1
        )
    }
}

/** Kartu buku pada grid dua kolom. */
@Composable
fun CatBookGridTile(
    book: BookResponse,
    coverUrl: String?,
    favorite: Boolean,
    onOpen: () -> Unit,
    onToggleFavorite: () -> Unit
) {
    Column(Modifier.clickable(onClick = onOpen)) {
        CatCover(
            title = book.title,
            author = book.author,
            coverUrl = coverUrl,
            favorite = favorite,
            onToggleFavorite = onToggleFavorite,
            modifier = Modifier.fillMaxWidth()
        )
        Spacer(Modifier.height(10.dp))
        Text(book.title, style = CatText.BookTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
        Text(book.author, style = CatText.BookAuthor, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Spacer(Modifier.height(6.dp))
        CatAvailability(book)
    }
}

/** Baris buku pada tampilan list. */
@Composable
fun CatBookListRow(
    book: BookResponse,
    coverUrl: String?,
    favorite: Boolean,
    onOpen: () -> Unit,
    onToggleFavorite: () -> Unit
) {
    Column {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .background(CatColors.Surface)
                .clickable(onClick = onOpen)
                .padding(horizontal = 16.dp, vertical = 14.dp),
            horizontalArrangement = Arrangement.spacedBy(14.dp)
        ) {
            CatCover(
                title = book.title,
                author = book.author,
                coverUrl = coverUrl,
                modifier = Modifier.width(76.dp)
            )
            Column(Modifier.weight(1f)) {
                Text(book.title, style = CatText.ListTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(book.author, style = CatText.BookAuthor, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Spacer(Modifier.height(6.dp))
                Text(
                    listOfNotNull(
                        book.category?.name,
                        book.publishYear?.takeIf { it > 0 }?.toString(),
                        book.pages?.takeIf { it > 0 }?.let { "$it hlm" }
                    ).joinToString(" · "),
                    style = CatText.Meta,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Spacer(Modifier.height(6.dp))
                CatAvailability(book)
            }
            Box(
                modifier = Modifier
                    .size(36.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable(onClick = onToggleFavorite),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    if (favorite) Icons.Filled.Favorite else Icons.Filled.FavoriteBorder,
                    contentDescription = null,
                    tint = if (favorite) CatColors.Green else CatColors.Muted,
                    modifier = Modifier.size(20.dp)
                )
            }
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(CatColors.Line))
    }
}

/** Tombol filter / urutkan pada bilah kontrol. */
@Composable
fun CatControlButton(
    icon: ImageVector,
    label: String,
    badge: Int? = null,
    onClick: () -> Unit
) {
    Row(
        modifier = Modifier
            .height(40.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(CatColors.Surface)
            .border(1.dp, CatColors.Line, RoundedCornerShape(8.dp))
            .clickable(onClick = onClick)
            .padding(horizontal = 12.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Icon(icon, contentDescription = null, tint = CatColors.Body, modifier = Modifier.size(16.dp))
        Spacer(Modifier.width(6.dp))
        Text(label, style = CatText.Button, maxLines = 1)
        if (badge != null && badge > 0) {
            Spacer(Modifier.width(6.dp))
            Box(
                Modifier
                    .size(18.dp)
                    .clip(CircleShape)
                    .background(CatColors.Green),
                contentAlignment = Alignment.Center
            ) {
                Text(
                    "$badge",
                    style = CatText.ChipActive.copy(color = Color.White)
                )
            }
        }
    }
}

/** Segmented control grid / list. */
@Composable
fun CatViewToggle(gridActive: Boolean, onGrid: () -> Unit, onList: () -> Unit) {
    Row(
        modifier = Modifier
            .height(40.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(CatColors.Bg)
            .border(1.dp, CatColors.Line, RoundedCornerShape(8.dp))
    ) {
        listOf(
            Triple(true, Icons.Filled.GridView, "Tampilan grid"),
            Triple(false, Icons.Filled.ViewList, "Tampilan list")
        ).forEach { (isGrid, icon, desc) ->
            val active = isGrid == gridActive
            Box(
                modifier = Modifier
                    .height(40.dp)
                    .width(44.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .background(if (active) CatColors.Surface else Color.Transparent)
                    .clickable { if (isGrid) onGrid() else onList() },
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    icon,
                    contentDescription = desc,
                    tint = if (active) CatColors.Green else CatColors.Muted,
                    modifier = Modifier.size(18.dp)
                )
            }
        }
    }
}

/** Chip filter aktif yang bisa dilepas. */
@Composable
fun CatActiveFilterChip(label: String, onRemove: () -> Unit) {
    Row(
        modifier = Modifier
            .height(34.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(CatColors.GreenTint)
            .border(1.dp, CatColors.GreenChipBorder, RoundedCornerShape(8.dp))
            .padding(start = 12.dp, end = 6.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(label, style = CatText.FilterChip, maxLines = 1)
        Spacer(Modifier.width(4.dp))
        Icon(
            Icons.Filled.Close,
            contentDescription = "Hapus filter $label",
            tint = CatColors.GreenDeep,
            modifier = Modifier
                .size(16.dp)
                .clickable(onClick = onRemove)
        )
    }
}

/** Kartu koleksi tematik (reading list) pada bagian Discovery. */
@Composable
fun CatCollectionCard(list: ReadingListResponse, onOpen: () -> Unit) {
    Row(
        modifier = Modifier
            .width(252.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(CatColors.Surface)
            .border(1.dp, CatColors.Line, RoundedCornerShape(8.dp))
            .clickable(onClick = onOpen)
            .padding(12.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) {
            if (list.coverUrls.isEmpty()) {
                repeat(3) { index ->
                    Box(
                        Modifier
                            .width(30.dp)
                            .height(45.dp)
                            .clip(RoundedCornerShape(4.dp))
                            .background(coverPalette("${list.slug}-$index").first())
                    )
                }
            } else {
                list.coverUrls.take(3).forEach { url ->
                    AsyncImage(
                        model = url,
                        contentDescription = null,
                        contentScale = ContentScale.Crop,
                        modifier = Modifier
                            .width(30.dp)
                            .height(45.dp)
                            .clip(RoundedCornerShape(4.dp))
                    )
                }
            }
        }
        Column {
            Text(
                list.title,
                style = CatText.BookTitle.copy(fontSize = androidx.compose.ui.unit.TextUnit(14f, androidx.compose.ui.unit.TextUnitType.Sp)),
                maxLines = 2,
                overflow = TextOverflow.Ellipsis
            )
            Spacer(Modifier.height(2.dp))
            Text("${list.itemsCount} buku", style = CatText.Meta)
        }
    }
}

@Composable
fun CatEmptyState(
    title: String,
    body: String,
    primaryLabel: String? = null,
    onPrimary: (() -> Unit)? = null,
    secondaryLabel: String? = null,
    onSecondary: (() -> Unit)? = null
) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 32.dp, end = 32.dp, top = 56.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            Modifier
                .size(112.dp)
                .clip(CircleShape)
                .background(CatColors.GreenTint),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Outlined.Search,
                contentDescription = null,
                tint = CatColors.Green,
                modifier = Modifier.size(40.dp)
            )
        }
        Spacer(Modifier.height(20.dp))
        Text(title, style = CatText.EmptyTitle, maxLines = 2)
        Spacer(Modifier.height(8.dp))
        Text(
            body,
            style = CatText.EmptyBody.copy(textAlign = TextAlign.Center),
            modifier = Modifier.fillMaxWidth()
        )
        if (primaryLabel != null && onPrimary != null) {
            Spacer(Modifier.height(24.dp))
            CatPrimaryButton(primaryLabel, onPrimary, Modifier.fillMaxWidth())
        }
        if (secondaryLabel != null && onSecondary != null) {
            Spacer(Modifier.height(10.dp))
            CatGhostButton(secondaryLabel, onSecondary, Modifier.fillMaxWidth())
        }
    }
}

@Composable
fun CatPrimaryButton(label: String, onClick: () -> Unit, modifier: Modifier = Modifier) {
    Box(
        modifier = modifier
            .height(48.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(CatColors.Green)
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        Text(label, style = CatText.ButtonOnGreen)
    }
}

@Composable
fun CatGhostButton(label: String, onClick: () -> Unit, modifier: Modifier = Modifier) {
    Box(
        modifier = modifier
            .height(48.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(CatColors.Surface)
            .border(1.dp, CatColors.LineStrong, RoundedCornerShape(8.dp))
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        Text(label, style = CatText.ButtonGhost)
    }
}

@Composable
fun CatSkeletonBox(height: androidx.compose.ui.unit.Dp, modifier: Modifier = Modifier, corner: androidx.compose.ui.unit.Dp = 6.dp) {
    Box(
        modifier = modifier
            .height(height)
            .clip(RoundedCornerShape(corner))
            .background(CatColors.Skeleton)
    )
}

/** Kerangka grid saat memuat (frame "Memuat"). */
@Composable
fun CatGridSkeleton(rows: Int = 2) {
    Column(Modifier.padding(horizontal = 16.dp)) {
        repeat(rows) {
            Row(horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                repeat(2) {
                    Column(Modifier.weight(1f)) {
                        CatSkeletonBox(height = 210.dp, modifier = Modifier.fillMaxWidth())
                        Spacer(Modifier.height(10.dp))
                        CatSkeletonBox(height = 14.dp, modifier = Modifier.fillMaxWidth(0.8f))
                        Spacer(Modifier.height(6.dp))
                        CatSkeletonBox(height = 12.dp, modifier = Modifier.fillMaxWidth(0.5f))
                    }
                }
            }
            Spacer(Modifier.height(22.dp))
        }
    }
}

/** Kolom input berbingkai untuk sheet filter. */
@Composable
fun CatField(
    value: String,
    onValueChange: (String) -> Unit,
    placeholder: String,
    keyboardType: KeyboardType = KeyboardType.Text
) {
    Box(
        modifier = Modifier
            .fillMaxWidth()
            .height(48.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(CatColors.Surface)
            .border(1.dp, CatColors.Line, RoundedCornerShape(8.dp))
            .padding(horizontal = 12.dp),
        contentAlignment = Alignment.CenterStart
    ) {
        if (value.isEmpty()) {
            Text(placeholder, style = CatText.SearchPlaceholder)
        }
        BasicTextField(
            value = value,
            onValueChange = onValueChange,
            singleLine = true,
            textStyle = CatText.SearchValue,
            cursorBrush = SolidColor(CatColors.Green),
            keyboardOptions = KeyboardOptions(keyboardType = keyboardType, imeAction = ImeAction.Done),
            modifier = Modifier.fillMaxWidth()
        )
    }
}

/** Baris radio pada sheet filter (Ketersediaan). */
@Composable
fun CatRadioRow(label: String, caption: String?, selected: Boolean, onClick: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clickable(onClick = onClick)
            .padding(vertical = 12.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Box(
            Modifier
                .size(20.dp)
                .clip(CircleShape)
                .border(2.dp, if (selected) CatColors.Green else CatColors.LineStrong, CircleShape),
            contentAlignment = Alignment.Center
        ) {
            if (selected) {
                Box(Modifier.size(10.dp).clip(CircleShape).background(CatColors.Green))
            }
        }
        Spacer(Modifier.width(12.dp))
        Text(label, style = CatText.Chip.copy(fontWeight = androidx.compose.ui.text.font.FontWeight.SemiBold))
        if (!caption.isNullOrBlank()) {
            Spacer(Modifier.width(8.dp))
            Text(caption, style = CatText.Meta)
        }
    }
}

/** Range slider tahun terbit. */
@Composable
fun CatYearRange(
    from: Int,
    to: Int,
    onChange: (Int, Int) -> Unit
) {
    val range = CatalogFilterOptions.years
    Column {
        Text("$from – $to", style = CatText.GroupTitle)
        RangeSlider(
            value = from.toFloat()..to.toFloat(),
            onValueChange = { values ->
                onChange(values.start.toInt(), values.endInclusive.toInt())
            },
            valueRange = range.first.toFloat()..range.last.toFloat(),
            colors = SliderDefaults.colors(
                thumbColor = CatColors.Green,
                activeTrackColor = CatColors.Green,
                inactiveTrackColor = CatColors.Line
            )
        )
    }
}
