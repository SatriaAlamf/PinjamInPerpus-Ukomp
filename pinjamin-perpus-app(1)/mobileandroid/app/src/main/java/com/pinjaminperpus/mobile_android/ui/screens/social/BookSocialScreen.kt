package com.pinjaminperpus.mobile_android.ui.screens.social

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Flag
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.filled.FavoriteBorder
import androidx.compose.material.icons.filled.Reply
import androidx.compose.material.icons.filled.Star
import androidx.compose.material.icons.filled.StarHalf
import androidx.compose.material.icons.filled.StarOutline
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.ui.components.social.ReportDialog
import com.pinjaminperpus.mobile_android.data.remote.response.BookCommentResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RatingSummaryResponse
import com.pinjaminperpus.mobile_android.ui.components.social.SocialAvatar
import com.pinjaminperpus.mobile_android.ui.components.social.SocialEmptyState
import com.pinjaminperpus.mobile_android.ui.components.social.SocialErrorState
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import com.pinjaminperpus.mobile_android.ui.theme.Warning
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookCommentsViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookRatingViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookRatingUiState

/* ==================== RATING: RINGKASAN + BOTTOM SHEET ==================== */

/**
 * Baris ringkasan rating untuk tab Komentar di Detail Buku:
 * rata-rata komunitas + rating saya + tombol Beri/Ubah Rating (membuka bottom sheet).
 */
@Composable
internal fun RatingSummaryBar(
    state: BookRatingUiState,
    onOpenRating: () -> Unit
) {
    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 8.dp),
        shape = RoundedCornerShape(16.dp),
        color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.4f)
    ) {
        Row(
            modifier = Modifier.padding(16.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Column {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        String.format("%.1f", state.summary.averageRating),
                        style = MaterialTheme.typography.titleLarge,
                        fontWeight = FontWeight.Bold
                    )
                    Spacer(Modifier.width(6.dp))
                    Icon(Icons.Filled.Star, contentDescription = null, tint = Warning, modifier = Modifier.size(18.dp))
                }
                Text(
                    "${state.summary.ratingsCount} orang memberikan rating",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }

            Spacer(Modifier.weight(1f))

            if (state.mine.canRate) {
                Column(horizontalAlignment = Alignment.End) {
                    Text(
                        "Rating Saya",
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                    Text(
                        state.mine.myRating?.let { String.format("%.1f", it) } ?: "-",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold
                    )
                    TextButton(onClick = onOpenRating, enabled = !state.submitting) {
                        Text(if (state.mine.myRating != null) "Ubah Rating" else "Beri Rating")
                    }
                }
            } else {
                Text(
                    "Rating hanya\nuntuk member",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }
    }
}

/**
 * Popup rating (bottom sheet): pilih 0,5-5 bintang tanpa teks,
 * simpan/ubah/hapus — pengguna tetap berada di Detail Buku.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun RatingBottomSheet(
    state: BookRatingUiState,
    onDismiss: () -> Unit,
    onSave: (Double) -> Unit,
    onDelete: () -> Unit
) {
    var draft by remember { mutableStateOf(state.mine.myRating ?: 0.0) }

    // Sinkronkan draft saat sheet dibuka / rating berubah
    LaunchedEffect(state.mine.myRating) {
        draft = state.mine.myRating ?: 0.0
    }

    ModalBottomSheet(onDismissRequest = onDismiss) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 24.dp)
                .padding(bottom = 32.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Text("Beri Rating", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Spacer(Modifier.height(4.dp))
            Text(
                "Bagaimana penilaianmu terhadap buku ini?",
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
            Spacer(Modifier.height(20.dp))

            RatingStars(
                value = draft,
                enabled = !state.submitting,
                onSelect = { draft = it },
                size = 40.dp
            )

            Spacer(Modifier.height(8.dp))
            Text(
                if (draft > 0.0) String.format("%.1f", draft) else "Pilih nilai",
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.Bold,
                color = if (draft > 0.0) Warning else MaterialTheme.colorScheme.onSurfaceVariant
            )

            Spacer(Modifier.height(20.dp))

            Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                OutlinedButton(
                    onClick = onDismiss,
                    enabled = !state.submitting
                ) { Text("Batal") }

                if (state.mine.myRating != null) {
                    OutlinedButton(
                        onClick = { onDelete() },
                        enabled = !state.submitting
                    ) { Text("Hapus") }
                }

                Button(
                    onClick = { onSave(draft) },
                    enabled = draft in 0.5..5.0 && !state.submitting,
                    colors = ButtonDefaults.buttonColors(containerColor = Primary)
                ) {
                    if (state.submitting) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(16.dp),
                            strokeWidth = 2.dp,
                            color = MaterialTheme.colorScheme.onPrimary
                        )
                    } else {
                        Text(if (state.mine.myRating != null) "Simpan Perubahan" else "Simpan Rating")
                    }
                }
            }
        }
    }
}


/* ==================== RATING STARS (SETENGAH BINTANG) ==================== */

/**
 * Kontrol bintang dengan ketukan setengah (0,5 langkah) — dipakai
 * RatingBottomSheet dan pratinjau nilai.
 */
@Composable
internal fun RatingStars(
    value: Double,
    enabled: Boolean,
    onSelect: (Double) -> Unit,
    size: androidx.compose.ui.unit.Dp = 32.dp
) {
    Row {
        for (index in 1..5) {
            Box(modifier = Modifier.size(size)) {
                val icon: ImageVector = when {
                    value >= index -> Icons.Filled.Star
                    value >= index - 0.5 -> Icons.Filled.StarHalf
                    else -> Icons.Filled.StarOutline
                }

                Icon(
                    imageVector = icon,
                    contentDescription = null,
                    tint = Warning,
                    modifier = Modifier.fillMaxSize()
                )

                if (enabled) {
                    Row(modifier = Modifier.matchParentSize()) {
                        Box(
                            modifier = Modifier
                                .weight(1f)
                                .fillMaxHeight()
                                .clickable { onSelect(index - 0.5) }
                        )
                        Box(
                            modifier = Modifier
                                .weight(1f)
                                .fillMaxHeight()
                                .clickable { onSelect(index.toDouble()) }
                        )
                    }
                }
            }
        }
    }
}

/* ==================== COMMENTS TAB ==================== */

@Composable
internal fun CommentsTab(
    state: com.pinjaminperpus.mobile_android.ui.viewmodel.BookCommentsUiState,
    isMember: Boolean,
    onPost: (String, Boolean) -> Unit,
    onStartReply: (Int) -> Unit,
    onCancelReply: () -> Unit,
    onReply: (Int, String, Boolean) -> Unit,
    onToggleLike: (BookCommentResponse) -> Unit,
    onDelete: (Int) -> Unit,
    onSortChange: (String) -> Unit,
    onLoadMore: () -> Unit,
    onRetry: () -> Unit,
    onOpenReport: (Int) -> Unit = {},
    onDismissReport: () -> Unit = {},
    onSubmitReport: (String, String?) -> Unit = { _, _ -> }
) {
    var draft by remember { mutableStateOf("") }
    var spoiler by remember { mutableStateOf(false) }
    var replyDraft by remember { mutableStateOf("") }

    Column(modifier = Modifier.fillMaxSize()) {
        if (isMember) {
            Column(modifier = Modifier.padding(16.dp)) {
                OutlinedTextField(
                    value = draft,
                    onValueChange = { if (it.length <= 2000) draft = it },
                    placeholder = { Text("Tulis komentar…") },
                    minLines = 2,
                    maxLines = 4,
                    modifier = Modifier.fillMaxWidth()
                )
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Text("Spoiler", style = MaterialTheme.typography.labelMedium)
                    Switch(checked = spoiler, onCheckedChange = { spoiler = it })
                    Spacer(Modifier.weight(1f))
                    Button(
                        onClick = {
                            onPost(draft, spoiler)
                            draft = ""
                            spoiler = false
                        },
                        enabled = draft.trim().isNotEmpty() && !state.posting,
                        colors = ButtonDefaults.buttonColors(containerColor = Primary)
                    ) {
                        if (state.posting) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(16.dp),
                                strokeWidth = 2.dp,
                                color = MaterialTheme.colorScheme.onPrimary
                            )
                        } else {
                            Icon(Icons.AutoMirrored.Filled.Send, contentDescription = null, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Kirim")
                        }
                    }
                }
            }
        } else {
            Surface(
                modifier = Modifier.padding(16.dp),
                shape = RoundedCornerShape(12.dp),
                color = MaterialTheme.colorScheme.secondaryContainer
            ) {
                Text(
                    "Hanya anggota aktif yang dapat berkomentar.",
                    style = MaterialTheme.typography.bodySmall,
                    modifier = Modifier.padding(12.dp)
                )
            }
        }

        Row(
            modifier = Modifier.padding(horizontal = 16.dp),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            FilterChip(
                selected = state.sort == "recent",
                onClick = { onSortChange("recent") },
                label = { Text("Terbaru") }
            )
            FilterChip(
                selected = state.sort == "top",
                onClick = { onSortChange("top") },
                label = { Text("Terpopuler") }
            )
        }

        when {
            state.loading && state.items.isEmpty() -> {
                Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Primary)
                }
            }

            state.items.isEmpty() -> {
                SocialEmptyState(
                    title = "Belum ada komentar",
                    description = "Jadilah yang pertama membahas buku ini."
                )
            }

            else -> {
                LazyColumn(modifier = Modifier.fillMaxSize()) {
                    items(state.items, key = { it.id }) { comment ->
                        CommentRow(
                            comment = comment,
                            busy = state.busyCommentId == comment.id,
                            replying = state.replyingTo == comment.id,
                            replyDraft = replyDraft,
                            onReplyDraftChange = { replyDraft = it },
                            onToggleLike = { onToggleLike(comment) },
                            onStartReply = { onStartReply(comment.id) },
                            onCancelReply = { onCancelReply(); replyDraft = "" },
                            onSendReply = {
                                onReply(comment.id, replyDraft, false)
                                replyDraft = ""
                            },
                            onDelete = { onDelete(comment.id) },
                            onReport = { onOpenReport(comment.id) }
                        )
                        HorizontalDivider(modifier = Modifier.padding(horizontal = 16.dp))
                    }

                    if (state.page < state.lastPage) {
                        item {
                            Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
                                OutlinedButton(onClick = onLoadMore) { Text("Muat lebih banyak") }
                            }
                        }
                    }
                }
            }
        }

        if (state.reportTargetId != null && state.reportReasons.isNotEmpty()) {
            ReportDialog(
                reasons = state.reportReasons,
                submitting = state.reporting,
                onDismiss = onDismissReport,
                onSubmit = onSubmitReport
            )
        }
    }
}

@Composable
private fun CommentRow(
    comment: BookCommentResponse,
    busy: Boolean,
    replying: Boolean,
    replyDraft: String,
    onReplyDraftChange: (String) -> Unit,
    onToggleLike: () -> Unit,
    onStartReply: () -> Unit,
    onCancelReply: () -> Unit,
    onSendReply: () -> Unit,
    onDelete: () -> Unit,
    onReport: () -> Unit = {}
) {
    var revealed by remember { mutableStateOf(!comment.isSpoiler) }

    Column(modifier = Modifier.padding(horizontal = 16.dp, vertical = 12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            SocialAvatar(comment.author.avatarUrl, comment.author.displayName, size = 32.dp)
            Spacer(Modifier.width(8.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        comment.author.displayName,
                        style = MaterialTheme.typography.labelLarge,
                        fontWeight = FontWeight.SemiBold,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    if (comment.author.badgeRating != null) {
                        Spacer(Modifier.width(6.dp))
                        Icon(Icons.Filled.Star, contentDescription = null, tint = Warning, modifier = Modifier.size(12.dp))
                        Text(
                            String.format("%.1f", comment.author.badgeRating),
                            style = MaterialTheme.typography.labelSmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                }
                Text(
                    "@${comment.author.username ?: "-"}",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
            if (comment.isMine) {
                IconButton(onClick = onDelete, enabled = !busy) {
                    Icon(
                        Icons.Default.Delete,
                        contentDescription = "Hapus komentar",
                        tint = MaterialTheme.colorScheme.onSurfaceVariant,
                        modifier = Modifier.size(18.dp)
                    )
                }
            } else {
                IconButton(onClick = onReport, enabled = !busy) {
                    Icon(
                        Icons.Default.Flag,
                        contentDescription = "Laporkan komentar",
                        tint = MaterialTheme.colorScheme.onSurfaceVariant,
                        modifier = Modifier.size(18.dp)
                    )
                }
            }
        }

        Spacer(Modifier.height(6.dp))

        if (comment.isSpoiler && !revealed) {
            TextButton(onClick = { revealed = true }) {
                Text("Mengandung spoiler — ketuk untuk menampilkan")
            }
        } else {
            Text(comment.body, style = MaterialTheme.typography.bodyMedium)
        }

        Row(verticalAlignment = Alignment.CenterVertically) {
            TextButton(onClick = onToggleLike, enabled = !busy) {
                Icon(
                    imageVector = if (comment.likedByMe) Icons.Filled.Favorite else Icons.Filled.FavoriteBorder,
                    contentDescription = null,
                    modifier = Modifier.size(16.dp),
                    tint = if (comment.likedByMe) Primary else MaterialTheme.colorScheme.onSurfaceVariant
                )
                Spacer(Modifier.width(4.dp))
                Text(comment.likedCount.toString(), style = MaterialTheme.typography.labelSmall)
            }

            if (comment.repliesCount == 0 || comment.id != 0) {
                TextButton(onClick = onStartReply, enabled = !busy) {
                    Icon(Icons.Default.Reply, contentDescription = null, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(4.dp))
                    Text("Balas", style = MaterialTheme.typography.labelSmall)
                }
            }

            if (comment.repliesCount > 0) {
                Text(
                    "${comment.repliesCount} balasan",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }

        comment.repliesPreview.forEach { reply ->
            Row(
                modifier = Modifier
                    .padding(start = 24.dp, top = 4.dp),
                verticalAlignment = Alignment.Top
            ) {
                SocialAvatar(reply.author.avatarUrl, reply.author.displayName, size = 24.dp)
                Spacer(Modifier.width(8.dp))
                Column {
                    Text(
                        reply.author.displayName,
                        style = MaterialTheme.typography.labelSmall,
                        fontWeight = FontWeight.SemiBold
                    )
                    Text(reply.body, style = MaterialTheme.typography.bodySmall)
                }
            }
        }

        if (replying) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(top = 8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                OutlinedTextField(
                    value = replyDraft,
                    onValueChange = onReplyDraftChange,
                    placeholder = { Text("Balas komentar…") },
                    singleLine = true,
                    modifier = Modifier.weight(1f)
                )
                IconButton(onClick = onSendReply, enabled = replyDraft.trim().isNotEmpty() && !busy) {
                    Icon(Icons.AutoMirrored.Filled.Send, contentDescription = "Kirim balasan")
                }
                TextButton(onClick = onCancelReply) { Text("Batal") }
            }
        }
    }
}
