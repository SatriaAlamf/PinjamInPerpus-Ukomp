package com.pinjaminperpus.mobile_android.ui.screens.activity

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.NotificationsNone
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.SearchOff
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BorrowingResponse
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActBadge
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActButton
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActButtonStyle
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActColors
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActEmptyState
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActFormat
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActMonthHeader
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActSearchField
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActSectionRow
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActSkeletonBox
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActText
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.BadgeTone
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.actPulseAlpha
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BorrowingViewModel

private const val TAB_LOANS = 0
private const val TAB_HISTORY = 1
private const val TAB_FINES = 2

/**
 * Layar **Aktivitas** — konversi dari `PinjamIn Perpus — Aktivitas.html`
 * (frame 01 Dipinjam, 02 Riwayat, 03 Denda, 04 Filter).
 */
@Composable
fun ActivityScreen(
    authViewModel: AuthViewModel,
    borrowingViewModel: BorrowingViewModel,
    unreadNotifications: Int = 0,
    onNotificationClick: () -> Unit,
    onOpenDetail: (Int) -> Unit,
    onOpenFinePayment: (Int?) -> Unit,
    onOpenMembership: () -> Unit = {},
    onQrScanClick: () -> Unit = {}
) {
    val activeBorrowings by borrowingViewModel.activeBorrowings.collectAsState()
    val historyBorrowings by borrowingViewModel.historyBorrowings.collectAsState()
    val historyPagination by borrowingViewModel.historyPagination.collectAsState()
    val isLoadingActive by borrowingViewModel.isLoadingActive.collectAsState()
    val isLoadingHistory by borrowingViewModel.isLoadingHistory.collectAsState()
    val isProcessing by borrowingViewModel.isProcessing.collectAsState()
    val fineCases by borrowingViewModel.fineCases.collectAsState()
    val isLoadingFines by borrowingViewModel.isLoadingFines.collectAsState()
    val error by borrowingViewModel.error.collectAsState()
    val activeError by borrowingViewModel.activeError.collectAsState()
    val historyError by borrowingViewModel.historyError.collectAsState()
    val finesError by borrowingViewModel.finesError.collectAsState()
    val successMessage by borrowingViewModel.successMessage.collectAsState()
    val canUseMemberFeatures by authViewModel.canUseMemberFeatures.collectAsState()

    var selectedTab by remember { mutableIntStateOf(TAB_LOANS) }
    var searchQuery by remember { mutableStateOf("") }
    var filter by remember { mutableStateOf(HistoryFilter()) }
    var showFilterSheet by remember { mutableStateOf(false) }

    // Sheet perpanjangan / pengembalian
    var extendTarget by remember { mutableStateOf<BorrowingResponse?>(null) }
    var extendReason by remember { mutableStateOf("") }
    var returnTarget by remember { mutableStateOf<BorrowingResponse?>(null) }
    var dismissedError by remember { mutableStateOf<String?>(null) }

    val baseUrl = remember { ApiConfig.getStorageBaseUrl() }
    val listState = rememberLazyListState()

    LaunchedEffect(canUseMemberFeatures) {
        if (canUseMemberFeatures) {
            borrowingViewModel.loadActiveBorrowings()
            borrowingViewModel.loadHistory(refresh = true)
            borrowingViewModel.loadFineCases()
        }
    }

    LaunchedEffect(selectedTab) {
        if (!canUseMemberFeatures) return@LaunchedEffect
        when (selectedTab) {
            TAB_LOANS -> borrowingViewModel.loadActiveBorrowings()
            TAB_HISTORY -> borrowingViewModel.loadHistory(refresh = true)
            TAB_FINES -> borrowingViewModel.loadFineCases()
        }
    }

    // Setelah aksi berhasil, segarkan daftar terkait
    LaunchedEffect(successMessage) {
        successMessage?.let {
            borrowingViewModel.clearSuccessMessage()
            borrowingViewModel.loadActiveBorrowings()
            borrowingViewModel.loadFineCases()
            extendTarget = null
            returnTarget = null
            extendReason = ""
        }
    }

    // ---------- Turunan data ----------
    val dueSoon = activeBorrowings.filter { it.loanState() == LoanState.DueSoon }
    val overdue = activeBorrowings.filter { it.loanState() == LoanState.Overdue }

    val activeById = remember(activeBorrowings) { activeBorrowings.associateBy { it.id } }
    val historyById = remember(historyBorrowings) { historyBorrowings.associateBy { it.id } }
    val allBorrowingsById = remember(activeBorrowings, historyBorrowings) {
        activeById + historyById
    }
    val fineByBorrowing = remember(fineCases) {
        fineCases.groupBy { it.borrowingId ?: -1 }
    }

    // Filter tab Riwayat (diterapkan pada data yang sudah dimuat)
    val filteredHistory = remember(historyBorrowings, searchQuery, filter, fineByBorrowing) {
        var rows = historyBorrowings
        val query = searchQuery.trim()
        if (query.isNotEmpty()) {
            rows = rows.filter {
                it.book?.title?.contains(query, ignoreCase = true) == true ||
                    it.book?.author?.contains(query, ignoreCase = true) == true
            }
        }
        val rangeDays = filter.rangeDays
        if (rangeDays != null) {
            val cutoff = ActFormat.addDays(ActFormat.nowIsoDate(), -rangeDays)
            rows = rows.filter { (it.returnDate ?: "").take(10) >= cutoff }
        }
        when (filter.status) {
            "late" -> rows = rows.filter {
                ActFormat.daysBetween(it.dueDate, it.returnDate) > 0
            }
            "fine_unpaid" -> rows = rows.filter { row ->
                row.fine > 0 && fineByBorrowing[row.id]?.any { it.outstandingAmount > 0 } != false
            }
            "fine_paid" -> rows = rows.filter { row ->
                row.fine > 0 && fineByBorrowing[row.id]?.all { it.status == "paid" } == true
            }
        }
        rows = if (filter.newestFirst) {
            rows.sortedByDescending { it.returnDate ?: "" }
        } else {
            rows.sortedBy { it.returnDate ?: "" }
        }
        rows
    }

    val groupedHistory = remember(filteredHistory) {
        filteredHistory.groupBy { ActFormat.monthKey(it.returnDate) }
            .toSortedMap(compareByDescending { it })
    }

    val unpaidFines = fineCases.filter { it.outstandingAmount > 0 && it.status !in listOf("cancelled", "expired") }
    val paidFines = fineCases.filter { it.status == "paid" }
    val transactions = remember(fineCases) {
        fineCases.flatMap { case -> case.transactions.map { case.code to it } }
            .sortedByDescending { it.second.createdAt ?: "" }
    }
    val runningFineTotal = unpaidFines.filter { it.borrowingRunning(allBorrowingsById) }
        .sumOf { it.subtotalAmount }
    val paidTotal = fineCases.sumOf { it.paidAmount }

    Box(Modifier.fillMaxSize().background(ActColors.Bg)) {
        Column(Modifier.fillMaxSize()) {

            // ==================== HEADER (.top) ====================
            Column(Modifier.fillMaxWidth().background(ActColors.White)) {
                Row(
                    Modifier
                        .fillMaxWidth()
                        .statusBarsPadding()
                        .padding(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 12.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    Column(Modifier.weight(1f)) {
                        Text("Aktivitas", style = ActText.TopTitle)
                        Spacer(Modifier.height(2.dp))
                        Text("Diperbarui ${ActFormat.nowLabel()}", style = ActText.TopSub)
                    }
                    NotificationButton(unread = unreadNotifications, onClick = onNotificationClick)
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
            }

            // ==================== TABS (.tabs) ====================
            Column(Modifier.fillMaxWidth().background(ActColors.White)) {
                Row(Modifier.fillMaxWidth().height(48.dp)) {
                    ActivityTab(
                        label = "Dipinjam",
                        selected = selectedTab == TAB_LOANS,
                        badge = null,
                        modifier = Modifier.weight(1f),
                        onClick = { selectedTab = TAB_LOANS }
                    )
                    ActivityTab(
                        label = "Riwayat",
                        selected = selectedTab == TAB_HISTORY,
                        badge = null,
                        modifier = Modifier.weight(1f),
                        onClick = { selectedTab = TAB_HISTORY }
                    )
                    ActivityTab(
                        label = "Denda",
                        selected = selectedTab == TAB_FINES,
                        badge = unpaidFines.size.takeIf { it > 0 },
                        modifier = Modifier.weight(1f),
                        onClick = { selectedTab = TAB_FINES }
                    )
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
            }

            if (!canUseMemberFeatures) {
                ActEmptyState(
                    icon = Icons.Outlined.Info,
                    title = "Keanggotaan belum aktif",
                    message = "Aktivitas peminjaman hanya tersedia untuk anggota aktif. Ajukan keanggotaan di halaman Profil.",
                    modifier = Modifier.fillMaxSize()
                )
                return@Column
            }

            // Galat pemuatan ditampilkan per tab, dengan tindakan yang sesuai sebabnya.
            val tabError = when (selectedTab) {
                TAB_LOANS -> activeError
                TAB_HISTORY -> historyError
                else -> finesError
            }
            if (tabError != null && tabError != dismissedError) {
                val needsMembership = tabError.contains("member aktif", ignoreCase = true)
                val blockedByFine = tabError.contains("diblokir", ignoreCase = true)

                Box(Modifier.padding(start = 16.dp, end = 16.dp, top = 12.dp)) {
                    Column {
                        com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActAlert(
                            text = tabError,
                            tone = if (blockedByFine) BadgeTone.Warn else BadgeTone.Error
                        )
                        Spacer(Modifier.height(6.dp))
                        ActButton(
                            label = when {
                                needsMembership -> "Ajukan keanggotaan"
                                blockedByFine -> "Lihat denda"
                                else -> "Coba Lagi"
                            },
                            onClick = {
                                when {
                                    needsMembership -> onOpenMembership()
                                    blockedByFine -> {
                                        selectedTab = TAB_FINES
                                        borrowingViewModel.loadFineCases()
                                    }
                                    else -> {
                                        dismissedError = tabError
                                        when (selectedTab) {
                                            TAB_LOANS -> {
                                                borrowingViewModel.clearActiveError()
                                                borrowingViewModel.loadActiveBorrowings()
                                            }
                                            TAB_HISTORY -> {
                                                borrowingViewModel.clearHistoryError()
                                                borrowingViewModel.loadHistory(refresh = true)
                                            }
                                            else -> {
                                                borrowingViewModel.clearFinesError()
                                                borrowingViewModel.loadFineCases()
                                            }
                                        }
                                    }
                                }
                            },
                            style = ActButtonStyle.Secondary,
                            small = true
                        )
                    }
                }
            }

            // ==================== ISI TAB ====================
            LazyColumn(
                state = listState,
                modifier = Modifier.fillMaxSize(),
                contentPadding = PaddingValues(bottom = 96.dp)
            ) {
                when (selectedTab) {
                    TAB_LOANS -> {
                        item {
                            Box(Modifier.padding(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 4.dp)) {
                                ActivitySummaryStrip(
                                    activeCount = activeBorrowings.size,
                                    dueSoonCount = dueSoon.size,
                                    overdueCount = overdue.size
                                )
                            }
                        }
                        item {
                            ActSectionRow(
                                title = "Buku dipinjam",
                                trailing = if (activeBorrowings.isNotEmpty()) "Urut batas kembali" else null
                            )
                        }
                        if (isLoadingActive && activeBorrowings.isEmpty()) {
                            items(3) { LoanSkeleton() }
                        } else if (activeBorrowings.isEmpty()) {
                            item {
                                ActEmptyState(
                                    icon = Icons.Outlined.Schedule,
                                    title = "Tidak ada peminjaman aktif",
                                    message = "Buku yang kamu pinjam akan muncul di sini beserta batas pengembaliannya."
                                )
                            }
                        } else {
                            items(activeBorrowings, key = { it.id }) { borrowing ->
                                Box(Modifier.padding(horizontal = 16.dp, vertical = 6.dp)) {
                                    LoanCard(
                                        borrowing = borrowing,
                                        coverUrl = borrowing.getBookCoverUrl(baseUrl),
                                        fineOutstanding = fineByBorrowing[borrowing.id]
                                            ?.filter { it.status !in listOf("cancelled", "expired") }
                                            ?.maxOfOrNull { it.outstandingAmount }
                                            ?.takeIf { it > 0 },
                                        onOpenDetail = { onOpenDetail(borrowing.id) },
                                        onExtend = {
                                            extendTarget = borrowing
                                            extendReason = ""
                                        },
                                        onReturn = { returnTarget = borrowing },
                                        onPayFine = { onOpenFinePayment(borrowing.id) }
                                    )
                                }
                            }
                        }
                        item { Spacer(Modifier.height(8.dp)) }
                    }

                    TAB_HISTORY -> {
                        item {
                            Column(
                                Modifier
                                    .fillMaxWidth()
                                    .background(ActColors.White)
                                    .padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 14.dp),
                                verticalArrangement = Arrangement.spacedBy(10.dp)
                            ) {
                                ActSearchField(
                                    value = searchQuery,
                                    onValueChange = { searchQuery = it },
                                    placeholder = "Cari judul buku…"
                                )
                                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActChip(
                                        label = when (filter.status) {
                                            "late" -> "Pernah terlambat"
                                            "fine_unpaid" -> "Denda belum dibayar"
                                            "fine_paid" -> "Denda dibayar"
                                            else -> "Status"
                                        },
                                        active = filter.status != null,
                                        onClick = { showFilterSheet = true }
                                    )
                                    com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActChip(
                                        label = when (filter.rangeDays) {
                                            null -> "Rentang tanggal"
                                            30 -> "30 hari"
                                            90 -> "3 bulan"
                                            180 -> "6 bulan"
                                            else -> "1 tahun"
                                        },
                                        active = filter.rangeDays != null,
                                        onClick = { showFilterSheet = true }
                                    )
                                    com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActChip(
                                        label = if (filter.newestFirst) "Terbaru" else "Terlama",
                                        active = true,
                                        onClick = {
                                            filter = filter.copy(newestFirst = !filter.newestFirst)
                                        }
                                    )
                                }
                            }
                        }

                        if (isLoadingHistory && historyBorrowings.isEmpty()) {
                            items(3) { HistorySkeleton() }
                        } else if (filteredHistory.isEmpty()) {
                            item {
                                ActEmptyState(
                                    icon = Icons.Outlined.SearchOff,
                                    title = if (historyBorrowings.isEmpty()) "Belum ada riwayat" else "Tidak ada hasil",
                                    message = if (historyBorrowings.isEmpty()) {
                                        "Peminjaman yang sudah selesai akan tampil di sini."
                                    } else {
                                        "Coba ubah kata kunci atau filter yang dipakai."
                                    }
                                )
                            }
                        } else {
                            groupedHistory.forEach { (_, rows) ->
                                item(key = "month-${rows.first().id}") {
                                    ActMonthHeader(ActFormat.monthYear(rows.first().returnDate))
                                }
                                items(rows, key = { it.id }) { row ->
                                    HistoryRow(
                                        borrowing = row,
                                        coverUrl = row.getBookCoverUrl(baseUrl),
                                        fine = fineByBorrowing[row.id]?.firstOrNull(),
                                        onOpen = { onOpenDetail(row.id) }
                                    )
                                }
                            }
                            item {
                                HistoryFooter(
                                    shown = historyBorrowings.size,
                                    total = historyPagination?.total ?: historyBorrowings.size,
                                    canLoadMore = historyPagination?.let {
                                        it.currentPage < it.lastPage
                                    } == true,
                                    onClick = { borrowingViewModel.loadMoreHistory() }
                                )
                            }
                        }
                    }

                    TAB_FINES -> {
                        item {
                            Column(
                                Modifier.padding(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 8.dp),
                                verticalArrangement = Arrangement.spacedBy(12.dp)
                            ) {
                                FineHero(
                                    totalOutstanding = unpaidFines.sumOf { it.outstandingAmount },
                                    running = runningFineTotal,
                                    paid = paidTotal
                                )
                                com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActAlert(
                                    text = "Denda berjalan bertambah sampai staf mengonfirmasi pengembalian. " +
                                        "Mengajukan pengembalian atau membayar tidak menghentikannya.",
                                    tone = BadgeTone.Info,
                                    icon = Icons.Outlined.Info
                                )
                            }
                        }
                        item {
                            ActSectionRow(
                                title = "Perlu dibayar",
                                trailing = "${unpaidFines.size} tagihan"
                            )
                        }
                        if (isLoadingFines && fineCases.isEmpty()) {
                            items(2) { FineSkeleton() }
                        } else if (unpaidFines.isEmpty()) {
                            item {
                                ActEmptyState(
                                    icon = Icons.Outlined.Info,
                                    title = "Tidak ada denda",
                                    message = "Semua kewajiban denda sudah selesai."
                                )
                            }
                        } else {
                            items(unpaidFines, key = { "unpaid-${it.id}" }) { fine ->
                                val borrowing = fine.borrowingId?.let { allBorrowingsById[it] }
                                Box(Modifier.padding(horizontal = 16.dp, vertical = 6.dp)) {
                                    FineCard(
                                        fine = fine,
                                        coverUrl = borrowing?.getBookCoverUrl(baseUrl),
                                        borrowing = borrowing,
                                        onOpenDetail = { onOpenDetail(fine.borrowingId ?: 0) },
                                        onPay = { onOpenFinePayment(fine.id) }
                                    )
                                }
                            }
                        }

                        if (paidFines.isNotEmpty()) {
                            item {
                                ActSectionRow(
                                    title = "Lunas",
                                    trailing = "${paidFines.size} tagihan"
                                )
                            }
                            items(paidFines, key = { "paid-${it.id}" }) { fine ->
                                val borrowing = fine.borrowingId?.let { allBorrowingsById[it] }
                                Box(Modifier.padding(horizontal = 16.dp, vertical = 6.dp)) {
                                    FineCard(
                                        fine = fine,
                                        coverUrl = borrowing?.getBookCoverUrl(baseUrl),
                                        borrowing = borrowing,
                                        onOpenDetail = { onOpenDetail(fine.borrowingId ?: 0) },
                                        onPay = {}
                                    )
                                }
                            }
                        }

                        if (transactions.isNotEmpty()) {
                            item { ActSectionRow(title = "Riwayat pembayaran") }
                            item {
                                Column(
                                    Modifier
                                        .fillMaxWidth()
                                        .background(ActColors.White)
                                        .border(1.dp, ActColors.Line)
                                        .padding(horizontal = 16.dp)
                                ) {
                                    transactions.forEach { (code, transaction) ->
                                        PaymentRow(transaction = transaction, fineCode = code)
                                        Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
                                    }
                                }
                            }
                        }
                        item { Spacer(Modifier.height(8.dp)) }
                    }
                }
            }
        }

        // ==================== SHEET ====================
        ExtensionSheet(
            visible = extendTarget != null,
            borrowing = extendTarget,
            coverUrl = extendTarget?.getBookCoverUrl(baseUrl),
            reason = extendReason,
            onReasonChange = { extendReason = it },
            busy = isProcessing,
            error = error,
            onDismiss = {
                extendTarget = null
                extendReason = ""
                borrowingViewModel.clearError()
            },
            onSubmit = {
                extendTarget?.let { borrowingViewModel.requestExtension(it.id, extendReason.trim()) }
            }
        )

        ReturnSheet(
            visible = returnTarget != null,
            borrowing = returnTarget,
            coverUrl = returnTarget?.getBookCoverUrl(baseUrl),
            busy = isProcessing,
            error = error,
            onDismiss = {
                returnTarget = null
                borrowingViewModel.clearError()
            },
            onConfirm = {
                returnTarget?.let { borrowingViewModel.requestReturn(it.id) }
            }
        )

        FilterSheet(
            visible = showFilterSheet,
            filter = filter,
            onFilterChange = { filter = it },
            onDismiss = { showFilterSheet = false }
        )
    }
}

// ====================================================================================
// KOMPONEN PENDUKUNG
// ====================================================================================

@Composable
private fun NotificationButton(unread: Int, onClick: () -> Unit) {
    Box(
        Modifier
            .size(44.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(ActColors.White)
            .border(1.dp, ActColors.Line, RoundedCornerShape(12.dp))
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        Icon(
            imageVector = if (unread > 0) Icons.Outlined.Notifications else Icons.Outlined.NotificationsNone,
            contentDescription = if (unread > 0) "Notifikasi, ada yang belum dibaca" else "Notifikasi",
            tint = ActColors.Text,
            modifier = Modifier.size(20.dp)
        )
        if (unread > 0) {
            Box(
                Modifier
                    .align(Alignment.TopEnd)
                    .padding(top = 9.dp, end = 10.dp)
                    .size(8.dp)
                    .background(ActColors.Green, CircleShape)
            )
        }
    }
}

@Composable
private fun ActivityTab(
    label: String,
    selected: Boolean,
    badge: Int?,
    modifier: Modifier = Modifier,
    onClick: () -> Unit
) {
    BoxWithConstraints(modifier.fillMaxHeight().clickable(onClick = onClick)) {
        val underlineWidth = maxWidth - 32.dp
        Box(
            Modifier.fillMaxSize(),
            contentAlignment = Alignment.Center
        ) {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(6.dp)
            ) {
                Text(
                    text = label,
                    fontSize = 14.sp,
                    fontWeight = FontWeight.Bold,
                    color = if (selected) ActColors.Green else ActColors.Muted
                )
                if (badge != null) {
                    Box(
                        Modifier
                            .height(18.dp)
                            .widthIn(min = 18.dp)
                            .clip(RoundedCornerShape(4.dp))
                            .background(ActColors.Red)
                            .padding(horizontal = 5.dp),
                        contentAlignment = Alignment.Center
                    ) {
                        Text(
                            "$badge",
                            fontSize = 11.sp,
                            lineHeight = 18.sp,
                            fontWeight = FontWeight.ExtraBold,
                            color = ActColors.White
                        )
                    }
                }
            }
        }
        if (selected) {
            Box(
                Modifier
                    .align(Alignment.BottomCenter)
                    .width(underlineWidth)
                    .height(3.dp)
                    .clip(RoundedCornerShape(2.dp))
                    .background(ActColors.Green)
            )
        }
    }
}

@Composable
private fun HistoryFooter(shown: Int, total: Int, canLoadMore: Boolean, onClick: () -> Unit) {
    Column(
        Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 20.dp, bottom = 24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        Text(
            "Menampilkan $shown dari $total transaksi",
            style = ActText.Extra.copy(fontWeight = FontWeight.Bold),
            textAlign = androidx.compose.ui.text.style.TextAlign.Center
        )
        if (canLoadMore) {
            ActButton(
                label = "Muat Lebih Banyak",
                onClick = onClick,
                style = ActButtonStyle.Secondary
            )
        }
    }
}

@Composable
private fun LoanSkeleton() {
    val alpha = actPulseAlpha()
    Box(Modifier.padding(horizontal = 16.dp, vertical = 6.dp)) {
        Column(
            Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(8.dp))
                .background(ActColors.White)
                .border(1.dp, ActColors.Line, RoundedCornerShape(8.dp))
                .padding(12.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                ActSkeletonBox(Modifier.size(width = 56.dp, height = 84.dp), alpha)
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    ActSkeletonBox(Modifier.width(90.dp).height(18.dp), alpha)
                    ActSkeletonBox(Modifier.fillMaxWidth().height(14.dp), alpha)
                    ActSkeletonBox(Modifier.fillMaxWidth(0.6f).height(14.dp), alpha)
                }
            }
            ActSkeletonBox(Modifier.fillMaxWidth().height(8.dp), alpha)
            ActSkeletonBox(Modifier.fillMaxWidth().height(36.dp), alpha)
        }
    }
}

@Composable
private fun HistorySkeleton() {
    val alpha = actPulseAlpha()
    Row(
        Modifier
            .fillMaxWidth()
            .background(ActColors.White)
            .padding(horizontal = 16.dp, vertical = 14.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        ActSkeletonBox(Modifier.size(width = 56.dp, height = 84.dp), alpha)
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            ActSkeletonBox(Modifier.width(70.dp).height(16.dp), alpha)
            ActSkeletonBox(Modifier.fillMaxWidth().height(14.dp), alpha)
            ActSkeletonBox(Modifier.fillMaxWidth(0.5f).height(12.dp), alpha)
        }
    }
}

@Composable
private fun FineSkeleton() {
    val alpha = actPulseAlpha()
    Box(Modifier.padding(horizontal = 16.dp, vertical = 6.dp)) {
        Column(
            Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(8.dp))
                .background(ActColors.White)
                .border(1.dp, ActColors.Line, RoundedCornerShape(8.dp))
                .padding(12.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                ActSkeletonBox(Modifier.size(width = 56.dp, height = 84.dp), alpha)
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    ActSkeletonBox(Modifier.width(80.dp).height(18.dp), alpha)
                    ActSkeletonBox(Modifier.fillMaxWidth().height(14.dp), alpha)
                }
            }
            ActSkeletonBox(Modifier.fillMaxWidth().height(44.dp), alpha)
        }
    }
}
