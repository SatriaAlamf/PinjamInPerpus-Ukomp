package com.pinjaminperpus.mobile_android.ui.screens.notification

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import com.pinjaminperpus.mobile_android.data.model.NotificationType
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse
import com.pinjaminperpus.mobile_android.ui.theme.*
import com.pinjaminperpus.mobile_android.ui.viewmodel.NotificationViewModel
import java.text.SimpleDateFormat
import java.util.*

// ==================== MAIN SCREEN ====================

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun NotificationScreen(
    notificationViewModel: NotificationViewModel,
    onBackClick: () -> Unit
) {
    val context = LocalContext.current
    val notifications by notificationViewModel.notifications.collectAsState()
    val unreadCount by notificationViewModel.unreadCount.collectAsState()
    val isLoading by notificationViewModel.isLoading.collectAsState()
    val isLoadingMore by notificationViewModel.isLoadingMore.collectAsState()
    val error by notificationViewModel.error.collectAsState()
    val successMessage by notificationViewModel.successMessage.collectAsState()
    val selectedFilter by notificationViewModel.selectedFilter.collectAsState()
    val isProcessing by notificationViewModel.isProcessing.collectAsState()
    val pagination by notificationViewModel.pagination.collectAsState()

    val listState = rememberLazyListState()

    // Request notification permission on Android 13+
    val permissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission()
    ) { /* Permission result handled silently */ }

    LaunchedEffect(Unit) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (ContextCompat.checkSelfPermission(
                    context,
                    Manifest.permission.POST_NOTIFICATIONS
                ) != PackageManager.PERMISSION_GRANTED
            ) {
                permissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            }
        }
    }

    // Show snackbar for messages
    val snackbarHostState = remember { SnackbarHostState() }
    LaunchedEffect(successMessage) {
        successMessage?.let {
            snackbarHostState.showSnackbar(it)
            notificationViewModel.clearSuccessMessage()
        }
    }
    LaunchedEffect(error) {
        error?.let {
            snackbarHostState.showSnackbar(it)
            notificationViewModel.clearError()
        }
    }

    // Infinite scroll
    val shouldLoadMore by remember {
        derivedStateOf {
            val lastVisibleItem = listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0
            val totalItems = listState.layoutInfo.totalItemsCount
            lastVisibleItem >= totalItems - 3 && !isLoadingMore && totalItems > 0
        }
    }
    LaunchedEffect(shouldLoadMore) {
        if (shouldLoadMore) {
            notificationViewModel.loadMore()
        }
    }

    // Filter options
    val filterOptions = listOf(
        null to "Semua",
        "loan" to "Peminjaman",
        "borrow_success" to "Berhasil Pinjam",
        "return_success" to "Pengembalian",
        "due_reminder" to "Pengingat",
        "fine" to "Denda",
        "extension_approved" to "Perpanjangan",
        "system" to "Sistem",
        "announcement" to "Pengumuman"
    )

    var isRefreshing by remember { mutableStateOf(false) }
    LaunchedEffect(isLoading) {
        if (!isLoading) isRefreshing = false
    }

    Scaffold(
        snackbarHost = { SnackbarHost(hostState = snackbarHostState) },
        topBar = {
            TopAppBar(
                title = {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        Text(
                            text = "Notifikasi",
                            style = MaterialTheme.typography.headlineSmall,
                            fontWeight = FontWeight.ExtraBold
                        )
                        if (unreadCount > 0) {
                            Surface(
                                shape = RoundedCornerShape(12.dp),
                                color = Primary.copy(alpha = 0.1f)
                            ) {
                                Text(
                                    text = "$unreadCount belum dibaca",
                                    modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp),
                                    style = MaterialTheme.typography.labelSmall,
                                    fontWeight = FontWeight.SemiBold,
                                    color = Primary
                                )
                            }
                        }
                    }
                },
                navigationIcon = {
                    IconButton(onClick = onBackClick) {
                        Icon(
                            imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                            contentDescription = "Kembali"
                        )
                    }
                },
                actions = {
                    if (notifications.any { it.isRead }) {
                        IconButton(onClick = { notificationViewModel.clearReadNotifications() }) {
                            Icon(
                                imageVector = Icons.Default.DeleteSweep,
                                contentDescription = "Hapus sudah dibaca"
                            )
                        }
                    }
                    if (unreadCount > 0) {
                        IconButton(
                            onClick = { notificationViewModel.markAllAsRead() },
                            enabled = !isProcessing
                        ) {
                            Icon(
                                imageVector = Icons.Default.DoneAll,
                                contentDescription = "Tandai semua dibaca"
                            )
                        }
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = MaterialTheme.colorScheme.background
                )
            )
        }
    ) { padding ->
        PullToRefreshBox(
            isRefreshing = isRefreshing,
            onRefresh = {
                isRefreshing = true
                notificationViewModel.loadNotifications(refresh = true)
            },
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
        ) {
        Column(
            modifier = Modifier
                .fillMaxSize()
        ) {
            // Filter chips
            LazyRow(
                modifier = Modifier.fillMaxWidth(),
                contentPadding = PaddingValues(horizontal = 16.dp, vertical = 8.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                items(filterOptions) { (type, label) ->
                    FilterChip(
                        selected = selectedFilter == type,
                        onClick = { notificationViewModel.setFilter(type) },
                        label = {
                            Text(
                                text = label,
                                style = MaterialTheme.typography.labelMedium,
                                fontWeight = if (selectedFilter == type) FontWeight.Bold else FontWeight.Normal
                            )
                        },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = Primary,
                            selectedLabelColor = Color.White
                        ),
                        shape = RoundedCornerShape(20.dp)
                    )
                }
            }

            // Content
            when {
                isLoading && notifications.isEmpty() -> {
                    TimelineLoadingState()
                }
                error != null && notifications.isEmpty() -> {
                    TimelineErrorState(
                        message = error ?: "Terjadi kesalahan",
                        onRetry = { notificationViewModel.loadNotifications(refresh = true) }
                    )
                }
                notifications.isEmpty() -> {
                    TimelineEmptyState()
                }
                else -> {
                    val grouped = groupNotificationsByDate(notifications)

                    LazyColumn(
                        state = listState,
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(bottom = 16.dp)
                    ) {
                        grouped.forEachIndexed { groupIdx, (dateLabel, dayNotifications) ->
                            // Date section header
                            item(key = "header_$dateLabel") {
                                TimelineSectionHeader(
                                    label = dateLabel,
                                    isFirst = groupIdx == 0
                                )
                            }

                            // Timeline notification items
                            items(
                                count = dayNotifications.size,
                                key = { index -> dayNotifications[index].id }
                            ) { index ->
                                val notification = dayNotifications[index]
                                val isLastOverall = groupIdx == grouped.lastIndex &&
                                        index == dayNotifications.lastIndex

                                TimelineNotificationItem(
                                    notification = notification,
                                    isFirstInGroup = index == 0,
                                    isLastInGroup = index == dayNotifications.lastIndex,
                                    isLastOverall = isLastOverall,
                                    onClick = {
                                        if (!notification.isRead) {
                                            notificationViewModel.markAsRead(notification.id)
                                        }
                                    },
                                    onDelete = {
                                        notificationViewModel.deleteNotification(notification.id)
                                    }
                                )
                            }
                        }

                        // Loading more indicator
                        if (isLoadingMore) {
                            item(key = "loading_more") {
                                Box(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(16.dp),
                                    contentAlignment = Alignment.Center
                                ) {
                                    CircularProgressIndicator(
                                        modifier = Modifier.size(24.dp),
                                        strokeWidth = 2.dp,
                                        color = Primary
                                    )
                                }
                            }
                        }

                        // End of list
                        val pag = pagination
                        if (pag != null && pag.currentPage >= pag.lastPage && notifications.isNotEmpty()) {
                            item(key = "end_of_list") {
                                Text(
                                    text = "Semua notifikasi telah ditampilkan",
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(16.dp),
                                    style = MaterialTheme.typography.bodySmall,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.5f),
                                    textAlign = TextAlign.Center
                                )
                            }
                        }
                    }
                }
            }
        }
        } // PullToRefreshBox end
    }
}

// ==================== TIMELINE SECTION HEADER ====================

@Composable
private fun TimelineSectionHeader(label: String, isFirst: Boolean) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(
                start = 16.dp,
                end = 16.dp,
                top = if (isFirst) 4.dp else 20.dp,
                bottom = 8.dp
            ),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Box(
            modifier = Modifier
                .height(1.dp)
                .weight(1f)
                .background(MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f))
        )
        Surface(
            shape = RoundedCornerShape(16.dp),
            color = Primary.copy(alpha = 0.08f),
            modifier = Modifier.padding(horizontal = 12.dp)
        ) {
            Text(
                text = label,
                modifier = Modifier.padding(horizontal = 14.dp, vertical = 6.dp),
                style = MaterialTheme.typography.labelMedium,
                fontWeight = FontWeight.SemiBold,
                color = Primary
            )
        }
        Box(
            modifier = Modifier
                .height(1.dp)
                .weight(1f)
                .background(MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f))
        )
    }
}

// ==================== TIMELINE NOTIFICATION ITEM ====================

@Composable
private fun TimelineNotificationItem(
    notification: NotificationResponse,
    isFirstInGroup: Boolean,
    isLastInGroup: Boolean,
    isLastOverall: Boolean,
    onClick: () -> Unit,
    onDelete: () -> Unit
) {
    val type = NotificationType.fromApiType(notification.type)
    val (icon, iconColor, bgColor) = getNotificationStyle(type)
    val lineColor = MaterialTheme.colorScheme.outlineVariant
    val isUnread = !notification.isRead

    var showDeleteDialog by remember { mutableStateOf(false) }

    if (showDeleteDialog) {
        AlertDialog(
            onDismissRequest = { showDeleteDialog = false },
            title = { Text("Hapus Notifikasi", fontWeight = FontWeight.Bold) },
            text = { Text("Apakah Anda yakin ingin menghapus notifikasi ini?") },
            confirmButton = {
                TextButton(
                    onClick = {
                        showDeleteDialog = false
                        onDelete()
                    }
                ) {
                    Text("Hapus", color = Error)
                }
            },
            dismissButton = {
                TextButton(onClick = { showDeleteDialog = false }) {
                    Text("Batal")
                }
            },
            shape = RoundedCornerShape(16.dp)
        )
    }

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .height(IntrinsicSize.Min)
            .padding(horizontal = 16.dp)
    ) {
        // Timeline column with dot and connecting lines
        Box(
            modifier = Modifier
                .width(28.dp)
                .fillMaxHeight()
                .drawBehind {
                    val centerX = size.width / 2
                    val dotCenterY = 28.dp.toPx()
                    val dotRadius = if (isUnread) 6.dp.toPx() else 5.dp.toPx()
                    val lineWidth = 1.5.dp.toPx()

                    // Top connecting line (from item above)
                    if (!isFirstInGroup) {
                        drawLine(
                            color = lineColor,
                            start = Offset(centerX, 0f),
                            end = Offset(centerX, dotCenterY - dotRadius),
                            strokeWidth = lineWidth
                        )
                    }

                    // Bottom connecting line (to item below)
                    if (!isLastInGroup) {
                        drawLine(
                            color = lineColor,
                            start = Offset(centerX, dotCenterY + dotRadius),
                            end = Offset(centerX, size.height),
                            strokeWidth = lineWidth
                        )
                    }

                    // Timeline dot
                    if (isUnread) {
                        // Glow effect for unread
                        drawCircle(
                            color = iconColor.copy(alpha = 0.15f),
                            radius = dotRadius + 4.dp.toPx(),
                            center = Offset(centerX, dotCenterY)
                        )
                        // Filled dot
                        drawCircle(
                            color = iconColor,
                            radius = dotRadius,
                            center = Offset(centerX, dotCenterY)
                        )
                    } else {
                        // Outlined ring for read items
                        drawCircle(
                            color = lineColor,
                            radius = dotRadius,
                            center = Offset(centerX, dotCenterY),
                            style = Stroke(width = 1.5.dp.toPx())
                        )
                    }
                }
        )

        Spacer(modifier = Modifier.width(10.dp))

        // Notification card
        Surface(
            modifier = Modifier
                .weight(1f)
                .padding(bottom = 10.dp)
                .clickable(onClick = onClick),
            shape = RoundedCornerShape(14.dp),
            color = if (isUnread)
                MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.5f)
            else
                MaterialTheme.colorScheme.surface,
            shadowElevation = if (isUnread) 2.dp else 0.dp,
            tonalElevation = if (isUnread) 1.dp else 0.dp
        ) {
            Column(
                modifier = Modifier.padding(14.dp),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                // Header: icon + title + delete
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    // Type icon with background
                    Box(
                        modifier = Modifier
                            .size(38.dp)
                            .clip(RoundedCornerShape(10.dp))
                            .background(bgColor),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(
                            imageVector = icon,
                            contentDescription = null,
                            tint = iconColor,
                            modifier = Modifier.size(20.dp)
                        )
                    }

                    // Title
                    Text(
                        text = notification.title,
                        modifier = Modifier.weight(1f),
                        style = MaterialTheme.typography.titleSmall,
                        fontWeight = if (isUnread) FontWeight.Bold else FontWeight.Medium,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )

                    // Unread indicator dot
                    if (isUnread) {
                        Box(
                            modifier = Modifier
                                .size(8.dp)
                                .clip(CircleShape)
                                .background(iconColor)
                        )
                    }

                    // Delete button
                    Icon(
                        imageVector = Icons.Default.Close,
                        contentDescription = "Hapus",
                        modifier = Modifier
                            .size(18.dp)
                            .clip(CircleShape)
                            .clickable { showDeleteDialog = true }
                            .padding(2.dp),
                        tint = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.4f)
                    )
                }

                // Message
                Text(
                    text = notification.message,
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )

                // Footer: timestamp + type badge
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(
                        text = formatTimestamp(notification.createdAt),
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.6f)
                    )

                    Surface(
                        shape = RoundedCornerShape(6.dp),
                        color = iconColor.copy(alpha = 0.1f)
                    ) {
                        Text(
                            text = getTypeLabel(type),
                            modifier = Modifier.padding(horizontal = 8.dp, vertical = 3.dp),
                            style = MaterialTheme.typography.labelSmall,
                            color = iconColor,
                            fontWeight = FontWeight.Medium
                        )
                    }
                }
            }
        }
    }
}

// ==================== NOTIFICATION STYLES ====================

@Composable
private fun getNotificationStyle(type: NotificationType): Triple<ImageVector, Color, Color> {
    return when (type) {
        NotificationType.DUE_REMINDER -> Triple(
            Icons.Default.AccessTime, Warning, Warning.copy(alpha = 0.12f)
        )
        NotificationType.BORROW_SUCCESS -> Triple(
            Icons.Default.CheckCircle, Success, Success.copy(alpha = 0.12f)
        )
        NotificationType.RETURN_SUCCESS -> Triple(
            Icons.Default.AssignmentReturn, Primary, Primary.copy(alpha = 0.12f)
        )
        NotificationType.NEW_BOOK -> Triple(
            Icons.Default.AutoAwesome, Tertiary, Tertiary.copy(alpha = 0.12f)
        )
        NotificationType.PROMO -> Triple(
            Icons.Default.LocalOffer, Success, Success.copy(alpha = 0.12f)
        )
        NotificationType.SYSTEM -> Triple(
            Icons.Default.Info,
            MaterialTheme.colorScheme.onSurfaceVariant,
            MaterialTheme.colorScheme.surfaceVariant
        )
        NotificationType.ANNOUNCEMENT -> Triple(
            Icons.Default.Campaign, Info, Info.copy(alpha = 0.12f)
        )
        NotificationType.EXTENSION_APPROVED -> Triple(
            Icons.Default.EventAvailable, Success, Success.copy(alpha = 0.12f)
        )
        NotificationType.EXTENSION_REJECTED -> Triple(
            Icons.Default.EventBusy, Error, Error.copy(alpha = 0.12f)
        )
        NotificationType.REGISTRATION_APPROVED -> Triple(
            Icons.Default.HowToReg, Success, Success.copy(alpha = 0.12f)
        )
        NotificationType.REGISTRATION_REJECTED -> Triple(
            Icons.Default.PersonOff, Error, Error.copy(alpha = 0.12f)
        )
        NotificationType.GENERAL -> Triple(
            Icons.Default.Notifications, Primary, Primary.copy(alpha = 0.12f)
        )
        NotificationType.WARNING -> Triple(
            Icons.Default.Warning, Warning, Warning.copy(alpha = 0.12f)
        )
        NotificationType.FINE -> Triple(
            Icons.Default.AttachMoney, Error, Error.copy(alpha = 0.12f)
        )
        NotificationType.LOAN -> Triple(
            Icons.Default.Book, Primary, Primary.copy(alpha = 0.12f)
        )
    }
}

private fun getTypeLabel(type: NotificationType): String {
    return when (type) {
        NotificationType.DUE_REMINDER -> "Pengingat"
        NotificationType.BORROW_SUCCESS -> "Peminjaman"
        NotificationType.RETURN_SUCCESS -> "Pengembalian"
        NotificationType.NEW_BOOK -> "Buku Baru"
        NotificationType.PROMO -> "Promo"
        NotificationType.SYSTEM -> "Sistem"
        NotificationType.ANNOUNCEMENT -> "Pengumuman"
        NotificationType.EXTENSION_APPROVED -> "Perpanjangan"
        NotificationType.EXTENSION_REJECTED -> "Ditolak"
        NotificationType.REGISTRATION_APPROVED -> "Registrasi"
        NotificationType.REGISTRATION_REJECTED -> "Ditolak"
        NotificationType.GENERAL -> "Umum"
        NotificationType.WARNING -> "Peringatan"
        NotificationType.FINE -> "Denda"
        NotificationType.LOAN -> "Peminjaman"
    }
}

// ==================== HELPER FUNCTIONS ====================

private fun groupNotificationsByDate(
    notifications: List<NotificationResponse>
): List<Pair<String, List<NotificationResponse>>> {
    val dateFormat = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.getDefault())
    val displayFormat = SimpleDateFormat("dd MMMM yyyy", Locale("id", "ID"))
    val today = Calendar.getInstance()
    val yesterday = Calendar.getInstance().apply { add(Calendar.DAY_OF_YEAR, -1) }

    val groups = mutableMapOf<String, MutableList<NotificationResponse>>()

    for (notification in notifications) {
        val dateStr = notification.createdAt ?: ""
        val label = try {
            val cleanDate = dateStr.replace(".000000Z", "").replace("Z", "")
            val date = dateFormat.parse(cleanDate)
            val cal = Calendar.getInstance().apply { time = date!! }

            when {
                isSameDay(cal, today) -> "Hari Ini"
                isSameDay(cal, yesterday) -> "Kemarin"
                else -> displayFormat.format(date!!)
            }
        } catch (e: Exception) {
            "Lainnya"
        }

        groups.getOrPut(label) { mutableListOf() }.add(notification)
    }

    val orderedKeys = groups.keys.sortedWith(Comparator { a, b ->
        when {
            a == "Hari Ini" -> -1
            b == "Hari Ini" -> 1
            a == "Kemarin" -> -1
            b == "Kemarin" -> 1
            a == "Lainnya" -> 1
            b == "Lainnya" -> -1
            else -> b.compareTo(a)
        }
    })

    return orderedKeys.map { key -> key to (groups[key] ?: emptyList()) }
}

private fun isSameDay(cal1: Calendar, cal2: Calendar): Boolean {
    return cal1.get(Calendar.YEAR) == cal2.get(Calendar.YEAR) &&
            cal1.get(Calendar.DAY_OF_YEAR) == cal2.get(Calendar.DAY_OF_YEAR)
}

private fun formatTimestamp(timestamp: String?): String {
    if (timestamp.isNullOrEmpty()) return ""

    return try {
        val dateFormat = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.getDefault())
        val cleanDate = timestamp.replace(".000000Z", "").replace("Z", "")
        val date = dateFormat.parse(cleanDate) ?: return timestamp
        val now = Date()
        val diffMs = now.time - date.time
        val diffMin = diffMs / (1000 * 60)
        val diffHours = diffMs / (1000 * 60 * 60)
        val diffDays = diffMs / (1000 * 60 * 60 * 24)

        when {
            diffMin < 1 -> "Baru saja"
            diffMin < 60 -> "${diffMin} menit lalu"
            diffHours < 24 -> "${diffHours} jam lalu"
            diffDays < 2 -> "Kemarin"
            diffDays < 7 -> "${diffDays} hari lalu"
            else -> SimpleDateFormat("dd MMM yyyy", Locale("id", "ID")).format(date)
        }
    } catch (e: Exception) {
        timestamp ?: ""
    }
}

// ==================== STATE COMPOSABLES ====================

@Composable
private fun TimelineLoadingState() {
    Box(
        modifier = Modifier.fillMaxSize(),
        contentAlignment = Alignment.Center
    ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            CircularProgressIndicator(
                color = Primary,
                strokeWidth = 3.dp,
                modifier = Modifier.size(40.dp)
            )
            Text(
                text = "Memuat notifikasi...",
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}

@Composable
private fun TimelineErrorState(
    message: String,
    onRetry: () -> Unit
) {
    Box(
        modifier = Modifier.fillMaxSize(),
        contentAlignment = Alignment.Center
    ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(16.dp),
            modifier = Modifier.padding(horizontal = 32.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(80.dp)
                    .clip(CircleShape)
                    .background(Error.copy(alpha = 0.08f)),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = Icons.Default.ErrorOutline,
                    contentDescription = null,
                    modifier = Modifier.size(40.dp),
                    tint = Error
                )
            }
            Text(
                text = message,
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                textAlign = TextAlign.Center
            )
            Button(
                onClick = onRetry,
                colors = ButtonDefaults.buttonColors(containerColor = Primary),
                shape = RoundedCornerShape(12.dp)
            ) {
                Icon(
                    imageVector = Icons.Default.Refresh,
                    contentDescription = null,
                    modifier = Modifier.size(18.dp)
                )
                Spacer(modifier = Modifier.width(8.dp))
                Text("Coba Lagi")
            }
        }
    }
}

@Composable
private fun TimelineEmptyState() {
    Box(
        modifier = Modifier.fillMaxSize(),
        contentAlignment = Alignment.Center
    ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier.padding(horizontal = 40.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(100.dp)
                    .clip(CircleShape)
                    .background(Primary.copy(alpha = 0.06f)),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = Icons.Default.NotificationsNone,
                    contentDescription = null,
                    modifier = Modifier.size(48.dp),
                    tint = Primary.copy(alpha = 0.3f)
                )
            }
            Text(
                text = "Belum Ada Notifikasi",
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.SemiBold,
                color = MaterialTheme.colorScheme.onSurface
            )
            Text(
                text = "Notifikasi terkait peminjaman, pengembalian, dan informasi perpustakaan akan muncul di sini",
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.7f),
                textAlign = TextAlign.Center
            )
        }
    }
}
