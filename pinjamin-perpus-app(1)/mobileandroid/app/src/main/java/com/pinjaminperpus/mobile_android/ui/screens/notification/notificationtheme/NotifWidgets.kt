package com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme

import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.DoneAll
import androidx.compose.material.icons.filled.DeleteOutline
import androidx.compose.material.icons.filled.MoreVert
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material.icons.filled.NotificationsNone
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.SelectAll
import androidx.compose.material.icons.outlined.Tune
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse
import com.pinjaminperpus.mobile_android.data.remote.response.UnreadCountResponse

/**
 * Komponen visual halaman Notifikasi. Semua label dan angka berasal dari DTO
 * nyata (`NotificationResponse`, `UnreadCountResponse`) — tidak ada data contoh.
 */

// ==================== TOP BAR ====================

@Composable
fun NotifTopBar(
    unreadCount: Int,
    canManage: Boolean,
    selectionMode: Boolean,
    selectedCount: Int,
    allSelected: Boolean,
    onBack: (() -> Unit)? = null,
    onSettings: () -> Unit,
    onMarkAllRead: () -> Unit,
    onStartSelection: () -> Unit,
    onExitSelection: () -> Unit,
    onToggleSelectAll: () -> Unit,
    onDeleteSelected: () -> Unit,
    onMarkSelectedRead: () -> Unit,
    markSelectedEnabled: Boolean
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .height(64.dp)
            .background(NotifColors.Bg)
            .padding(start = 16.dp, end = 4.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        if (selectionMode) {
            IconButton(onClick = onExitSelection) {
                Icon(
                    Icons.Filled.Close,
                    contentDescription = "Keluar dari mode kelola",
                    tint = NotifColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
            Text(
                text = if (selectedCount == 0) "Pilih notifikasi" else "$selectedCount dipilih",
                style = NotifText.SummaryLabel,
                modifier = Modifier.weight(1f)
            )
            IconButton(onClick = onToggleSelectAll) {
                Icon(
                    Icons.Filled.SelectAll,
                    contentDescription = if (allSelected) "Batalkan pilih semua" else "Pilih semua",
                    tint = if (allSelected) NotifColors.Green else NotifColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
            IconButton(onClick = onMarkSelectedRead, enabled = markSelectedEnabled) {
                Icon(
                    Icons.Filled.DoneAll,
                    contentDescription = "Tandai dipilih sudah dibaca",
                    tint = if (markSelectedEnabled) NotifColors.Green else NotifColors.MutedSoft,
                    modifier = Modifier.size(22.dp)
                )
            }
            IconButton(onClick = onDeleteSelected, enabled = selectedCount > 0) {
                Icon(
                    Icons.Filled.DeleteOutline,
                    contentDescription = "Hapus yang dipilih",
                    tint = if (selectedCount > 0) NotifColors.Danger else NotifColors.MutedSoft,
                    modifier = Modifier.size(22.dp)
                )
            }
        } else {
            if (onBack != null) {
                IconButton(onClick = onBack) {
                    Icon(
                        Icons.AutoMirrored.Filled.ArrowBack,
                        contentDescription = "Kembali",
                        tint = NotifColors.Body,
                        modifier = Modifier.size(22.dp)
                    )
                }
            }
            Text(
                text = "Notifikasi",
                style = NotifText.PageTitle,
                modifier = Modifier.weight(1f)
            )
            if (canManage) {
                TextButton(onClick = onStartSelection) {
                    Text("Kelola", style = NotifText.Segmented.copy(color = NotifColors.GreenText))
                }
            }
            IconButton(onClick = onMarkAllRead, enabled = unreadCount > 0) {
                Icon(
                    Icons.Filled.DoneAll,
                    contentDescription = "Tandai semua sudah dibaca",
                    tint = if (unreadCount > 0) NotifColors.Green else NotifColors.MutedSoft,
                    modifier = Modifier.size(22.dp)
                )
            }
            IconButton(onClick = onSettings) {
                Icon(
                    Icons.Outlined.Tune,
                    contentDescription = "Pengaturan notifikasi",
                    tint = NotifColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
        }
    }
    Box(Modifier.fillMaxWidth().height(1.dp).background(NotifColors.Line))
}

// ==================== RINGKASAN ====================

/**
 * Ringkasan kecil di atas daftar. Angka `unread_count` berasal dari
 * `GET mobile/notifications/unread-count`; ketika nol, teks berubah menjadi
 * pesan positif (bukan menampilkan "0" besar).
 */
@Composable
fun NotifSummary(unreadCount: Int, total: Int) {
    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 16.dp, end = 16.dp, top = 12.dp),
        shape = RoundedCornerShape(14.dp),
        color = NotifColors.White,
        border = BorderStroke(1.dp, NotifColors.Line)
    ) {
        Row(
            modifier = Modifier.padding(horizontal = 14.dp, vertical = 14.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            if (unreadCount > 0) {
                Column(Modifier.weight(1f)) {
                    Text("RINGKASAN", style = NotifText.Kicker.copy(letterSpacing = 0.7.sp))
                    Spacer(Modifier.height(6.dp))
                    Row {
                        Text("$unreadCount", style = NotifText.SummaryNumber)
                        Spacer(Modifier.width(8.dp))
                        Text(
                            "aktivitas belum dibaca",
                            style = NotifText.SummaryBody.copy(color = NotifColors.Body),
                            modifier = Modifier.align(Alignment.Bottom).padding(bottom = 3.dp)
                        )
                    }
                    Spacer(Modifier.height(4.dp))
                    Text(
                        "Buka satu per satu atau pakai Kelola untuk membereskan sekaligus.",
                        style = NotifText.SummaryBody
                    )
                }
                Box(
                    modifier = Modifier
                        .size(44.dp)
                        .clip(CircleShape)
                        .background(NotifColors.GreenTint),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        Icons.Filled.Notifications,
                        contentDescription = null,
                        tint = NotifColors.GreenText,
                        modifier = Modifier.size(22.dp)
                    )
                }
            } else {
                Box(
                    modifier = Modifier
                        .size(40.dp)
                        .clip(CircleShape)
                        .background(NotifColors.GreenTint),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        Icons.Filled.CheckCircle,
                        contentDescription = null,
                        tint = NotifColors.GreenText,
                        modifier = Modifier.size(20.dp)
                    )
                }
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text("Semua sudah dibaca", style = NotifText.SummaryLabel)
                    Spacer(Modifier.height(3.dp))
                    Text(
                        if (total > 0) "$total aktivitas tersimpan di riwayat notifikasi."
                        else "Kamu sudah mengikuti semua aktivitas. Notifikasi baru muncul di sini.",
                        style = NotifText.SummaryBody
                    )
                }
            }
        }
    }
}

// ==================== FILTER ====================

@Composable
fun NotifStatusTabs(
    unreadOnly: Boolean,
    unreadCount: Int,
    onChange: (Boolean) -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 8.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(NotifColors.LineSoft)
            .padding(3.dp),
        horizontalArrangement = Arrangement.spacedBy(3.dp)
    ) {
        StatusTab(
            label = "Semua",
            count = null,
            active = !unreadOnly,
            modifier = Modifier.weight(1f)
        ) { onChange(false) }
        StatusTab(
            label = "Belum dibaca",
            count = unreadCount,
            active = unreadOnly,
            modifier = Modifier.weight(1f)
        ) { onChange(true) }
    }
}

@Composable
private fun StatusTab(
    label: String,
    count: Int?,
    active: Boolean,
    modifier: Modifier = Modifier,
    onClick: () -> Unit
) {
    Row(
        modifier = modifier
            .height(34.dp)
            .clip(RoundedCornerShape(9.dp))
            .background(if (active) NotifColors.White else NotifColors.LineSoft)
            .then(if (active) Modifier.border(1.dp, NotifColors.Line, RoundedCornerShape(9.dp)) else Modifier)
            .clickable(onClick = onClick),
        horizontalArrangement = Arrangement.Center,
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(label, style = if (active) NotifText.SegmentedActive else NotifText.Segmented)
        if (count != null && count > 0) {
            Spacer(Modifier.width(6.dp))
            Surface(shape = RoundedCornerShape(8.dp), color = NotifColors.GreenTint) {
                Text(
                    text = if (count > 99) "99+" else "$count",
                    style = NotifText.ChipCount,
                    modifier = Modifier.padding(horizontal = 5.dp, vertical = 1.dp)
                )
            }
        }
    }
}

/**
 * Chip kategori memakai nilai `category` yang benar-benar dikirim backend:
 * `null` (semua), `library`, `community`, `system`. Angka berasal dari
 * `UnreadCountResponse`.
 */
@Composable
fun NotifCategoryChips(
    selected: String?,
    counts: UnreadCountResponse,
    onChange: (String?) -> Unit
) {
    val items = listOf(
        Triple<String?, String, Int>(null, "Semua", counts.unreadCount),
        Triple("library", "Perpustakaan", counts.library),
        Triple("community", "Komunitas", counts.community),
        Triple("system", "Sistem", counts.system)
    )

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .horizontalScroll(rememberScrollState())
            .padding(horizontal = 16.dp, vertical = 4.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        items.forEach { (value, label, count) ->
            val active = selected == value
            Row(
                modifier = Modifier
                    .height(32.dp)
                    .clip(RoundedCornerShape(16.dp))
                    .background(if (active) NotifColors.Green else NotifColors.White)
                    .then(
                        if (active) Modifier
                        else Modifier.border(1.dp, NotifColors.Line, RoundedCornerShape(16.dp))
                    )
                    .clickable { onChange(value) }
                    .padding(horizontal = 12.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(label, style = if (active) NotifText.ChipActive else NotifText.Chip)
                if (count > 0) {
                    Spacer(Modifier.width(5.dp))
                    Text(
                        text = if (count > 99) "99+" else "$count",
                        style = NotifText.ChipCount.copy(
                            color = if (active) NotifColors.White else NotifColors.GreenText
                        )
                    )
                }
            }
        }
    }
}

// ==================== GRUP TANGGAL ====================

@Composable
fun NotifGroupHeader(label: String, count: Int) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 16.dp, end = 16.dp, top = 18.dp, bottom = 8.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(
            text = label.uppercase(),
            style = NotifText.GroupHeader.copy(letterSpacing = 0.7.sp)
        )
        Spacer(Modifier.width(8.dp))
        Text(
            text = "$count aktivitas",
            style = NotifText.GroupHeader.copy(fontWeight = FontWeight.SemiBold, color = NotifColors.MutedSoft)
        )
    }
}

// ==================== KARTU NOTIFIKASI ====================

@Composable
fun NotifCard(
    notification: NotificationResponse,
    highlighted: Boolean,
    selectionMode: Boolean,
    selected: Boolean,
    onOpenDetail: () -> Unit,
    onOpenMenu: () -> Unit,
    onToggleSelect: () -> Unit
) {
    val visual = NotifVisuals.of(notification.type, notification.category)
    val isUnread = !notification.isRead

    val borderColor = when {
        selected || highlighted -> NotifColors.Green
        isUnread -> NotifColors.GreenBorder
        else -> NotifColors.Line
    }

    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 4.dp),
        shape = RoundedCornerShape(12.dp),
        color = if (selected) NotifColors.GreenTint.copy(alpha = 0.45f) else NotifColors.White,
        border = BorderStroke(1.dp, borderColor)
    ) {
        Row(
            modifier = Modifier
                .clickable { if (selectionMode) onToggleSelect() else onOpenDetail() }
                .padding(start = 12.dp, end = 4.dp, top = 12.dp, bottom = 12.dp),
            verticalAlignment = Alignment.Top
        ) {
            NotifLeading(notification, visual)
            Spacer(Modifier.width(12.dp))

            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = notification.title,
                        style = if (isUnread) NotifText.CardTitleUnread else NotifText.CardTitle,
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f, fill = false)
                    )
                    if (isUnread) {
                        Spacer(Modifier.width(6.dp))
                        Box(
                            Modifier
                                .size(7.dp)
                                .clip(CircleShape)
                                .background(NotifColors.Green)
                        )
                    }
                }

                if (notification.message.isNotBlank()) {
                    Spacer(Modifier.height(3.dp))
                    Text(
                        text = notification.message,
                        style = NotifText.CardBody,
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis
                    )
                }

                Spacer(Modifier.height(7.dp))
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = NotifFormat.cardTime(notification.createdAt),
                        style = NotifText.CardMeta
                    )
                    Text(
                        text = " · ",
                        style = NotifText.CardMeta.copy(color = NotifColors.Line)
                    )
                    Text(
                        text = visual.label,
                        style = NotifText.Tag.copy(color = visual.ink)
                    )
                    if (visual.urgent && isUnread) {
                        Spacer(Modifier.width(6.dp))
                        Surface(shape = RoundedCornerShape(6.dp), color = visual.tint) {
                            Text(
                                text = "Prioritas",
                                style = NotifText.Tag.copy(color = visual.ink, fontSize = 10.sp),
                                modifier = Modifier.padding(horizontal = 5.dp, vertical = 1.dp)
                            )
                        }
                    }
                }
            }

            if (selectionMode) {
                Box(
                    modifier = Modifier
                        .size(48.dp)
                        .clickable(onClick = onToggleSelect),
                    contentAlignment = Alignment.Center
                ) {
                    SelectionMark(selected)
                }
            } else {
                IconButton(onClick = onOpenMenu) {
                    Icon(
                        Icons.Filled.MoreVert,
                        contentDescription = "Tindakan lain",
                        tint = NotifColors.MutedSoft,
                        modifier = Modifier.size(20.dp)
                    )
                }
            }
        }
    }
}

@Composable
private fun NotifLeading(notification: NotificationResponse, visual: NotifVisual) {
    val avatar = notification.actor?.avatarUrl
    val thumb = notification.thumbnailUrl

    when {
        !thumb.isNullOrBlank() -> AsyncImage(
            model = thumb,
            contentDescription = notification.title,
            modifier = Modifier
                .size(38.dp, 52.dp)
                .clip(RoundedCornerShape(5.dp)),
            contentScale = ContentScale.Crop
        )

        !avatar.isNullOrBlank() -> AsyncImage(
            model = avatar,
            contentDescription = notification.actor?.name ?: notification.title,
            modifier = Modifier
                .size(40.dp)
                .clip(CircleShape),
            contentScale = ContentScale.Crop
        )

        else -> Box(
            modifier = Modifier
                .size(40.dp)
                .clip(RoundedCornerShape(10.dp))
                .background(visual.tint),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                visual.icon,
                contentDescription = null,
                tint = visual.ink,
                modifier = Modifier.size(20.dp)
            )
        }
    }
}

@Composable
fun SelectionMark(selected: Boolean) {
    Box(
        modifier = Modifier
            .size(22.dp)
            .clip(CircleShape)
            .background(if (selected) NotifColors.Green else NotifColors.White)
            .border(
                width = if (selected) 0.dp else 1.5.dp,
                color = if (selected) NotifColors.Green else NotifColors.MutedSoft,
                shape = CircleShape
            ),
        contentAlignment = Alignment.Center
    ) {
        if (selected) {
            Icon(
                Icons.Filled.Check,
                contentDescription = null,
                tint = NotifColors.White,
                modifier = Modifier.size(14.dp)
            )
        }
    }
}

// ==================== STATE ====================

@Composable
fun NotifSkeleton() {
    val transition = rememberInfiniteTransition(label = "notif-skeleton")
    val alpha by transition.animateFloat(
        initialValue = 0.45f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(tween(900), RepeatMode.Reverse),
        label = "notif-skeleton-alpha"
    )

    Column(Modifier.fillMaxWidth().padding(top = 12.dp)) {
        repeat(5) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 6.dp)
                    .clip(RoundedCornerShape(12.dp))
                    .background(NotifColors.White)
                    .border(1.dp, NotifColors.Line, RoundedCornerShape(12.dp))
                    .padding(12.dp),
                verticalAlignment = Alignment.Top
            ) {
                Box(
                    Modifier
                        .size(40.dp)
                        .clip(RoundedCornerShape(10.dp))
                        .background(NotifColors.LineSoft.copy(alpha = alpha))
                )
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Box(
                        Modifier
                            .fillMaxWidth(0.62f)
                            .height(11.dp)
                            .clip(RoundedCornerShape(4.dp))
                            .background(NotifColors.LineSoft.copy(alpha = alpha))
                    )
                    Spacer(Modifier.height(8.dp))
                    Box(
                        Modifier
                            .fillMaxWidth()
                            .height(9.dp)
                            .clip(RoundedCornerShape(4.dp))
                            .background(NotifColors.LineSoft.copy(alpha = alpha * 0.8f))
                    )
                    Spacer(Modifier.height(6.dp))
                    Box(
                        Modifier
                            .fillMaxWidth(0.45f)
                            .height(9.dp)
                            .clip(RoundedCornerShape(4.dp))
                            .background(NotifColors.LineSoft.copy(alpha = alpha * 0.8f))
                    )
                }
            }
        }
    }
}

@Composable
fun NotifEmptyState(
    unreadOnly: Boolean,
    categoryLabel: String?,
    onResetFilter: (() -> Unit)?
) {
    val title = when {
        unreadOnly -> "Tidak ada yang belum dibaca"
        categoryLabel != null -> "Belum ada aktivitas $categoryLabel"
        else -> "Belum ada aktivitas"
    }
    val body = when {
        unreadOnly -> "Semua notifikasi sudah kamu buka. Aktivitas baru akan muncul di sini."
        categoryLabel != null -> "Aktivitas $categoryLabel akan muncul di sini saat tersedia."
        else -> "Aktivitas peminjaman, komunitas, dan informasi perpustakaan akan muncul di sini."
    }

    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 32.dp, vertical = 56.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            modifier = Modifier
                .size(72.dp)
                .clip(CircleShape)
                .background(NotifColors.GreenTint),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Filled.NotificationsNone,
                contentDescription = null,
                tint = NotifColors.Green,
                modifier = Modifier.size(32.dp)
            )
        }
        Spacer(Modifier.height(16.dp))
        Text(title, style = NotifText.EmptyTitle)
        Spacer(Modifier.height(6.dp))
        Text(
            text = body,
            style = NotifText.EmptyBody,
            textAlign = androidx.compose.ui.text.style.TextAlign.Center
        )
        if (onResetFilter != null) {
            Spacer(Modifier.height(12.dp))
            TextButton(onClick = onResetFilter) {
                Text("Tampilkan semua notifikasi", style = NotifText.Segmented.copy(color = NotifColors.GreenText))
            }
        }
    }
}

@Composable
fun NotifErrorState(message: String, onRetry: () -> Unit) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 32.dp, vertical = 56.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            modifier = Modifier
                .size(72.dp)
                .clip(CircleShape)
                .background(NotifColors.DangerTint),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Filled.Refresh,
                contentDescription = null,
                tint = NotifColors.Danger,
                modifier = Modifier.size(30.dp)
            )
        }
        Spacer(Modifier.height(16.dp))
        Text("Notifikasi tidak dapat dimuat", style = NotifText.EmptyTitle)
        Spacer(Modifier.height(6.dp))
        Text(
            text = message,
            style = NotifText.EmptyBody,
            textAlign = androidx.compose.ui.text.style.TextAlign.Center
        )
        Spacer(Modifier.height(14.dp))
        Surface(
            shape = RoundedCornerShape(10.dp),
            color = NotifColors.Green,
            modifier = Modifier.clickable(onClick = onRetry)
        ) {
            Row(
                modifier = Modifier.padding(horizontal = 18.dp, vertical = 10.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Icon(
                    Icons.Filled.Refresh,
                    contentDescription = null,
                    tint = NotifColors.White,
                    modifier = Modifier.size(16.dp)
                )
                Spacer(Modifier.width(8.dp))
                Text("Coba lagi", style = NotifText.ButtonLabel)
            }
        }
    }
}

@Composable
fun NotifFooter(
    isLoadingMore: Boolean,
    loadMoreError: String?,
    isEnd: Boolean,
    onRetry: () -> Unit
) {
    when {
        isLoadingMore -> Row(
            modifier = Modifier.fillMaxWidth().padding(vertical = 16.dp),
            horizontalArrangement = Arrangement.Center,
            verticalAlignment = Alignment.CenterVertically
        ) {
            CircularProgressIndicator(
                modifier = Modifier.size(16.dp),
                strokeWidth = 2.dp,
                color = NotifColors.Green
            )
            Spacer(Modifier.width(8.dp))
            Text("Memuat aktivitas lain", style = NotifText.SummaryBody)
        }

        loadMoreError != null -> Column(
            modifier = Modifier.fillMaxWidth().padding(16.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Text(loadMoreError, style = NotifText.SummaryBody, textAlign = androidx.compose.ui.text.style.TextAlign.Center)
            TextButton(onClick = onRetry) {
                Text("Coba lagi", style = NotifText.Segmented.copy(color = NotifColors.GreenText))
            }
        }

        isEnd -> Text(
            text = "Semua aktivitas sudah ditampilkan",
            style = NotifText.SummaryBody.copy(color = NotifColors.MutedSoft),
            textAlign = androidx.compose.ui.text.style.TextAlign.Center,
            modifier = Modifier.fillMaxWidth().padding(20.dp)
        )
    }
}
