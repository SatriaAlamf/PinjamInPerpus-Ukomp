package com.pinjaminperpus.mobile_android.ui.screens.notification

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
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
import androidx.core.content.ContextCompat
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifActionSheet
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifCard
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifCategoryChips
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifColors
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifDeleteDialog
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifDetailSheet
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifEmptyState
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifErrorState
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifFooter
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifFormat
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifGroupHeader
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifSkeleton
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifStatusTabs
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifSummary
import com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme.NotifTopBar
import com.pinjaminperpus.mobile_android.ui.viewmodel.NotificationViewModel
import java.time.Instant
import java.time.LocalDate
import kotlinx.coroutines.delay

/**
 * Halaman Notifikasi (tab ke-3 navigasi bawah).
 *
 * Alur data:
 * - Daftar & paginasi   : GET mobile/notifications (filter `category`, `is_read`)
 * - Badge & hitungan    : GET mobile/notifications/unread-count
 * - Baca satu / semua   : POST mobile/notifications/{id}/read, POST read-all
 * - Hapus satu / massal : DELETE mobile/notifications/{id} (dipanggil per id)
 * - Push                : NotificationViewModel + FCM (lihat `notification/`)
 *
 * Tidak ada aksi yang belum didukung backend: pencarian teks, undo hapus, dan
 * "tandai belum dibaca" sengaja belum ditampilkan karena endpoint-nya belum ada.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun NotificationScreen(
    notificationViewModel: NotificationViewModel,
    onBackClick: () -> Unit,
    onOpenDeepLink: (String) -> Unit = {},
    onOpenSettings: () -> Unit = {},
    pendingNotificationId: Int? = null,
    showBack: Boolean = true
) {
    val context = LocalContext.current

    val notifications by notificationViewModel.notifications.collectAsState()
    val unreadCount by notificationViewModel.unreadCount.collectAsState()
    val unreadCounts by notificationViewModel.unreadCounts.collectAsState()
    val unreadOnly by notificationViewModel.unreadOnly.collectAsState()
    val selectedCategory by notificationViewModel.selectedCategory.collectAsState()
    val isLoading by notificationViewModel.isLoading.collectAsState()
    val isLoadingMore by notificationViewModel.isLoadingMore.collectAsState()
    val loadMoreError by notificationViewModel.loadMoreError.collectAsState()
    val pagination by notificationViewModel.pagination.collectAsState()
    val highlightId by notificationViewModel.highlightId.collectAsState()
    val error by notificationViewModel.error.collectAsState()
    val successMessage by notificationViewModel.successMessage.collectAsState()

    val listState = rememberLazyListState()
    val snackbarHostState = remember { SnackbarHostState() }

    // ---- izin notifikasi Android 13+ ----
    val permissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission()
    ) { /* hasil izin tidak mengubah daftar; hanya berdampak ke tray sistem */ }

    LaunchedEffect(Unit) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) !=
            PackageManager.PERMISSION_GRANTED
        ) {
            permissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    // ---- pesan ----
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

    // ---- state lokal layar ----
    var selectionMode by remember { mutableStateOf(false) }
    var selectedIds by remember { mutableStateOf(setOf<Int>()) }
    var actionTarget by remember { mutableStateOf<NotificationResponse?>(null) }
    var detailTarget by remember { mutableStateOf<NotificationResponse?>(null) }
    var deleteTarget by remember { mutableStateOf<NotificationResponse?>(null) }
    var bulkDeleteRequested by remember { mutableStateOf(false) }
    var isRefreshing by remember { mutableStateOf(false) }

    LaunchedEffect(isLoading) {
        if (!isLoading) isRefreshing = false
    }

    // Filter berubah → keluar dari mode kelola.
    LaunchedEffect(unreadOnly, selectedCategory) {
        selectionMode = false
        selectedIds = emptySet()
    }

    // Daftar berubah → buang pilihan yang sudah tidak ada.
    LaunchedEffect(notifications) {
        val ids = notifications.map { it.id }.toSet()
        selectedIds = selectedIds.intersect(ids)
    }

    val groups = remember(notifications) { groupByDay(notifications) }

    // Notifikasi dari push: sorot + tandai dibaca + gulir ke kartunya (sekali).
    var handledPendingId by remember { mutableStateOf<Int?>(null) }
    LaunchedEffect(pendingNotificationId, notifications) {
        val target = pendingNotificationId ?: return@LaunchedEffect
        if (handledPendingId == target) return@LaunchedEffect
        if (notifications.none { it.id == target }) return@LaunchedEffect

        handledPendingId = target
        notificationViewModel.focusNotification(target)
        scrollToNotification(listState, groups, target)
        delay(2600)
        notificationViewModel.clearHighlight()
    }

    // ---- gulir tak terbatas ----
    val shouldLoadMore by remember {
        derivedStateOf {
            val lastVisible = listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0
            val total = listState.layoutInfo.totalItemsCount
            total > 0 && lastVisible >= total - 2
        }
    }
    LaunchedEffect(shouldLoadMore) {
        if (shouldLoadMore) notificationViewModel.loadMore()
    }

    val categoryLabel = when (selectedCategory) {
        "library" -> "perpustakaan"
        "community" -> "komunitas"
        "system" -> "sistem"
        else -> null
    }
    val allSelected = notifications.isNotEmpty() && selectedIds.size == notifications.size

    Box(
        Modifier
            .fillMaxSize()
            .background(NotifColors.Bg)
            .statusBarsPadding()
    ) {
        Column(Modifier.fillMaxSize()) {
            NotifTopBar(
                unreadCount = unreadCount,
                canManage = notifications.isNotEmpty(),
                selectionMode = selectionMode,
                selectedCount = selectedIds.size,
                allSelected = allSelected,
                onBack = if (showBack) onBackClick else null,
                onSettings = onOpenSettings,
                onMarkAllRead = { notificationViewModel.markAllAsRead() },
                onStartSelection = {
                    selectionMode = true
                    selectedIds = emptySet()
                },
                onExitSelection = {
                    selectionMode = false
                    selectedIds = emptySet()
                },
                onToggleSelectAll = {
                    selectedIds = if (allSelected) emptySet() else notifications.map { it.id }.toSet()
                },
                onDeleteSelected = { bulkDeleteRequested = true },
                onMarkSelectedRead = {
                    notificationViewModel.markSelectedAsRead(selectedIds)
                    selectionMode = false
                    selectedIds = emptySet()
                },
                markSelectedEnabled = selectedIds.any { id ->
                    notifications.firstOrNull { it.id == id }?.isRead == false
                }
            )

            NotifStatusTabs(
                unreadOnly = unreadOnly,
                unreadCount = unreadCounts.unreadCount,
                onChange = { notificationViewModel.setUnreadOnly(it) }
            )

            PullToRefreshBox(
                isRefreshing = isRefreshing,
                onRefresh = {
                    isRefreshing = true
                    notificationViewModel.refresh()
                },
                modifier = Modifier.fillMaxSize()
            ) {
                when {
                    isLoading && notifications.isEmpty() -> NotifSkeleton()

                    error != null && notifications.isEmpty() -> NotifErrorState(
                        message = error ?: "Periksa koneksi lalu coba lagi.",
                        onRetry = { notificationViewModel.loadNotifications(refresh = true) }
                    )

                    notifications.isEmpty() -> LazyColumn(Modifier.fillMaxSize()) {
                        item(key = "summary") {
                            NotifSummary(unreadCount = unreadCount, total = pagination?.total ?: 0)
                        }
                        item(key = "empty") {
                            NotifEmptyState(
                                unreadOnly = unreadOnly,
                                categoryLabel = categoryLabel,
                                onResetFilter = if (unreadOnly || selectedCategory != null) {
                                    { notificationViewModel.clearFilters() }
                                } else null
                            )
                        }
                    }

                    else -> LazyColumn(
                        state = listState,
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(bottom = 88.dp)
                    ) {
                        item(key = "summary") {
                            Column {
                                NotifSummary(unreadCount = unreadCount, total = pagination?.total ?: 0)
                                Spacer(Modifier.height(10.dp))
                                NotifCategoryChips(
                                    selected = selectedCategory,
                                    counts = unreadCounts,
                                    onChange = { notificationViewModel.setCategory(it) }
                                )
                            }
                        }

                        groups.forEach { (label, dayItems) ->
                            item(key = "header_$label") {
                                NotifGroupHeader(label = label, count = dayItems.size)
                            }
                            items(
                                count = dayItems.size,
                                key = { index -> dayItems[index].id }
                            ) { index ->
                                val notification = dayItems[index]
                                NotifCard(
                                    notification = notification,
                                    highlighted = highlightId == notification.id,
                                    selectionMode = selectionMode,
                                    selected = notification.id in selectedIds,
                                    onOpenDetail = { detailTarget = notification },
                                    onOpenMenu = { actionTarget = notification },
                                    onToggleSelect = {
                                        selectedIds = if (notification.id in selectedIds) {
                                            selectedIds - notification.id
                                        } else {
                                            selectedIds + notification.id
                                        }
                                    }
                                )
                            }
                        }

                        item(key = "footer") {
                            NotifFooter(
                                isLoadingMore = isLoadingMore,
                                loadMoreError = loadMoreError,
                                isEnd = pagination?.let { it.currentPage >= it.lastPage } ?: false,
                                onRetry = { notificationViewModel.loadMore() }
                            )
                        }
                    }
                }
            }
        }

        SnackbarHost(
            hostState = snackbarHostState,
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .padding(12.dp)
        )
    }

    // ==================== LEMBAR TINDAKAN ====================

    actionTarget?.let { target ->
        NotifActionSheet(
            notification = target,
            onDismiss = { actionTarget = null },
            onOpenDetail = { detailTarget = target },
            onMarkRead = { notificationViewModel.markAsRead(target.id) },
            onDelete = { deleteTarget = target }
        )
    }

    detailTarget?.let { target ->
        NotifDetailSheet(
            notification = target,
            deepLinkSupported = isSupportedDeepLink(target.deepLink),
            onDismiss = { detailTarget = null },
            onOpen = {
                val link = target.deepLink
                if (link != null) {
                    if (!target.isRead) notificationViewModel.markAsRead(target.id)
                    onOpenDeepLink(link)
                }
            },
            onMarkRead = { notificationViewModel.markAsRead(target.id) },
            onDelete = { deleteTarget = target }
        )
    }

    deleteTarget?.let { target ->
        NotifDeleteDialog(
            title = "Hapus notifikasi?",
            body = "Notifikasi \u201C${target.title}\u201D akan dihapus permanen dan tidak bisa dikembalikan.",
            confirmLabel = "Hapus",
            onConfirm = {
                notificationViewModel.deleteNotification(target.id)
                deleteTarget = null
            },
            onDismiss = { deleteTarget = null }
        )
    }

    if (bulkDeleteRequested) {
        NotifDeleteDialog(
            title = "Hapus ${selectedIds.size} notifikasi?",
            body = "Notifikasi yang dipilih akan dihapus permanen dan tidak bisa dikembalikan.",
            confirmLabel = "Hapus semua",
            onConfirm = {
                notificationViewModel.deleteSelected(selectedIds)
                selectionMode = false
                selectedIds = emptySet()
                bulkDeleteRequested = false
            },
            onDismiss = { bulkDeleteRequested = false }
        )
    }
}

// ==================== PENGELOMPOKAN TANGGAL ====================

/**
 * Kelompokkan per tanggal kalender lokal. Urutan memakai timestamp asli
 * (bukan teks label), dan tiap kelompok diurutkan dari yang terbaru.
 */
private fun groupByDay(
    items: List<NotificationResponse>
): List<Pair<String, List<NotificationResponse>>> {
    val byDay = LinkedHashMap<LocalDate, MutableList<NotificationResponse>>()
    val undated = mutableListOf<NotificationResponse>()

    items.forEach { notification ->
        val day = NotifFormat.day(notification.createdAt)
        if (day == null) undated += notification
        else byDay.getOrPut(day) { mutableListOf() } += notification
    }

    val grouped = byDay.entries
        .sortedByDescending { it.key }
        .map { entry ->
            val sorted = entry.value.sortedByDescending { NotifFormat.parse(it.createdAt) ?: Instant.EPOCH }
            NotifFormat.dayLabel(entry.key) to sorted
        }

    return if (undated.isEmpty()) grouped else grouped + ("Tanpa tanggal" to undated)
}

/** Indeks LazyColumn kartu notifikasi: item ringkasan (0) + chip kategori. */
private suspend fun scrollToNotification(
    listState: androidx.compose.foundation.lazy.LazyListState,
    groups: List<Pair<String, List<NotificationResponse>>>,
    notificationId: Int
) {
    var index = 2 // ringkasan + chip kategori
    for ((_, items) in groups) {
        index += 1 // header grup
        val position = items.indexOfFirst { it.id == notificationId }
        if (position >= 0) {
            listState.animateScrollToItem(index + position)
            return
        }
        index += items.size
    }
}

/** Deep link yang sudah punya penanganan di `Navigation.kt`. */
private fun isSupportedDeepLink(link: String?): Boolean {
    val value = link ?: return false
    return value.startsWith("pinjamin://book/") ||
        value.startsWith("pinjamin://books/") ||
        value.startsWith("pinjamin://borrowing/") ||
        value.startsWith("pinjamin://profiles/") ||
        value.startsWith("pinjamin://lists/")
}
