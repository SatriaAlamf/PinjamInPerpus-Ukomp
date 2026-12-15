package com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.MoreVert
import androidx.compose.material.icons.outlined.ChatBubbleOutline
import androidx.compose.material.icons.outlined.EmojiEmotions
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.ThumbUp
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.response.BookCommentResponse
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone

// ====================================================================================
// UTIL WAKTU ("3 hari lalu" seperti prototipe)
// ====================================================================================

private fun parseIso(value: String?): Date? {
    if (value.isNullOrBlank()) return null
    val patterns = listOf(
        "yyyy-MM-dd'T'HH:mm:ss.SSSSSS'Z'",
        "yyyy-MM-dd'T'HH:mm:ss'Z'",
        "yyyy-MM-dd'T'HH:mm:ss.SSS'Z'",
        "yyyy-MM-dd HH:mm:ss",
        "yyyy-MM-dd"
    )
    for (pattern in patterns) {
        try {
            val format = SimpleDateFormat(pattern, Locale.US)
            format.timeZone = TimeZone.getTimeZone("UTC")
            return format.parse(value)
        } catch (_: Exception) {
            // coba pola berikutnya
        }
    }
    return null
}

/** Mengubah ISO timestamp backend menjadi teks relatif berbahasa Indonesia. */
fun relativeTimeId(value: String?): String {
    val date = parseIso(value) ?: return ""
    val diff = System.currentTimeMillis() - date.time
    val minute = 60_000L
    val hour = 60 * minute
    val day = 24 * hour
    return when {
        diff < minute -> "baru saja"
        diff < hour -> "${diff / minute} menit lalu"
        diff < day -> "${diff / hour} jam lalu"
        diff < 7 * day -> "${diff / day} hari lalu"
        diff < 30 * day -> "${diff / (7 * day)} minggu lalu"
        diff < 365 * day -> "${diff / (30 * day)} bulan lalu"
        else -> "${diff / (365 * day)} tahun lalu"
    }
}

private fun initialsOf(name: String): String {
    val parts = name.trim().split(" ").filter { it.isNotBlank() }
    return when {
        parts.isEmpty() -> "?"
        parts.size == 1 -> parts[0].take(2).uppercase()
        else -> "${parts[0].first()}${parts[1].first()}".uppercase()
    }
}

// ====================================================================================
// KOMPONEN
// ====================================================================================

/** Kotak input komentar (dipakai composer docked & kotak balasan). */
@Composable
fun DetailTextField(
    value: String,
    onValueChange: (String) -> Unit,
    placeholder: String,
    modifier: Modifier = Modifier,
    minLines: Int = 1,
    maxLines: Int = 4,
    radius: androidx.compose.ui.unit.Dp = 20.dp,
    verticalPadding: androidx.compose.ui.unit.Dp = 10.dp
) {
    Box(
        modifier
            .clip(RoundedCornerShape(radius))
            .background(DetailColors.Surface)
            .border(1.5.dp, DetailColors.Green, RoundedCornerShape(radius))
            .padding(horizontal = 14.dp, vertical = verticalPadding)
    ) {
        if (value.isEmpty()) {
            Text(
                text = placeholder,
                fontSize = 14.sp,
                lineHeight = 21.sp,
                color = DetailColors.Muted,
                fontFamily = ManropeFamily
            )
        }
        BasicTextField(
            value = value,
            onValueChange = onValueChange,
            textStyle = DetailText.Comment.copy(color = DetailColors.Ink),
            cursorBrush = SolidColor(DetailColors.Green),
            minLines = minLines,
            maxLines = maxLines,
            modifier = Modifier.fillMaxWidth()
        )
    }
}

/** Baris komentar (termasuk balasan berindentasi). */
@Composable
fun CommentRow(
    comment: BookCommentResponse,
    isReply: Boolean,
    isFirst: Boolean,
    editing: Boolean,
    editText: String,
    onEditChange: (String) -> Unit,
    onEditSave: () -> Unit,
    onEditCancel: () -> Unit,
    onOpenProfile: () -> Unit,
    onToggleLike: () -> Unit,
    onReply: () -> Unit,
    onMenu: () -> Unit,
    myUserId: Int? = null,
    myAvatarUrl: String? = null
) {
    val avatarBg = LevelAvatarPalette[Math.floorMod(comment.author.userId ?: comment.id, LevelAvatarPalette.size)]
    // Foto profil pengguna sendiri dipakai lebih dulu agar perubahan PP
    // langsung terlihat tanpa menunggu muat ulang daftar komentar.
    val avatarUrl = if (
        myUserId != null &&
        comment.author.userId == myUserId &&
        !myAvatarUrl.isNullOrBlank()
    ) myAvatarUrl else comment.author.avatarUrl
    Column(
        Modifier
            .fillMaxWidth()
            .then(
                if (isReply) Modifier.padding(start = 44.dp)
                else Modifier.padding(top = 14.dp)
            )
            .padding(start = if (isReply) 0.dp else 0.dp)
    ) {
        if (!isReply && !isFirst) {
            Box(
                Modifier
                    .fillMaxWidth()
                    .height(1.dp)
                    .background(DetailColors.LineSoft)
            )
            Spacer(Modifier.height(14.dp))
        }
        Row(Modifier.fillMaxWidth().padding(top = if (isReply) 12.dp else 0.dp)) {
            val avatarSize = if (isReply) 28.dp else 36.dp
            DetailAvatar(
                imageUrl = avatarUrl,
                initials = initialsOf(comment.author.displayName),
                size = avatarSize,
                background = avatarBg,
                fontSize = if (isReply) 10.sp else 12.sp,
                modifier = Modifier.clickable(onClick = onOpenProfile)
            )
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                // Nama · handle · badge rating
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = comment.author.displayName,
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Bold,
                        color = DetailColors.Ink,
                        fontFamily = ManropeFamily,
                        modifier = Modifier.clickable(onClick = onOpenProfile)
                    )
                    val handle = comment.author.username?.let { " · @$it" }
                    if (handle != null) {
                        Text(
                            text = handle,
                            fontSize = 12.5.sp,
                            color = DetailColors.Muted,
                            fontFamily = ManropeFamily,
                            maxLines = 1
                        )
                    }
                    val badge = comment.author.badgeRating
                    if (badge != null && badge > 0) {
                        Text(
                            text = " · ",
                            fontSize = 12.5.sp,
                            color = DetailColors.Muted,
                            fontFamily = ManropeFamily
                        )
                        DetailStarSolid(size = 12.dp)
                        Spacer(Modifier.width(3.dp))
                        Text(
                            text = formatOneDecimal(badge),
                            fontSize = 12.5.sp,
                            fontWeight = FontWeight.Bold,
                            color = DetailColors.StarText,
                            fontFamily = ManropeFamily
                        )
                    }
                }

                if (editing) {
                    Spacer(Modifier.height(8.dp))
                    DetailTextField(
                        value = editText,
                        onValueChange = onEditChange,
                        placeholder = "Edit komentar",
                        modifier = Modifier.fillMaxWidth(),
                        minLines = 3,
                        maxLines = 6,
                        radius = 10.dp,
                        verticalPadding = 10.dp
                    )
                    Row(
                        Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.End,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Text(
                            text = "Batal",
                            fontSize = 13.5.sp,
                            fontWeight = FontWeight.Bold,
                            color = DetailColors.Muted,
                            fontFamily = ManropeFamily,
                            modifier = Modifier
                                .clip(RoundedCornerShape(10.dp))
                                .clickable(onClick = onEditCancel)
                                .padding(horizontal = 14.dp, vertical = 10.dp)
                        )
                        Spacer(Modifier.width(8.dp))
                        Box(
                            Modifier
                                .clip(RoundedCornerShape(10.dp))
                                .background(DetailColors.Green)
                                .clickable(onClick = onEditSave)
                                .padding(horizontal = 18.dp, vertical = 10.dp)
                        ) {
                            Text(
                                text = "Simpan",
                                fontSize = 13.5.sp,
                                fontWeight = FontWeight.ExtraBold,
                                color = Color.White,
                                fontFamily = ManropeFamily
                            )
                        }
                    }
                } else {
                    Spacer(Modifier.height(6.dp))
                    Text(text = comment.body, style = DetailText.Comment)

                    Row(verticalAlignment = Alignment.CenterVertically) {
                        // Suka
                        Row(
                            verticalAlignment = Alignment.CenterVertically,
                            modifier = Modifier
                                .clip(RoundedCornerShape(8.dp))
                                .clickable(onClick = onToggleLike)
                                .padding(end = 10.dp, top = 10.dp, bottom = 10.dp)
                        ) {
                            Icon(
                                imageVector = Icons.Outlined.ThumbUp,
                                contentDescription = "Suka komentar",
                                tint = if (comment.likedByMe) DetailColors.GreenDeep else DetailColors.Muted,
                                modifier = Modifier.size(17.dp)
                            )
                            Spacer(Modifier.width(6.dp))
                            Text(
                                text = comment.likedCount.toString(),
                                fontSize = 12.5.sp,
                                fontWeight = FontWeight.Bold,
                                color = if (comment.likedByMe) DetailColors.GreenDeep else DetailColors.Muted,
                                fontFamily = ManropeFamily
                            )
                        }
                        Text(
                            text = "Balas",
                            fontSize = 12.5.sp,
                            fontWeight = FontWeight.Bold,
                            color = DetailColors.Muted,
                            fontFamily = ManropeFamily,
                            modifier = Modifier
                                .clip(RoundedCornerShape(8.dp))
                                .clickable(onClick = onReply)
                                .padding(horizontal = 10.dp, vertical = 10.dp)
                        )
                        Spacer(Modifier.weight(1f))
                        Text(
                            text = buildString {
                                append(relativeTimeId(comment.createdAt))
                                if (comment.editedAt != null) append(" · diedit")
                            },
                            fontSize = 12.sp,
                            color = DetailColors.Muted,
                            fontFamily = ManropeFamily
                        )
                        Box(
                            Modifier
                                .size(width = 36.dp, height = 40.dp)
                                .clip(RoundedCornerShape(8.dp))
                                .clickable(onClick = onMenu),
                            contentAlignment = Alignment.CenterEnd
                        ) {
                            Icon(
                                imageVector = Icons.Filled.MoreVert,
                                contentDescription = "Menu komentar",
                                tint = DetailColors.Muted,
                                modifier = Modifier.size(18.dp)
                            )
                        }
                    }
                }
            }
        }
    }
}

private val LevelAvatarPalette = listOf(
    Color(0xFFE8F0E9),
    Color(0xFFF0E6DA),
    Color(0xFFE3E8F0),
    Color(0xFFEFE3E8),
    Color(0xFFE6EAD8)
)

/** Kumpulan emoji cepat untuk komentar & balasan. */
val COMMENT_EMOJIS = listOf(
    "\uD83D\uDE00", "\uD83D\uDE04", "\uD83D\uDE0D", "\uD83E\uDD29", "\uD83D\uDE02",
    "\uD83E\uDD70\uFE0F", "\uD83D\uDE22", "\uD83D\uDE2E", "\uD83E\uDD14", "\uD83D\uDC4D",
    "\uD83D\uDC4F", "\uD83D\uDE4C", "\uD83D\uDD25", "\u2764\uFE0F", "\u2728", "\uD83D\uDCDA",
    "\uD83C\uDF89", "\uD83D\uDCA1"
)

/** Baris emoji ringkas yang menyisipkan karakter ke akhir teks komentar. */
@Composable
fun EmojiPickerRow(
    onPick: (String) -> Unit,
    modifier: Modifier = Modifier
) {
    LazyRow(
        modifier
            .fillMaxWidth()
            .padding(top = 4.dp),
        horizontalArrangement = Arrangement.spacedBy(4.dp)
    ) {
        items(COMMENT_EMOJIS) { emoji ->
            Box(
                Modifier
                    .size(36.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable { onPick(emoji) },
                contentAlignment = Alignment.Center
            ) {
                Text(text = emoji, fontSize = 20.sp)
            }
        }
    }
}

/** Kotak balasan di bawah komentar. */
@Composable
fun ReplyBox(
    meInitials: String,
    value: String,
    onValueChange: (String) -> Unit,
    placeholder: String,
    busy: Boolean,
    onCancel: () -> Unit,
    onSend: () -> Unit,
    meAvatarUrl: String? = null
) {
    var showEmoji by remember { mutableStateOf(false) }
    Column(Modifier.fillMaxWidth().padding(start = 44.dp, top = 2.dp, bottom = 12.dp)) {
        Row {
            DetailAvatar(
                imageUrl = meAvatarUrl,
                initials = meInitials,
                size = 28.dp,
                fontSize = 10.sp,
                background = DetailColors.GreenSoft
            )
            Spacer(Modifier.width(8.dp))
            DetailTextField(
                value = value,
                onValueChange = onValueChange,
                placeholder = placeholder,
                modifier = Modifier.weight(1f),
                minLines = 2,
                maxLines = 4,
                radius = 10.dp,
                verticalPadding = 9.dp
            )
        }
        Row(
            Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.End,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                Modifier
                    .size(36.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable { showEmoji = !showEmoji },
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = Icons.Outlined.EmojiEmotions,
                    contentDescription = "Sisipkan emoji",
                    tint = if (showEmoji) DetailColors.GreenDeep else DetailColors.Muted,
                    modifier = Modifier.size(20.dp)
                )
            }
            Spacer(Modifier.weight(1f))
            Text(
                text = "Batal",
                fontSize = 13.5.sp,
                fontWeight = FontWeight.Bold,
                color = DetailColors.Muted,
                fontFamily = ManropeFamily,
                modifier = Modifier
                    .clip(RoundedCornerShape(10.dp))
                    .clickable(onClick = onCancel)
                    .padding(horizontal = 14.dp, vertical = 10.dp)
            )
            Spacer(Modifier.width(8.dp))
            val enabled = value.trim().isNotEmpty() && !busy
            Row(
                Modifier
                    .clip(RoundedCornerShape(10.dp))
                    .background(if (enabled) DetailColors.Green else DetailColors.DisabledBg)
                    .clickable(enabled = enabled, onClick = onSend)
                    .padding(horizontal = 16.dp, vertical = 10.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                if (busy) {
                    ButtonSpinner(size = 14.dp)
                    Spacer(Modifier.width(8.dp))
                }
                Text(
                    text = if (busy) "Mengirim" else "Kirim",
                    fontSize = 13.5.sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = if (enabled) Color.White else DetailColors.DisabledFg,
                    fontFamily = ManropeFamily
                )
            }
        }
        if (showEmoji) {
            EmojiPickerRow(onPick = { onValueChange(value + it) })
        }
    }
}

/** Tombol composer ringkas (collapsed). */
@Composable
fun ComposerTrigger(
    meInitials: String,
    hint: String,
    locked: Boolean,
    onClick: () -> Unit,
    meAvatarUrl: String? = null
) {
    Row(
        Modifier
            .fillMaxWidth()
            .height(48.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(DetailColors.Surface)
            .border(1.dp, DetailColors.Control, RoundedCornerShape(12.dp))
            .clickable(onClick = onClick)
            .padding(start = 8.dp, end = 14.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        DetailAvatar(
            imageUrl = meAvatarUrl,
            initials = meInitials,
            size = 32.dp,
            fontSize = 11.sp
        )
        Spacer(Modifier.width(10.dp))
        Text(
            text = hint,
            fontSize = 14.sp,
            color = DetailColors.Muted,
            fontFamily = ManropeFamily,
            maxLines = 1,
            overflow = androidx.compose.ui.text.style.TextOverflow.Ellipsis,
            modifier = Modifier.weight(1f)
        )
        if (locked) {
            Icon(
                imageVector = Icons.Outlined.Lock,
                contentDescription = null,
                tint = DetailColors.Muted,
                modifier = Modifier.size(16.dp)
            )
        }
    }
}

/** State kosong diskusi. */
@Composable
fun CommentsEmptyState(
    ctaLabel: String,
    onCta: () -> Unit
) {
    Column(
        Modifier.fillMaxWidth().padding(start = 12.dp, end = 12.dp, top = 30.dp, bottom = 4.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            Modifier.size(48.dp).background(DetailColors.GreenSoft, CircleShape),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Outlined.ChatBubbleOutline,
                contentDescription = null,
                tint = DetailColors.GreenDeep,
                modifier = Modifier.size(22.dp)
            )
        }
        Spacer(Modifier.height(14.dp))
        Text(
            text = "Belum ada diskusi tentang buku ini.",
            style = DetailText.EmptyStateTitle,
            textAlign = androidx.compose.ui.text.style.TextAlign.Center
        )
        Spacer(Modifier.height(6.dp))
        Text(
            text = "Jadilah pembaca pertama yang berbagi pendapat.",
            style = DetailText.BodySmall,
            textAlign = androidx.compose.ui.text.style.TextAlign.Center
        )
        Spacer(Modifier.height(14.dp))
        Box(
            Modifier
                .clip(RoundedCornerShape(10.dp))
                .border(1.5.dp, DetailColors.Green, RoundedCornerShape(10.dp))
                .clickable(onClick = onCta)
                .padding(horizontal = 20.dp, vertical = 12.dp)
        ) {
            Text(
                text = ctaLabel,
                fontSize = 14.sp,
                fontWeight = FontWeight.Bold,
                color = DetailColors.GreenDeep,
                fontFamily = ManropeFamily
            )
        }
    }
}

/** Skeleton daftar komentar. */
@Composable
fun CommentsSkeleton() {
    val alpha = rememberPulseAlpha()
    Column(Modifier.padding(top = 22.dp), verticalArrangement = Arrangement.spacedBy(24.dp)) {
        repeat(3) {
            Row {
                SkeletonBox(Modifier.size(36.dp), radius = 18.dp, alpha = alpha)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f).padding(top = 4.dp), verticalArrangement = Arrangement.spacedBy(9.dp)) {
                    SkeletonBox(Modifier.fillMaxWidth(0.45f).height(12.dp), radius = 3.dp, alpha = alpha)
                    SkeletonBox(Modifier.fillMaxWidth().height(12.dp), radius = 3.dp, alpha = alpha)
                    SkeletonBox(Modifier.fillMaxWidth(0.7f).height(12.dp), radius = 3.dp, alpha = alpha)
                }
            }
        }
    }
}

/** Format 1 desimal dengan koma, mengikuti `fmt()` prototipe. */
fun formatOneDecimal(value: Double): String =
    String.format(Locale.US, "%.1f", value).replace('.', ',')

/** Teks "N rating". */
fun ratingsCountLabel(count: Int): String = "$count rating"

/** Menyusun teks rating + badge kecil sebagai satu baris. */
@Composable
fun RatingBadgeText(rating: Double) {
    Text(
        text = buildAnnotatedString {
            withStyle(SpanStyle(fontStyle = FontStyle.Italic)) { append("") }
            append(formatOneDecimal(rating))
        },
        fontSize = 12.5.sp,
        fontWeight = FontWeight.Bold,
        color = DetailColors.StarText,
        fontFamily = ManropeFamily
    )
}
