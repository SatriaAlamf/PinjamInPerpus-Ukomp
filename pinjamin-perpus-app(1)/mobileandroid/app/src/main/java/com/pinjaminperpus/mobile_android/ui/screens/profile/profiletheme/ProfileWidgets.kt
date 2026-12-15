package com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme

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
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.filled.Star
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage

/**
 * Komponen visual halaman Profil. Setiap ukuran mengikuti markup prototipe
 * (76dp avatar, 64dp strip statistik, 48dp tab, 36dp chip, 2:3 sampul).
 */

@Composable
fun ProfAvatar(
    displayName: String?,
    avatarUrl: String?,
    size: Dp,
    seed: String? = displayName,
    fontSize: Int = (size.value * 0.34f).toInt()
) {
    val tone = ProfAvatarPalette.forKey(seed ?: displayName)
    Box(
        modifier = Modifier
            .size(size)
            .clip(CircleShape)
            .background(tone.background),
        contentAlignment = Alignment.Center
    ) {
        if (!avatarUrl.isNullOrBlank()) {
            AsyncImage(
                model = avatarUrl,
                contentDescription = null,
                contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize()
            )
        } else {
            Text(
                ProfFormat.initials(displayName),
                style = ProfText.UserName.copy(
                    fontSize = fontSize.sp,
                    color = tone.foreground
                )
            )
        }
    }
}

@Composable
fun ProfStatStrip(
    books: Int,
    followers: Int,
    following: Int,
    onBooks: () -> Unit,
    onFollowers: () -> Unit,
    onFollowing: () -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .border(1.dp, ProfColors.Line)
            .height(64.dp)
    ) {
        ProfStatCell(ProfFormat.compactCount(books), "Buku", true, onBooks)
        ProfStatCell(ProfFormat.compactCount(followers), "Pengikut", false, onFollowers)
        ProfStatCell(ProfFormat.compactCount(following), "Mengikuti", false, onFollowing)
    }
}

@Composable
private fun androidx.compose.foundation.layout.RowScope.ProfStatCell(value: String, label: String, first: Boolean, onClick: () -> Unit) {
    Row(
        modifier = Modifier
            .weight(1f)
            .fillMaxSize()
            .clickable(onClick = onClick)
    ) {
        if (!first) {
            Box(Modifier.width(1.dp).fillMaxSize().background(ProfColors.Line))
        }
        Column(
            modifier = Modifier.fillMaxSize(),
            verticalArrangement = Arrangement.Center,
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Text(value, style = ProfText.StatNumber)
            Text(label, style = ProfText.StatLabel)
        }
    }
}

@Composable
fun ProfTabStrip(
    labels: List<String>,
    selected: Int,
    onSelect: (Int) -> Unit,
    modifier: Modifier = Modifier
) {
    Row(modifier = modifier.fillMaxWidth()) {
        labels.forEachIndexed { index, label ->
            val active = index == selected
            Column(
                modifier = Modifier
                    .weight(1f)
                    .height(48.dp)
                    .clickable { onSelect(index) },
                verticalArrangement = Arrangement.Center,
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Text(
                    label,
                    style = if (active) ProfText.TabActive else ProfText.Tab,
                    maxLines = 1
                )
                Spacer(Modifier.height(8.dp))
                Box(
                    Modifier
                        .height(2.dp)
                        .width(if (active) 64.dp else 0.dp)
                        .background(if (active) ProfColors.Green else Color.Transparent)
                )
            }
        }
    }
}

@Composable
fun ProfChip(label: String, active: Boolean, onClick: () -> Unit) {
    Box(
        modifier = Modifier
            .height(36.dp)
            .clip(RoundedCornerShape(18.dp))
            .background(if (active) ProfColors.GreenTint else ProfColors.White)
            .border(1.dp, if (active) ProfColors.GreenBorder else ProfColors.Line, RoundedCornerShape(18.dp))
            .clickable(onClick = onClick)
            .padding(horizontal = 14.dp),
        contentAlignment = Alignment.Center
    ) {
        Text(
            label,
            style = ProfText.Chip.copy(color = if (active) ProfColors.GreenText else ProfColors.Body),
            maxLines = 1
        )
    }
}

/**
 * Sampul 2:3. Bila backend tidak mengirim gambar, dipakai sampul generatif
 * berpalet (judul serif + penulis kapital) seperti prototipe.
 */
@Composable
fun ProfCover(
    title: String?,
    author: String?,
    coverUrl: String?,
    modifier: Modifier = Modifier,
    favorite: Boolean = false,
    showFavoriteBadge: Boolean = true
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
                    .background(ProfCoverPalette.forKey("${title ?: ""}|${author ?: ""}"))
                    .padding(horizontal = 9.dp, vertical = 10.dp),
                verticalArrangement = Arrangement.SpaceBetween
            ) {
                Text(
                    (author ?: "").uppercase(),
                    style = ProfText.CoverAuthor.copy(color = ProfText.CoverAuthor.color.copy(alpha = 0.85f)),
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    title ?: "",
                    style = ProfText.CoverTitle,
                    maxLines = 3,
                    overflow = TextOverflow.Ellipsis
                )
            }
        }
        if (favorite && showFavoriteBadge) {
            Box(
                modifier = Modifier
                    .align(Alignment.TopEnd)
                    .padding(6.dp)
                    .size(22.dp)
                    .clip(CircleShape)
                    .background(Color(0x99171A18)),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    Icons.Filled.Favorite,
                    contentDescription = "Favorit",
                    tint = ProfColors.White,
                    modifier = Modifier.size(12.dp)
                )
            }
        }
    }
}

/** Satu sel grid 3 kolom: sampul + judul + penulis + baris status/rating. */
@Composable
fun ProfBookTile(
    title: String?,
    author: String?,
    coverUrl: String?,
    onClick: () -> Unit,
    status: String? = null,
    rating: Double? = null,
    favorite: Boolean = false
) {
    Column(modifier = Modifier.clickable(onClick = onClick)) {
        ProfCover(
            title = title,
            author = author,
            coverUrl = coverUrl,
            favorite = favorite,
            modifier = Modifier.fillMaxWidth()
        )
        Spacer(Modifier.height(8.dp))
        Text(title.orEmpty(), style = ProfText.TileTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
        Text(author.orEmpty(), style = ProfText.TileAuthor, maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (status != null) {
            Row(
                modifier = Modifier.padding(top = 3.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                ProfStatusDot(ProfFormat.collectionDotStyle(status))
                Spacer(Modifier.width(5.dp))
                Text(
                    ProfFormat.collectionStatusLabel(status),
                    style = ProfText.TileStatus,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }
        }
        if (rating != null) {
            Row(
                modifier = Modifier.padding(top = 3.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Icon(
                    Icons.Filled.Star,
                    contentDescription = null,
                    tint = ProfColors.Gold,
                    modifier = Modifier.size(13.dp)
                )
                Spacer(Modifier.width(4.dp))
                Text(ProfFormat.rating(rating), style = ProfText.Rating)
            }
        }
    }
}

@Composable
fun ProfStatusDot(style: ProfFormat.StatusDot) {
    when (style) {
        ProfFormat.StatusDot.Filled -> Box(
            Modifier.size(6.dp).clip(CircleShape).background(ProfColors.Green)
        )
        ProfFormat.StatusDot.Outline -> Box(
            Modifier
                .size(6.dp)
                .clip(CircleShape)
                .background(ProfColors.White)
                .border(1.5.dp, ProfColors.Green, CircleShape)
        )
        ProfFormat.StatusDot.Plain -> Box(
            Modifier.size(6.dp).clip(CircleShape).background(ProfColors.MutedSoft)
        )
    }
}

/**
 * Fan tiga sampul untuk kartu koleksi: tinggi 150dp, kartu 62dp,
 * posisi 16/0, 48/30, 80/38 seperti kelas `.fan .cv`.
 */
@Composable
fun ProfCoverFan(coverUrls: List<String>, seed: String) {
    Box(
        modifier = Modifier
            .fillMaxWidth()
            .height(150.dp)
            .clip(RoundedCornerShape(6.dp))
            .background(ProfColors.LineSoft)
    ) {
        val count = coverUrls.count { !it.isNullOrBlank() }
        if (count >= 1) {
            val offsets = listOf(16.dp to 22.dp, 48.dp to 52.dp, 80.dp to 60.dp)
            coverUrls.filter { !it.isNullOrBlank() }.take(3).forEachIndexed { index, url ->
                val (start, top) = offsets[index]
                AsyncImage(
                    model = url,
                    contentDescription = null,
                    contentScale = ContentScale.Crop,
                    modifier = Modifier
                        .padding(start = start, top = top)
                        .width(62.dp)
                        .height(93.dp)
                        .clip(RoundedCornerShape(5.dp))
                        .border(2.dp, ProfColors.LineSoft, RoundedCornerShape(5.dp))
                )
            }
        } else {
            // Koleksi tanpa sampul: tiga kolom palet generatif agar bentuk kartu tetap.
            val steps = listOf(16.dp to 22.dp, 48.dp to 52.dp, 80.dp to 60.dp)
            steps.forEachIndexed { index, (start, top) ->
                Box(
                    modifier = Modifier
                        .padding(start = start, top = top)
                        .width(62.dp)
                        .height(93.dp)
                        .clip(RoundedCornerShape(5.dp))
                        .background(ProfCoverPalette.forKey("$seed-$index"))
                        .border(2.dp, ProfColors.LineSoft, RoundedCornerShape(5.dp))
                )
            }
        }
    }
}

@Composable
fun ProfGroupHeader(text: String, trailing: String? = null, count: Int? = null) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 16.dp, end = 16.dp, top = 24.dp, bottom = 8.dp),
        verticalAlignment = Alignment.Bottom
    ) {
        Text(text, style = ProfText.SectionHeader)
        if (count != null) {
            Spacer(Modifier.width(8.dp))
            Text(
                ProfFormat.compactCount(count),
                style = ProfText.Meta.copy(fontWeight = androidx.compose.ui.text.font.FontWeight.SemiBold)
            )
        }
        if (trailing != null) {
            Spacer(Modifier.width(8.dp))
            Text(trailing, style = ProfText.Meta)
        }
    }
}

@Composable
fun ProfUppercaseHeader(text: String, topPadding: Dp = 28.dp) {
    Text(
        text.uppercase(),
        style = ProfText.GroupHeader.copy(letterSpacing = 0.7.sp),
        modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = topPadding, bottom = 8.dp)
    )
}

@Composable
fun ProfGroupDesc(text: String) {
    Text(
        text,
        style = ProfText.GroupDesc,
        modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 0.dp, bottom = 10.dp)
    )
}

/** Wadah baris bertumpuk dengan latar putih + garis atas/bawah. */
@Composable
fun ProfGroup(content: @Composable () -> Unit) {
    Column(modifier = Modifier.fillMaxWidth().background(ProfColors.White)) {
        content()
    }
}

@Composable
fun ProfRow(
    title: String,
    value: String? = null,
    hint: String? = null,
    icon: ImageVector? = null,
    valueTone: Boolean = false,
    showChevron: Boolean = true,
    danger: Boolean = false,
    divider: Boolean = true,
    onClick: (() -> Unit)? = null
) {
    Column {
        if (divider) Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .let { if (onClick != null) it.clickable(onClick = onClick) else it }
                .padding(horizontal = 16.dp, vertical = 14.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            if (icon != null) {
                Icon(icon, contentDescription = null, tint = ProfColors.Green, modifier = Modifier.size(22.dp))
                Spacer(Modifier.width(14.dp))
            }
            Column(Modifier.weight(1f)) {
                Text(
                    title,
                    style = ProfText.RowTitle.copy(
                        color = if (danger) ProfColors.Danger else ProfColors.Title
                    )
                )
                if (hint != null) {
                    Spacer(Modifier.height(2.dp))
                    Text(hint, style = ProfText.Meta)
                }
            }
            if (value != null) {
                Text(
                    value,
                    style = if (valueTone) ProfText.RowValue else ProfText.RowValueMuted,
                    textAlign = TextAlign.End
                )
            }
            if (showChevron) {
                if (value != null) Spacer(Modifier.width(2.dp))
                Icon(
                    Icons.AutoMirrored.Filled.KeyboardArrowRight,
                    contentDescription = null,
                    tint = ProfColors.MutedSoft,
                    modifier = Modifier.size(18.dp)
                )
            }
        }
    }
}

enum class ProfButtonStyle { PrimaryTint, Outline, SolidGreen, SolidGreenWide }

@Composable
fun ProfButton(
    label: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    style: ProfButtonStyle = ProfButtonStyle.Outline,
    enabled: Boolean = true,
    icon: ImageVector? = null
) {
    val bg = when (style) {
        ProfButtonStyle.PrimaryTint -> ProfColors.GreenTint
        ProfButtonStyle.Outline -> ProfColors.White
        else -> ProfColors.Green
    }
    val border = when (style) {
        ProfButtonStyle.PrimaryTint -> ProfColors.GreenTint
        ProfButtonStyle.Outline -> ProfColors.Line
        else -> ProfColors.Green
    }
    val textStyle = when (style) {
        ProfButtonStyle.PrimaryTint -> ProfText.ButtonPrimary
        ProfButtonStyle.Outline -> ProfText.Button
        else -> ProfText.ButtonOnGreen
    }
    Row(
        modifier = modifier
            .height(44.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(if (enabled) bg else bg.copy(alpha = 0.5f))
            .border(1.dp, border, RoundedCornerShape(8.dp))
            .let { if (enabled) it.clickable(onClick = onClick) else it }
            .padding(horizontal = 16.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center
    ) {
        if (icon != null) {
            Icon(icon, contentDescription = null, tint = textStyle.color, modifier = Modifier.size(18.dp))
            Spacer(Modifier.width(6.dp))
        }
        Text(label, style = textStyle, maxLines = 1)
    }
}

/** Tombol kecil pada baris pengguna (Terima / Tolak / Diminta / Hapus). */
@Composable
fun ProfSmallButton(
    label: String,
    onClick: (() -> Unit)? = null,
    primary: Boolean = false,
    enabled: Boolean = true
) {
    Box(
        modifier = Modifier
            .height(36.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(if (primary) ProfColors.Green else ProfColors.White)
            .border(1.dp, if (primary) ProfColors.Green else ProfColors.Line, RoundedCornerShape(8.dp))
            .let { if (onClick != null && enabled) it.clickable(onClick = onClick) else it }
            .padding(horizontal = 14.dp),
        contentAlignment = Alignment.Center
    ) {
        Text(
            label,
            style = if (primary) ProfText.ButtonSmallOnGreen else ProfText.ButtonSmall,
            maxLines = 1
        )
    }
}

@Composable
fun ProfEmptyState(
    title: String,
    body: String,
    icon: ImageVector? = null,
    actionLabel: String? = null,
    onAction: (() -> Unit)? = null,
    modifier: Modifier = Modifier
) {
    Column(
        modifier = modifier
            .fillMaxWidth()
            .padding(horizontal = 40.dp, vertical = 40.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        if (icon != null) {
            Box(
                modifier = Modifier
                    .size(56.dp)
                    .clip(CircleShape)
                    .background(ProfColors.White)
                    .border(1.5.dp, ProfColors.Line, CircleShape),
                contentAlignment = Alignment.Center
            ) {
                Icon(icon, contentDescription = null, tint = ProfColors.Body, modifier = Modifier.size(24.dp))
            }
            Spacer(Modifier.height(10.dp))
        }
        Text(title, style = ProfText.EmptyTitle, textAlign = TextAlign.Center)
        Spacer(Modifier.height(8.dp))
        Text(body, style = ProfText.EmptyBody, textAlign = TextAlign.Center)
        if (actionLabel != null && onAction != null) {
            Spacer(Modifier.height(14.dp))
            ProfButton(
                label = actionLabel,
                onClick = onAction,
                style = ProfButtonStyle.SolidGreen
            )
        }
    }
}

@Composable
fun ProfSkeletonBox(height: Dp, modifier: Modifier = Modifier, corner: Dp = 6.dp) {
    Box(
        modifier = modifier
            .height(height)
            .clip(RoundedCornerShape(corner))
            .background(ProfColors.Line)
    )
}

/** Kolom input berbingkai 48dp seperti kelas `.fld`. */
@Composable
fun ProfField(
    value: String,
    onValueChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    singleLine: Boolean = true,
    minHeight: Dp = 48.dp,
    placeholder: String = "",
    prefix: String? = null,
    maxLength: Int? = null,
    keyboardType: androidx.compose.ui.text.input.KeyboardType = androidx.compose.ui.text.input.KeyboardType.Text,
    imeAction: androidx.compose.ui.text.input.ImeAction = androidx.compose.ui.text.input.ImeAction.Next
) {
    Box(
        modifier = modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .background(ProfColors.White)
            .border(1.dp, ProfColors.Line, RoundedCornerShape(8.dp))
            .padding(horizontal = 12.dp, vertical = if (singleLine) 0.dp else 12.dp)
            .heightIn(min = minHeight),
        contentAlignment = if (singleLine) Alignment.CenterStart else Alignment.TopStart
    ) {
        Row(verticalAlignment = if (singleLine) Alignment.CenterVertically else Alignment.Top) {
            if (prefix != null) {
                Text(prefix, style = ProfText.FieldText.copy(color = ProfColors.Muted))
            }
            Box(Modifier.weight(1f)) {
                if (value.isEmpty() && placeholder.isNotEmpty()) {
                    Text(placeholder, style = ProfText.FieldText.copy(color = ProfColors.MutedSoft))
                }
                BasicTextField(
                    value = value,
                    onValueChange = { next ->
                        if (maxLength == null || next.length <= maxLength) onValueChange(next)
                    },
                    textStyle = ProfText.FieldText,
                    singleLine = singleLine,
                    cursorBrush = SolidColor(ProfColors.Green),
                    keyboardOptions = androidx.compose.foundation.text.KeyboardOptions(
                        keyboardType = keyboardType,
                        imeAction = imeAction
                    ),
                    modifier = Modifier.fillMaxWidth()
                )
            }
        }
    }
}
