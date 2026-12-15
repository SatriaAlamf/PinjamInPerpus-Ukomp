package com.pinjaminperpus.mobile_android.ui.screens.detail

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.outlined.EmojiEmotions
import androidx.compose.material.icons.outlined.MenuBook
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
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookCommentResponse
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.*
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookCommentsUiState

// ====================================================================================
// TAB KOMENTAR
// ====================================================================================

/**
 * Backend menghilangkan key `replies_preview` saat kosong, sehingga Gson dapat
 * menulis null pada field yang bertipe non-null. Helper ini menjaga komposisi
 * tetap aman tanpa mengubah DTO bersama.
 */
private fun BookCommentResponse.previewReplies(): List<BookCommentResponse> =
    (repliesPreview as List<BookCommentResponse>?) ?: emptyList()

@Composable
fun CommentsSection(
    state: BookCommentsUiState,
    isMember: Boolean,
    access: DetailAccess,
    meInitials: String,
    editingId: Int?,
    editText: String,
    replyTargetId: Int?,
    replyText: String,
    onEditChange: (String) -> Unit,
    onEditSave: () -> Unit,
    onEditCancel: () -> Unit,
    onReplyChange: (String) -> Unit,
    onReplySend: () -> Unit,
    onReplyCancel: () -> Unit,
    onOpenComposer: () -> Unit,
    onToggleLike: (BookCommentResponse) -> Unit,
    onReply: (BookCommentResponse) -> Unit,
    onMenu: (BookCommentResponse) -> Unit,
    onOpenProfile: (BookCommentResponse) -> Unit,
    meAvatarUrl: String? = null,
    myUserId: Int? = null
) {
    val hint = when (access) {
        DetailAccess.Member -> "Bagaimana pendapatmu tentang buku ini?"
        DetailAccess.Anonymous -> "Masuk untuk ikut berdiskusi"
        DetailAccess.Guest -> "Aktifkan keanggotaan untuk berkomentar"
    }
    val emptyCta = when (access) {
        DetailAccess.Member -> "Tulis Komentar"
        DetailAccess.Anonymous -> "Masuk untuk Berkomentar"
        DetailAccess.Guest -> "Aktifkan Keanggotaan"
    }

    Column(Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, top = 20.dp)) {
        ComposerTrigger(
            meInitials = if (isMember) meInitials else "?",
            hint = hint,
            locked = !isMember,
            onClick = onOpenComposer,
            meAvatarUrl = if (isMember) meAvatarUrl else null
        )

        when {
            state.loading -> CommentsSkeleton()
            state.items.isEmpty() -> CommentsEmptyState(
                ctaLabel = emptyCta,
                onCta = onOpenComposer
            )
            else -> Column(Modifier.padding(top = 2.dp)) {
                state.items.forEachIndexed { index, comment ->
                    CommentRow(
                        comment = comment,
                        isReply = false,
                        isFirst = index == 0,
                        editing = editingId == comment.id,
                        editText = editText,
                        onEditChange = onEditChange,
                        onEditSave = onEditSave,
                        onEditCancel = onEditCancel,
                        onOpenProfile = { onOpenProfile(comment) },
                        onToggleLike = { onToggleLike(comment) },
                        onReply = { onReply(comment) },
                        onMenu = { onMenu(comment) },
                        myUserId = myUserId,
                        myAvatarUrl = meAvatarUrl
                    )

                    if (replyTargetId == comment.id) {
                        ReplyBox(
                            meInitials = meInitials,
                            value = replyText,
                            onValueChange = onReplyChange,
                            placeholder = "Balas @${comment.author.username ?: comment.author.displayName}…",
                            busy = state.busyCommentId == comment.id,
                            onCancel = onReplyCancel,
                            onSend = onReplySend,
                            meAvatarUrl = meAvatarUrl
                        )
                    }

                    (comment.previewReplies()).forEach { reply ->
                        CommentRow(
                            comment = reply,
                            isReply = true,
                            isFirst = false,
                            editing = editingId == reply.id,
                            editText = editText,
                            onEditChange = onEditChange,
                            onEditSave = onEditSave,
                            onEditCancel = onEditCancel,
                            onOpenProfile = { onOpenProfile(reply) },
                            onToggleLike = { onToggleLike(reply) },
                            onReply = { onReply(reply) },
                            onMenu = { onMenu(reply) },
                            myUserId = myUserId,
                            myAvatarUrl = meAvatarUrl
                        )
                        if (replyTargetId == reply.id) {
                            ReplyBox(
                                meInitials = meInitials,
                                value = replyText,
                                onValueChange = onReplyChange,
                                placeholder = "Balas @${reply.author.username ?: reply.author.displayName}…",
                                busy = state.busyCommentId == reply.id,
                                onCancel = onReplyCancel,
                                onSend = onReplySend,
                                meAvatarUrl = meAvatarUrl
                            )
                        }
                    }
                }
            }
        }
    }
}

// ====================================================================================
// CAROUSEL BUKU
// ====================================================================================

@Composable
fun CarouselSection(
    title: String,
    subtitle: String?,
    books: List<BookResponse>,
    onOpenBook: (Int) -> Unit
) {
    val baseUrl = remember { ApiConfig.getStorageBaseUrl() }
    Column(Modifier.fillMaxWidth().padding(top = 34.dp)) {
        Column(Modifier.padding(horizontal = 20.dp)) {
            Text(title, style = DetailText.SectionTitle)
            if (subtitle != null) {
                Spacer(Modifier.height(4.dp))
                Text(subtitle, style = DetailText.LabelSmall)
            }
        }
        LazyRow(
            contentPadding = PaddingValues(start = 20.dp, end = 20.dp, top = 16.dp, bottom = 4.dp),
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            items(books, key = { it.id }) { item ->
                CarouselCard(
                    book = item,
                    coverUrl = item.getCoverUrl(baseUrl),
                    onClick = { onOpenBook(item.id) }
                )
            }
        }
    }
}

@Composable
private fun CarouselCard(
    book: BookResponse,
    coverUrl: String?,
    onClick: () -> Unit
) {
    Column(
        Modifier
            .width(104.dp)
            .clip(RoundedCornerShape(6.dp))
            .clickable(onClick = onClick)
    ) {
        MiniCover(book = book, coverUrl = coverUrl)
        Spacer(Modifier.height(9.dp))
        Text(
            text = book.title,
            fontSize = 13.sp,
            fontWeight = FontWeight.Bold,
            lineHeight = 17.sp,
            color = DetailColors.Ink,
            fontFamily = ManropeFamily,
            maxLines = 2,
            overflow = TextOverflow.Ellipsis
        )
        Spacer(Modifier.height(2.dp))
        Text(
            text = book.author,
            fontSize = 12.sp,
            color = DetailColors.Muted,
            fontFamily = ManropeFamily,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
        val rating = book.averageRating ?: 0f
        if (rating > 0f) {
            Spacer(Modifier.height(3.dp))
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(3.dp)
            ) {
                DetailStarSolid(size = 12.dp)
                Text(
                    text = formatOneDecimal(rating.toDouble()),
                    fontSize = 12.sp,
                    fontWeight = FontWeight.Bold,
                    color = DetailColors.Ink,
                    fontFamily = ManropeFamily
                )
            }
        }
    }
}

// ====================================================================================
// BAR PINJAM (sticky bawah)
// ====================================================================================

@Composable
fun BorrowBar(
    available: Int,
    total: Int,
    label: String,
    enabled: Boolean,
    busy: Boolean,
    onAvailableClick: () -> Unit,
    onBorrowClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Column(
        modifier
            .fillMaxWidth()
            .background(DetailColors.Paper)
            .navigationBarsPadding()
    ) {
        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
        Row(
            Modifier
                .fillMaxWidth()
                .height(72.dp)
                .padding(horizontal = 20.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            Row(
                Modifier
                    .clip(RoundedCornerShape(10.dp))
                    .clickable(onClick = onAvailableClick)
                    .padding(vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                Icon(
                    imageVector = Icons.Outlined.MenuBook,
                    contentDescription = "Lihat ketersediaan",
                    tint = if (available > 0) DetailColors.Green else DetailColors.MutedDeep,
                    modifier = Modifier.size(24.dp)
                )
                Column {
                    Text(
                        text = "$available/$total tersedia",
                        fontSize = 14.sp,
                        fontWeight = FontWeight.ExtraBold,
                        color = DetailColors.Ink,
                        fontFamily = ManropeFamily,
                        lineHeight = 17.sp
                    )
                    Text(
                        text = "Stok",
                        fontSize = 11.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = DetailColors.Muted,
                        fontFamily = ManropeFamily,
                        lineHeight = 14.sp
                    )
                }
            }

            Row(
                Modifier
                    .weight(1f)
                    .height(52.dp)
                    .clip(RoundedCornerShape(12.dp))
                    .background(if (enabled) DetailColors.Green else DetailColors.DisabledBg)
                    .clickable(enabled = enabled, onClick = onBorrowClick),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.Center
            ) {
                if (busy) {
                    ButtonSpinner()
                    Spacer(Modifier.width(10.dp))
                }
                Text(
                    text = if (busy) "Memproses…" else label,
                    fontSize = 15.5.sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = if (enabled) Color.White else DetailColors.Muted,
                    fontFamily = ManropeFamily,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }
        }
    }
}

// ====================================================================================
// COMPOSER TERDOK
// ====================================================================================

@Composable
fun DockedComposer(
    meInitials: String,
    meHandle: String,
    text: String,
    posting: Boolean,
    onTextChange: (String) -> Unit,
    onCancel: () -> Unit,
    onSend: () -> Unit,
    modifier: Modifier = Modifier,
    meAvatarUrl: String? = null
) {
    var showEmoji by remember { mutableStateOf(false) }
    val enabled = text.trim().isNotEmpty() && !posting
    Column(
        modifier
            .fillMaxWidth()
            .background(DetailColors.Paper)
            .navigationBarsPadding()
    ) {
        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
        Column(Modifier.padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 14.dp)) {
            Row(
                Modifier.fillMaxWidth().height(32.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(
                    text = "Komentar sebagai @$meHandle",
                    fontSize = 12.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = DetailColors.Muted,
                    fontFamily = ManropeFamily,
                    modifier = Modifier.weight(1f)
                )
                Box(
                    Modifier
                        .size(32.dp)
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
                Text(
                    text = "Batal",
                    fontSize = 13.sp,
                    fontWeight = FontWeight.Bold,
                    color = DetailColors.Muted,
                    fontFamily = ManropeFamily,
                    modifier = Modifier
                        .clip(RoundedCornerShape(8.dp))
                        .clickable(onClick = onCancel)
                        .padding(horizontal = 4.dp, vertical = 6.dp)
                )
            }
            Spacer(Modifier.height(4.dp))
            Row(verticalAlignment = Alignment.Bottom) {
                DetailAvatar(
                    imageUrl = meAvatarUrl,
                    initials = meInitials,
                    size = 36.dp,
                    fontSize = 12.sp
                )
                Spacer(Modifier.width(10.dp))
                DetailTextField(
                    value = text,
                    onValueChange = onTextChange,
                    placeholder = "Bagaimana pendapatmu tentang buku ini?",
                    modifier = Modifier.weight(1f),
                    minLines = 1,
                    maxLines = 4,
                    radius = 20.dp,
                    verticalPadding = 10.dp
                )
                Spacer(Modifier.width(10.dp))
                Box(
                    Modifier
                        .size(44.dp)
                        .clip(CircleShape)
                        .background(if (enabled) DetailColors.Green else DetailColors.DisabledBg)
                        .clickable(enabled = enabled, onClick = onSend),
                    contentAlignment = Alignment.Center
                ) {
                    if (posting) {
                        ButtonSpinner()
                    } else {
                        Icon(
                            imageVector = Icons.AutoMirrored.Filled.Send,
                            contentDescription = "Kirim komentar",
                            tint = if (enabled) Color.White else DetailColors.DisabledFg,
                            modifier = Modifier.size(20.dp)
                        )
                    }
                }
            }
            if (showEmoji) {
                EmojiPickerRow(onPick = { onTextChange(text + it) })
            }
        }
    }
}

// ====================================================================================
// DIALOG SUKSES PINJAM
// ====================================================================================

@Composable
fun BorrowSuccessDialog(
    bookTitle: String,
    message: String,
    onDismiss: () -> Unit
) {
    Dialog(onDismissRequest = onDismiss) {
        Column(
            Modifier
                .clip(RoundedCornerShape(18.dp))
                .background(DetailColors.Paper)
                .padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Box(
                Modifier.size(56.dp).background(DetailColors.GreenSoft, CircleShape),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = Icons.Outlined.MenuBook,
                    contentDescription = null,
                    tint = DetailColors.GreenDeep,
                    modifier = Modifier.size(26.dp)
                )
            }
            Spacer(Modifier.height(16.dp))
            Text(
                text = "Pengajuan Peminjaman Berhasil",
                style = DetailText.SheetTitle,
                fontSize = 20.sp
            )
            Spacer(Modifier.height(8.dp))
            Text(
                text = message,
                style = DetailText.BodySmall,
                fontSize = 14.sp,
                lineHeight = 21.sp
            )
            Spacer(Modifier.height(4.dp))
            Text(
                text = bookTitle,
                fontSize = 13.sp,
                fontWeight = FontWeight.Bold,
                color = DetailColors.Ink,
                fontFamily = ManropeFamily
            )
            Spacer(Modifier.height(18.dp))
            Box(
                Modifier
                    .fillMaxWidth()
                    .height(50.dp)
                    .clip(RoundedCornerShape(12.dp))
                    .background(DetailColors.Green)
                    .clickable(onClick = onDismiss),
                contentAlignment = Alignment.Center
            ) {
                Text(
                    "Lihat Riwayat",
                    fontSize = 15.sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = Color.White,
                    fontFamily = ManropeFamily
                )
            }
            Spacer(Modifier.height(6.dp))
            Text(
                "Tutup",
                fontSize = 14.sp,
                fontWeight = FontWeight.Bold,
                color = DetailColors.Muted,
                fontFamily = ManropeFamily,
                modifier = Modifier
                    .clip(RoundedCornerShape(10.dp))
                    .clickable(onClick = onDismiss)
                    .padding(horizontal = 16.dp, vertical = 10.dp)
            )
        }
    }
}
