package com.pinjaminperpus.mobile_android.ui.screens.history

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.material3.TabRowDefaults.tabIndicatorOffset
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BorrowingResponse
import com.pinjaminperpus.mobile_android.data.remote.response.FineCaseResponse
import com.pinjaminperpus.mobile_android.ui.components.BookCoverImage
import com.pinjaminperpus.mobile_android.ui.theme.*
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BorrowingViewModel

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun HistoryScreen(
    authViewModel: AuthViewModel,
    borrowingViewModel: BorrowingViewModel,
    onNotificationClick: () -> Unit,
    onReturnClick: (String) -> Unit,
    onOpenFinePayment: (Int?) -> Unit,
    onQrScanClick: () -> Unit = {}
) {
    var selectedTab by remember { mutableStateOf(0) }
    var showExtendDialog by remember { mutableStateOf(false) }
    var showExtendReasonInput by remember { mutableStateOf(false) }
    var extendReason by remember { mutableStateOf("") }
    var selectedBorrowingId by remember { mutableStateOf<Int?>(null) }
    var selectedBorrowingTitle by remember { mutableStateOf("") }
    var selectedBorrowingDueDate by remember { mutableStateOf("") }
    var showReturnConfirmDialog by remember { mutableStateOf(false) }
    var returnBorrowingId by remember { mutableStateOf<Int?>(null) }
    var returnBookTitle by remember { mutableStateOf("") }

    // Collect state from ViewModel
    val activeBorrowings by borrowingViewModel.activeBorrowings.collectAsState()
    val historyBorrowings by borrowingViewModel.historyBorrowings.collectAsState()
    val statistics by borrowingViewModel.statistics.collectAsState()
    val isLoadingActive by borrowingViewModel.isLoadingActive.collectAsState()
    val isLoadingHistory by borrowingViewModel.isLoadingHistory.collectAsState()
    val isProcessing by borrowingViewModel.isProcessing.collectAsState()
    val fineCases by borrowingViewModel.fineCases.collectAsState()
    val isLoadingFines by borrowingViewModel.isLoadingFines.collectAsState()
    val error by borrowingViewModel.error.collectAsState()
    val successMessage by borrowingViewModel.successMessage.collectAsState()
    val canUseMemberFeatures by authViewModel.canUseMemberFeatures.collectAsState()
    var showMemberRequiredDialog by remember { mutableStateOf(false) }

    // Load data on first composition
    LaunchedEffect(canUseMemberFeatures) {
        if (canUseMemberFeatures) {
            borrowingViewModel.loadActiveBorrowings()
            borrowingViewModel.loadHistory(refresh = true)
            borrowingViewModel.loadStatistics()
            borrowingViewModel.loadFineCases()
        }
    }

    LaunchedEffect(selectedTab) {
        if (selectedTab == 1 && canUseMemberFeatures) {
            borrowingViewModel.loadFineCases()
            borrowingViewModel.loadStatistics()
        }
    }

    // Show success snackbar
    val snackbarHostState = remember { SnackbarHostState() }
    LaunchedEffect(successMessage) {
        successMessage?.let {
            snackbarHostState.showSnackbar(it)
            borrowingViewModel.clearSuccessMessage()
        }
    }

    // Show error snackbar
    LaunchedEffect(error) {
        error?.let {
            snackbarHostState.showSnackbar(it)
            borrowingViewModel.clearError()
        }
    }

    var isRefreshing by remember { mutableStateOf(false) }
    LaunchedEffect(isLoadingActive, isLoadingHistory) {
        if (!isLoadingActive && !isLoadingHistory) isRefreshing = false
    }

    Box(modifier = Modifier.fillMaxSize()) {
    Scaffold(
        contentWindowInsets = WindowInsets(0, 0, 0, 0),
        snackbarHost = { SnackbarHost(snackbarHostState) }
    ) { scaffoldPadding ->
        PullToRefreshBox(
            isRefreshing = isRefreshing,
            onRefresh = {
                isRefreshing = true
                borrowingViewModel.refresh()
            },
            modifier = Modifier
                .fillMaxSize()
                .padding(scaffoldPadding)
        ) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .background(MaterialTheme.colorScheme.background)
        ) {
            // Top App Bar
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .statusBarsPadding()
                    .padding(horizontal = 20.dp, vertical = 12.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(
                    text = "Riwayat",
                    style = MaterialTheme.typography.headlineSmall,
                    fontWeight = FontWeight.ExtraBold
                )
                IconButton(onClick = onNotificationClick) {
                    Icon(
                        imageVector = Icons.Default.Notifications,
                        contentDescription = "Notifications"
                    )
                }
            }

            // Tabs
            TabRow(
                selectedTabIndex = selectedTab,
                containerColor = MaterialTheme.colorScheme.background,
                indicator = { tabPositions ->
                    TabRowDefaults.Indicator(
                        modifier = Modifier.tabIndicatorOffset(tabPositions[selectedTab]),
                        color = Primary,
                        height = 3.dp
                    )
                },
                divider = { }
            ) {
                Tab(
                    selected = selectedTab == 0,
                    onClick = {
                        selectedTab = 0
                        borrowingViewModel.loadActiveBorrowings()
                    },
                    text = {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(
                                text = "Dipinjam",
                                style = MaterialTheme.typography.titleSmall,
                                fontWeight = if (selectedTab == 0) FontWeight.Bold else FontWeight.Medium
                            )
                            if (activeBorrowings.isNotEmpty()) {
                                Spacer(modifier = Modifier.width(6.dp))
                                Surface(
                                    shape = RoundedCornerShape(50),
                                    color = Primary.copy(alpha = 0.15f)
                                ) {
                                    Text(
                                        text = "${activeBorrowings.size}",
                                        modifier = Modifier.padding(horizontal = 6.dp, vertical = 2.dp),
                                        style = MaterialTheme.typography.labelSmall,
                                        fontWeight = FontWeight.Bold,
                                        color = Primary
                                    )
                                }
                            }
                        }
                    },
                    selectedContentColor = Primary,
                    unselectedContentColor = MaterialTheme.colorScheme.onSurfaceVariant
                )
                Tab(
                    selected = selectedTab == 1,
                    onClick = {
                        selectedTab = 1
                        borrowingViewModel.loadHistory(refresh = true)
                        borrowingViewModel.loadFineCases()
                    },
                    text = {
                        Text(
                            text = "Selesai",
                            style = MaterialTheme.typography.titleSmall,
                            fontWeight = if (selectedTab == 1) FontWeight.Bold else FontWeight.Medium
                        )
                    },
                    selectedContentColor = Primary,
                    unselectedContentColor = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }

            when (selectedTab) {
                0 -> {
                    if (!canUseMemberFeatures) {
                        EmptyState(
                            message = "Fitur riwayat & transaksi hanya untuk member aktif. Ajukan member dari halaman profil.",
                            modifier = Modifier.fillMaxSize()
                        )
                        return@Column
                    }

                    if (isLoadingActive) {
                        LoadingState()
                    } else {
                        ActiveBorrowingsList(
                            borrowings = activeBorrowings,
                            modifier = Modifier,
                            isProcessing = isProcessing,
                            onReturnClick = { borrowing ->
                                returnBorrowingId = borrowing.id
                                returnBookTitle = borrowing.book?.title ?: "Buku"
                                showReturnConfirmDialog = true
                            },
                            onExtendClick = { borrowing ->
                                selectedBorrowingId = borrowing.id
                                selectedBorrowingTitle = borrowing.book?.title ?: "Buku"
                                selectedBorrowingDueDate = borrowing.getFormattedDueDate()
                                extendReason = ""
                                showExtendDialog = true
                            }
                        )
                    }
                }
                1 -> {
                    if (!canUseMemberFeatures) {
                        EmptyState(
                            message = "Fitur riwayat selesai hanya untuk member aktif.",
                            modifier = Modifier.fillMaxSize()
                        )
                        return@Column
                    }

                    if ((isLoadingHistory && historyBorrowings.isEmpty()) || (isLoadingFines && fineCases.isEmpty())) {
                        LoadingState()
                    } else {
                        CompletedBorrowingsList(
                            borrowings = historyBorrowings,
                            fineCases = fineCases,
                            modifier = Modifier,
                            onOpenFinePayment = onOpenFinePayment
                        )
                    }
                }
            }
        }
        } // PullToRefreshBox end
    }

    // QR Scan FAB
    FloatingActionButton(
        onClick = {
            if (!canUseMemberFeatures) {
                showMemberRequiredDialog = true
            } else {
                onQrScanClick()
            }
        },
        containerColor = Primary,
        contentColor = Color.White,
        shape = RoundedCornerShape(16.dp),
        modifier = Modifier
            .size(68.dp)
            .align(Alignment.BottomEnd)
            .padding(end = 16.dp, bottom = 16.dp)
    ) {
        Icon(
            imageVector = Icons.Default.QrCodeScanner,
            contentDescription = "Scan QR",
            modifier = Modifier.size(32.dp)
        )
    }
    } // Box end

    if (showMemberRequiredDialog) {
        AlertDialog(
            onDismissRequest = { showMemberRequiredDialog = false },
            title = { Text("Perlu Menjadi Member") },
            text = { Text("Fitur ini hanya tersedia untuk member aktif. Silakan ajukan member pada halaman profil.") },
            confirmButton = {
                TextButton(onClick = { showMemberRequiredDialog = false }) {
                    Text("Mengerti")
                }
            }
        )
    }

    // Return confirmation dialog
    if (showReturnConfirmDialog && returnBorrowingId != null) {
        AlertDialog(
            onDismissRequest = { showReturnConfirmDialog = false },
            icon = {
                Icon(
                    imageVector = Icons.Default.KeyboardReturn,
                    contentDescription = null,
                    tint = Primary
                )
            },
            title = {
                Text(
                    text = "Ajukan Pengembalian",
                    fontWeight = FontWeight.Bold
                )
            },
            text = {
                Text(
                    text = "Ajukan pengembalian buku \"$returnBookTitle\"? Serahkan buku ke petugas untuk konfirmasi pengembalian."
                )
            },
            confirmButton = {
                Button(
                    onClick = {
                        returnBorrowingId?.let { id ->
                            borrowingViewModel.requestReturn(id)
                        }
                        showReturnConfirmDialog = false
                    },
                    enabled = !isProcessing,
                    colors = ButtonDefaults.buttonColors(containerColor = Primary)
                ) {
                    if (isProcessing) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(16.dp),
                            strokeWidth = 2.dp,
                            color = Color.White
                        )
                        Spacer(modifier = Modifier.width(8.dp))
                    }
                    Text("Ajukan")
                }
            },
            dismissButton = {
                TextButton(onClick = { showReturnConfirmDialog = false }) {
                    Text("Batal")
                }
            }
        )
    }

    // Extend dialog
    if (showExtendDialog && selectedBorrowingId != null) {
        AlertDialog(
            onDismissRequest = {
                showExtendDialog = false
                showExtendReasonInput = false
            },
            icon = {
                Icon(
                    imageVector = Icons.Default.EventRepeat,
                    contentDescription = null,
                    tint = Primary
                )
            },
            title = {
                Text(
                    text = "Perpanjang Peminjaman",
                    fontWeight = FontWeight.Bold
                )
            },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text("Buku: $selectedBorrowingTitle")
                    Text("Jatuh tempo saat ini: $selectedBorrowingDueDate")
                    Text(
                        text = "Perpanjangan akan menambah 7 hari dari tanggal jatuh tempo.",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                    Spacer(modifier = Modifier.height(4.dp))
                    OutlinedTextField(
                        value = extendReason,
                        onValueChange = { extendReason = it },
                        label = { Text("Alasan perpanjangan *") },
                        placeholder = { Text("Contoh: Belum selesai membaca") },
                        modifier = Modifier.fillMaxWidth(),
                        minLines = 2,
                        maxLines = 4
                    )
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        selectedBorrowingId?.let { id ->
                            borrowingViewModel.requestExtension(id, extendReason)
                        }
                        showExtendDialog = false
                        showExtendReasonInput = false
                    },
                    enabled = !isProcessing && extendReason.isNotBlank(),
                    colors = ButtonDefaults.buttonColors(containerColor = Primary)
                ) {
                    if (isProcessing) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(16.dp),
                            strokeWidth = 2.dp,
                            color = Color.White
                        )
                        Spacer(modifier = Modifier.width(8.dp))
                    }
                    Text("Ajukan Perpanjangan")
                }
            },
            dismissButton = {
                TextButton(onClick = {
                    showExtendDialog = false
                    showExtendReasonInput = false
                }) {
                    Text("Batal")
                }
            }
        )
    }
}

@Composable
private fun LoadingState() {
    Box(
        modifier = Modifier.fillMaxSize(),
        contentAlignment = Alignment.Center
    ) {
        CircularProgressIndicator(color = Primary)
    }
}

@Composable
private fun ActiveBorrowingsList(
    borrowings: List<BorrowingResponse>,
    modifier: Modifier = Modifier,
    isProcessing: Boolean,
    onReturnClick: (BorrowingResponse) -> Unit,
    onExtendClick: (BorrowingResponse) -> Unit
) {
    if (borrowings.isEmpty()) {
        EmptyState(
            message = "Tidak ada buku yang sedang dipinjam",
            modifier = modifier
        )
    } else {
        LazyColumn(
            modifier = modifier.fillMaxSize(),
            contentPadding = PaddingValues(start = 16.dp, top = 16.dp, end = 16.dp, bottom = 96.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            items(borrowings, key = { it.id }) { borrowing ->
                ActiveBorrowingCard(
                    borrowing = borrowing,
                    isProcessing = isProcessing,
                    onReturnClick = { onReturnClick(borrowing) },
                    onExtendClick = { onExtendClick(borrowing) }
                )
            }
        }
    }
}

@Composable
private fun ActiveBorrowingCard(
    borrowing: BorrowingResponse,
    isProcessing: Boolean,
    onReturnClick: () -> Unit,
    onExtendClick: () -> Unit
) {
    val isOverdue = borrowing.isOverdue
    val isUrgent = borrowing.daysRemaining in 0..2 && !isOverdue
    val isPending = borrowing.isPending
    val isWaitingReturn = borrowing.isWaitingReturn
    val daysRemaining = borrowing.daysRemaining
    val progress = if (daysRemaining >= 0) {
        1f - (daysRemaining / 14f).coerceIn(0f, 1f)
    } else {
        1f // fully overdue
    }

    val storageBaseUrl = ApiConfig.getStorageBaseUrl()

    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(
            containerColor = MaterialTheme.colorScheme.surface
        ),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Column(
            modifier = Modifier.padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            Row(
                horizontalArrangement = Arrangement.spacedBy(16.dp)
            ) {
                // Book Cover
                BookCoverImage(
                    coverUrl = borrowing.getBookCoverUrl(storageBaseUrl),
                    bookTitle = borrowing.book?.title ?: "",
                    modifier = Modifier
                        .width(96.dp)
                        .aspectRatio(2f / 3f),
                    cornerRadius = 8.dp
                )

                // Info
                Column(
                    modifier = Modifier.weight(1f),
                    verticalArrangement = Arrangement.spacedBy(4.dp)
                ) {
                    Text(
                        text = borrowing.book?.title ?: "Buku",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold,
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis
                    )

                    Text(
                        text = borrowing.book?.author ?: "",
                        style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )

                    Spacer(modifier = Modifier.height(4.dp))

                    // Status Badge
                    Surface(
                        shape = RoundedCornerShape(50),
                        color = when {
                            isOverdue -> Error.copy(alpha = 0.2f)
                            isPending -> Warning.copy(alpha = 0.2f)
                            isWaitingReturn -> Info.copy(alpha = 0.2f)
                            isUrgent -> Warning.copy(alpha = 0.2f)
                            else -> MaterialTheme.colorScheme.surfaceVariant
                        }
                    ) {
                        Row(
                            modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(6.dp)
                        ) {
                            Icon(
                                imageVector = when {
                                    isOverdue -> Icons.Default.Warning
                                    isPending -> Icons.Default.HourglassTop
                                    isWaitingReturn -> Icons.Default.AssignmentReturn
                                    isUrgent -> Icons.Default.PriorityHigh
                                    else -> Icons.Default.CalendarToday
                                },
                                contentDescription = null,
                                modifier = Modifier.size(14.dp),
                                tint = when {
                                    isOverdue -> Error
                                    isPending -> Warning
                                    isWaitingReturn -> Info
                                    isUrgent -> Warning
                                    else -> MaterialTheme.colorScheme.onSurfaceVariant
                                }
                            )
                            Text(
                                text = when {
                                    isOverdue -> "Terlambat ${-daysRemaining} hari"
                                    isPending -> "Menunggu Konfirmasi"
                                    isWaitingReturn -> "Menunggu Pengembalian"
                                    isUrgent && daysRemaining == 0 -> "Jatuh tempo hari ini"
                                    isUrgent && daysRemaining == 1 -> "Jatuh tempo besok"
                                    else -> "Jatuh tempo: ${borrowing.getFormattedDueDate()}"
                                },
                                style = MaterialTheme.typography.labelSmall,
                                fontWeight = FontWeight.Bold,
                                color = when {
                                    isOverdue -> Error
                                    isPending -> Color(0xFFF57C00)
                                    isWaitingReturn -> Info
                                    isUrgent -> Color(0xFFF57C00)
                                    else -> MaterialTheme.colorScheme.onSurface
                                }
                            )
                        }
                    }
                }
            }

            // Progress Bar (only for active/overdue)
            if (borrowing.isActive || isOverdue) {
                Column(
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween
                    ) {
                        Text(
                            text = if (isOverdue) "Terlambat" else "Sisa waktu",
                            style = MaterialTheme.typography.labelSmall,
                            color = if (isOverdue) Error else MaterialTheme.colorScheme.onSurfaceVariant
                        )
                        Text(
                            text = if (isOverdue) "${-daysRemaining} hari" else "$daysRemaining hari",
                            style = MaterialTheme.typography.labelSmall,
                            fontWeight = FontWeight.Bold,
                            color = if (isOverdue) Error else MaterialTheme.colorScheme.onSurface
                        )
                    }

                    LinearProgressIndicator(
                        progress = { progress },
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(8.dp)
                            .clip(RoundedCornerShape(4.dp)),
                        color = if (isOverdue) Error else Primary,
                        trackColor = MaterialTheme.colorScheme.surfaceVariant
                    )
                }
            }

            // Fine warning for overdue
            if (isOverdue && borrowing.calculatedFine > 0) {
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    shape = RoundedCornerShape(8.dp),
                    color = Error.copy(alpha = 0.1f)
                ) {
                    Row(
                        modifier = Modifier.padding(12.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Text(
                            text = "Estimasi Denda",
                            style = MaterialTheme.typography.labelMedium,
                            color = Error
                        )
                        Text(
                            text = "Rp ${String.format("%,d", borrowing.calculatedFine)}",
                            style = MaterialTheme.typography.labelMedium,
                            fontWeight = FontWeight.Bold,
                            color = Error
                        )
                    }
                }
            }

            // Action Buttons (only for active/overdue borrowings, not pending or waiting_return)
            if (borrowing.canRequestReturn) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    Button(
                        onClick = onReturnClick,
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(8.dp),
                        enabled = !isProcessing,
                        colors = ButtonDefaults.buttonColors(
                            containerColor = if (isOverdue || isUrgent) Primary else Primary.copy(alpha = 0.1f)
                        )
                    ) {
                        Icon(
                            imageVector = Icons.Default.KeyboardReturn,
                            contentDescription = null,
                            modifier = Modifier.size(18.dp),
                            tint = if (isOverdue || isUrgent) Color.White else Primary
                        )
                        Spacer(modifier = Modifier.width(8.dp))
                        Text(
                            text = "Kembalikan",
                            fontWeight = FontWeight.Bold,
                            color = if (isOverdue || isUrgent) Color.White else Primary
                        )
                    }

                    if (borrowing.canExtend) {
                        OutlinedButton(
                            onClick = onExtendClick,
                            modifier = Modifier.weight(1f),
                            shape = RoundedCornerShape(8.dp),
                            enabled = !isProcessing
                        ) {
                            Text(
                                text = "Perpanjang",
                                fontWeight = FontWeight.Bold
                            )
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun CompletedBorrowingsList(
    borrowings: List<BorrowingResponse>,
    fineCases: List<FineCaseResponse>,
    modifier: Modifier = Modifier,
    onOpenFinePayment: (Int?) -> Unit
) {
    if (borrowings.isEmpty()) {
        EmptyState(
            message = "Belum ada riwayat peminjaman",
            modifier = modifier
        )
    } else {
        LazyColumn(
            modifier = modifier.fillMaxSize(),
            contentPadding = PaddingValues(start = 16.dp, top = 16.dp, end = 16.dp, bottom = 96.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            items(borrowings, key = { it.id }) { borrowing ->
                val fineCase = fineCases.firstOrNull { it.borrowingId == borrowing.id }
                CompletedBorrowingCard(
                    borrowing = borrowing,
                    fineCase = fineCase,
                    onOpenFinePayment = onOpenFinePayment
                )
            }
        }
    }
}

@Composable
private fun CompletedBorrowingCard(
    borrowing: BorrowingResponse,
    fineCase: FineCaseResponse?,
    onOpenFinePayment: (Int?) -> Unit
) {
    val isOnTime = borrowing.fine == 0
    val outstandingFine = fineCase?.outstandingAmount ?: 0
    val hasOutstandingFine = outstandingFine > 0

    val storageBaseUrl = ApiConfig.getStorageBaseUrl()

    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(
            containerColor = MaterialTheme.colorScheme.surface
        ),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Column(
            modifier = Modifier.padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Row(
                horizontalArrangement = Arrangement.spacedBy(16.dp)
            ) {
                // Book Cover
                BookCoverImage(
                    coverUrl = borrowing.getBookCoverUrl(storageBaseUrl),
                    bookTitle = borrowing.book?.title ?: "",
                    modifier = Modifier
                        .width(72.dp)
                        .aspectRatio(2f / 3f),
                    cornerRadius = 8.dp
                )

                Column(
                    modifier = Modifier.weight(1f),
                    verticalArrangement = Arrangement.spacedBy(4.dp)
                ) {
                    Text(
                        text = borrowing.book?.title ?: "Buku",
                        style = MaterialTheme.typography.titleSmall,
                        fontWeight = FontWeight.Bold,
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis
                    )

                    Text(
                        text = borrowing.book?.author ?: "",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )

                    Spacer(modifier = Modifier.height(4.dp))

                    Text(
                        text = "${borrowing.getFormattedBorrowDate()} - ${borrowing.getFormattedReturnDate()}",
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }

                // Status Badge
                Surface(
                    shape = RoundedCornerShape(50),
                    color = when {
                        isOnTime -> Success.copy(alpha = 0.1f)
                        hasOutstandingFine -> Error.copy(alpha = 0.1f)
                        else -> Success.copy(alpha = 0.1f)
                    }
                ) {
                    Text(
                        text = when {
                            isOnTime -> "Tepat Waktu"
                            hasOutstandingFine -> "Belum Dibayar"
                            else -> "Denda Lunas"
                        },
                        modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp),
                        style = MaterialTheme.typography.labelSmall,
                        fontWeight = FontWeight.Bold,
                        color = when {
                            isOnTime -> Success
                            hasOutstandingFine -> Error
                            else -> Success
                        }
                    )
                }
            }

            if (!isOnTime && borrowing.fine > 0) {
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    shape = RoundedCornerShape(8.dp),
                    color = if (hasOutstandingFine) Error.copy(alpha = 0.1f) else Success.copy(alpha = 0.1f)
                ) {
                    Column(
                        modifier = Modifier.padding(12.dp),
                        verticalArrangement = Arrangement.spacedBy(4.dp)
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text(
                                text = "Total Denda",
                                style = MaterialTheme.typography.labelMedium,
                                fontWeight = FontWeight.Bold,
                                color = if (hasOutstandingFine) Error else Success
                            )
                            Text(
                                text = "Rp ${String.format("%,d", borrowing.fine)}",
                                style = MaterialTheme.typography.labelMedium,
                                fontWeight = FontWeight.Bold,
                                color = if (hasOutstandingFine) Error else Success
                            )
                        }
                        Text(
                            text = if (hasOutstandingFine) {
                                "Denda belum dibayar. Ketuk tombol bayar untuk lanjut ke halaman pembayaran."
                            } else {
                                "Denda sudah dibayar. Status riwayat sudah hijau."
                            },
                            style = MaterialTheme.typography.labelSmall,
                            color = if (hasOutstandingFine) Error else Success
                        )

                        if (hasOutstandingFine) {
                            Button(
                                onClick = { onOpenFinePayment(borrowing.id) },
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = Primary)
                            ) {
                                Icon(
                                    imageVector = Icons.Default.Payments,
                                    contentDescription = null,
                                    tint = Color.White
                                )
                                Spacer(modifier = Modifier.width(8.dp))
                                Text(
                                    text = "Bayar Denda (Rp ${String.format("%,d", outstandingFine)})",
                                    color = Color.White,
                                    fontWeight = FontWeight.Bold
                                )
                            }
                        }
                        // Show book condition detail if damaged or lost
                        if (borrowing.bookCondition == "damaged" || borrowing.bookCondition == "lost") {
                            Text(
                                text = when (borrowing.bookCondition) {
                                    "damaged" -> "📕 Termasuk denda kerusakan buku"
                                    "lost" -> "📕 Termasuk denda kehilangan buku"
                                    else -> ""
                                },
                                style = MaterialTheme.typography.labelSmall,
                                color = Error.copy(alpha = 0.8f)
                            )
                        }
                    }
                }
            }

            // Book condition badge for returned books
            if (borrowing.bookCondition != null && borrowing.bookCondition != "good") {
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    shape = RoundedCornerShape(8.dp),
                    color = when (borrowing.bookCondition) {
                        "damaged" -> Color(0xFFFFF3E0)
                        "lost" -> Error.copy(alpha = 0.05f)
                        "poor" -> Color(0xFFFFF8E1)
                        else -> MaterialTheme.colorScheme.surfaceVariant
                    }
                ) {
                    Row(
                        modifier = Modifier.padding(12.dp),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(
                            imageVector = when (borrowing.bookCondition) {
                                "damaged" -> Icons.Default.BrokenImage
                                "lost" -> Icons.Default.SearchOff
                                else -> Icons.Default.MenuBook
                            },
                            contentDescription = null,
                            modifier = Modifier.size(16.dp),
                            tint = when (borrowing.bookCondition) {
                                "damaged" -> Color(0xFFE65100)
                                "lost" -> Error
                                else -> Color(0xFFF9A825)
                            }
                        )
                        Text(
                            text = when (borrowing.bookCondition) {
                                "fair" -> "Kondisi Buku: Cukup Baik"
                                "poor" -> "Kondisi Buku: Kurang Baik"
                                "damaged" -> "Kondisi Buku: Rusak"
                                "lost" -> "Buku Hilang"
                                else -> "Kondisi: ${borrowing.bookCondition}"
                            },
                            style = MaterialTheme.typography.labelSmall,
                            fontWeight = FontWeight.Medium,
                            color = when (borrowing.bookCondition) {
                                "damaged" -> Color(0xFFE65100)
                                "lost" -> Error
                                else -> Color(0xFFF9A825)
                            }
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun FineManagementSection(
    fineCases: List<FineCaseResponse>,
    outstandingFines: Int,
    totalFinesPaid: Int,
    selectedFineIds: Set<Int>,
    isCreatingFinePayment: Boolean,
    onToggleFine: (Int) -> Unit,
    onSelectAll: () -> Unit,
    onClearSelection: () -> Unit,
    onPaySingle: (Int) -> Unit,
    onPaySelected: () -> Unit
) {
    val payableFines = fineCases.filter { it.outstandingAmount > 0 }
    val selectedTotal = payableFines
        .filter { selectedFineIds.contains(it.id) }
        .sumOf { it.outstandingAmount }

    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 12.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Card(
            modifier = Modifier.fillMaxWidth(),
            shape = RoundedCornerShape(18.dp),
            colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
            elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
        ) {
            Column(
                modifier = Modifier.padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp)
            ) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Column {
                        Text(
                            text = "Pembayaran Denda",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.ExtraBold
                        )
                        Text(
                            text = "Kelola pembayaran dari riwayat selesai",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }

                    Surface(
                        shape = RoundedCornerShape(50),
                        color = if (outstandingFines > 0) Error.copy(alpha = 0.12f) else Success.copy(alpha = 0.12f)
                    ) {
                        Text(
                            text = if (outstandingFines > 0) "Belum Lunas" else "Lunas",
                            modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                            style = MaterialTheme.typography.labelMedium,
                            color = if (outstandingFines > 0) Error else Success,
                            fontWeight = FontWeight.Bold
                        )
                    }
                }

                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    Surface(
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(12.dp),
                        color = Error.copy(alpha = 0.08f)
                    ) {
                        Column(modifier = Modifier.padding(12.dp)) {
                            Text(
                                text = "Tunggakan",
                                style = MaterialTheme.typography.labelSmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                            Text(
                                text = "Rp ${String.format("%,d", outstandingFines)}",
                                style = MaterialTheme.typography.titleMedium,
                                fontWeight = FontWeight.ExtraBold,
                                color = Error
                            )
                        }
                    }

                    Surface(
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(12.dp),
                        color = Success.copy(alpha = 0.08f)
                    ) {
                        Column(modifier = Modifier.padding(12.dp)) {
                            Text(
                                text = "Sudah Dibayar",
                                style = MaterialTheme.typography.labelSmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                            Text(
                                text = "Rp ${String.format("%,d", totalFinesPaid)}",
                                style = MaterialTheme.typography.titleMedium,
                                fontWeight = FontWeight.ExtraBold,
                                color = Success
                            )
                        }
                    }
                }

                if (payableFines.isEmpty()) {
                    Surface(
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(12.dp),
                        color = Success.copy(alpha = 0.08f)
                    ) {
                        Row(
                            modifier = Modifier.padding(12.dp),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(
                                imageVector = Icons.Default.CheckCircle,
                                contentDescription = null,
                                tint = Success,
                                modifier = Modifier.size(18.dp)
                            )
                            Text(
                                text = "Tidak ada denda aktif untuk dibayar.",
                                style = MaterialTheme.typography.bodySmall,
                                color = Success,
                                fontWeight = FontWeight.SemiBold
                            )
                        }
                    }
                } else {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        TextButton(onClick = onSelectAll) { Text("Pilih Semua") }
                        TextButton(onClick = onClearSelection) { Text("Reset") }
                    }

                    payableFines.forEach { fine ->
                        Surface(
                            modifier = Modifier.fillMaxWidth(),
                            shape = RoundedCornerShape(12.dp),
                            color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.4f)
                        ) {
                            Row(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .padding(12.dp),
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(10.dp)
                            ) {
                                Checkbox(
                                    checked = selectedFineIds.contains(fine.id),
                                    onCheckedChange = { onToggleFine(fine.id) }
                                )

                                Column(modifier = Modifier.weight(1f)) {
                                    Text(
                                        text = fine.code,
                                        style = MaterialTheme.typography.labelLarge,
                                        fontWeight = FontWeight.Bold
                                    )
                                    Text(
                                        text = "Tagihan: Rp ${String.format("%,d", fine.outstandingAmount)}",
                                        style = MaterialTheme.typography.bodySmall,
                                        color = MaterialTheme.colorScheme.onSurfaceVariant
                                    )
                                }

                                OutlinedButton(
                                    onClick = { onPaySingle(fine.id) },
                                    enabled = !isCreatingFinePayment
                                ) {
                                    Text("Bayar")
                                }
                            }
                        }
                    }

                    Button(
                        onClick = onPaySelected,
                        enabled = selectedFineIds.isNotEmpty() && !isCreatingFinePayment,
                        modifier = Modifier.fillMaxWidth(),
                        colors = ButtonDefaults.buttonColors(containerColor = Primary)
                    ) {
                        if (isCreatingFinePayment) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(16.dp),
                                strokeWidth = 2.dp,
                                color = Color.White
                            )
                            Spacer(modifier = Modifier.width(8.dp))
                        }
                        Text(
                            text = if (isCreatingFinePayment) {
                                "Menyiapkan pembayaran..."
                            } else {
                                "Bayar Terpilih (${selectedFineIds.size}) • Rp ${String.format("%,d", selectedTotal)}"
                            },
                            color = Color.White,
                            fontWeight = FontWeight.Bold
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun EmptyState(
    message: String,
    modifier: Modifier = Modifier
) {
    Box(
        modifier = modifier.fillMaxSize(),
        contentAlignment = Alignment.Center
    ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            Icon(
                imageVector = Icons.Default.MenuBook,
                contentDescription = null,
                modifier = Modifier.size(64.dp),
                tint = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.5f)
            )
            Text(
                text = message,
                style = MaterialTheme.typography.bodyLarge,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}
