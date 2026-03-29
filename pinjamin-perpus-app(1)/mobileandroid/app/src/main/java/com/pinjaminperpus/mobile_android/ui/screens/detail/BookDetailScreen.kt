package com.pinjaminperpus.mobile_android.ui.screens.detail

import androidx.compose.animation.animateContentSize
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material.icons.outlined.FavoriteBorder
import androidx.compose.material3.*
import androidx.compose.material3.TabRowDefaults.tabIndicatorOffset
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReviewReplyResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReviewResponse
import com.pinjaminperpus.mobile_android.ui.components.BookCoverImage
import com.pinjaminperpus.mobile_android.ui.components.SuccessDialog
import com.pinjaminperpus.mobile_android.ui.theme.*
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookDetailViewModel

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun BookDetailScreen(
    bookId: String,
    authViewModel: AuthViewModel,
    bookDetailViewModel: BookDetailViewModel,
    onBackClick: () -> Unit,
    onBorrowSuccess: () -> Unit
) {
    // Load book detail on launch
    LaunchedEffect(bookId) {
        val id = bookId.toIntOrNull() ?: 0
        if (id > 0) {
            bookDetailViewModel.loadBookDetail(id)
        }
    }

    // Observe ViewModel states
    val book by bookDetailViewModel.book.collectAsState()
    val reviews by bookDetailViewModel.reviews.collectAsState()
    val canReview by bookDetailViewModel.canReview.collectAsState()
    val hasActiveBorrowing by bookDetailViewModel.hasActiveBorrowing.collectAsState()
    val memberReview by bookDetailViewModel.memberReview.collectAsState()
    val isLoading by bookDetailViewModel.isLoading.collectAsState()
    val error by bookDetailViewModel.error.collectAsState()
    val ratingDistribution by bookDetailViewModel.ratingDistribution.collectAsState()
    val isSubmittingReview by bookDetailViewModel.isSubmittingReview.collectAsState()
    val reviewSuccess by bookDetailViewModel.reviewSuccess.collectAsState()
    val reviewError by bookDetailViewModel.reviewError.collectAsState()
    val filterRating by bookDetailViewModel.filterRating.collectAsState()
    val isFavorited by bookDetailViewModel.isFavorited.collectAsState()
    val reviewReplies by bookDetailViewModel.reviewReplies.collectAsState()
    val isBorrowing by bookDetailViewModel.isBorrowing.collectAsState()
    val borrowSuccess by bookDetailViewModel.borrowSuccess.collectAsState()
    val borrowError by bookDetailViewModel.borrowError.collectAsState()
    val canUseMemberFeatures by authViewModel.canUseMemberFeatures.collectAsState()

    // Local UI state
    var selectedTab by remember { mutableStateOf(0) }
    var showBorrowDialog by remember { mutableStateOf(false) }
    var showMemberRequiredDialog by remember { mutableStateOf(false) }
    var memberRequiredMessage by remember { mutableStateOf("Fitur ini memerlukan akun member aktif.") }

    // Snackbar for review feedback
    val snackbarHostState = remember { SnackbarHostState() }
    LaunchedEffect(reviewSuccess) {
        reviewSuccess?.let {
            snackbarHostState.showSnackbar(it)
            bookDetailViewModel.clearReviewSuccess()
        }
    }
    LaunchedEffect(reviewError) {
        reviewError?.let {
            snackbarHostState.showSnackbar(it)
            bookDetailViewModel.clearReviewError()
        }
    }

    // Loading state
    if (isLoading && book == null) {
        Box(
            modifier = Modifier.fillMaxSize(),
            contentAlignment = Alignment.Center
        ) {
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(16.dp)
            ) {
                CircularProgressIndicator(color = Primary)
                Text(
                    text = "Memuat detail buku...",
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }
        return
    }

    // Error state
    if (error != null && book == null) {
        Box(
            modifier = Modifier.fillMaxSize(),
            contentAlignment = Alignment.Center
        ) {
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(16.dp),
                modifier = Modifier.padding(32.dp)
            ) {
                Icon(
                    imageVector = Icons.Default.CloudOff,
                    contentDescription = null,
                    modifier = Modifier.size(64.dp),
                    tint = MaterialTheme.colorScheme.onSurfaceVariant
                )
                Text(
                    text = error ?: "Terjadi kesalahan",
                    style = MaterialTheme.typography.bodyLarge,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    textAlign = TextAlign.Center
                )
                Button(
                    onClick = { bookDetailViewModel.refresh() },
                    colors = ButtonDefaults.buttonColors(containerColor = Primary),
                    shape = RoundedCornerShape(12.dp)
                ) {
                    Icon(Icons.Default.Refresh, null, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(8.dp))
                    Text("Coba Lagi")
                }
                TextButton(onClick = onBackClick) {
                    Text("Kembali")
                }
            }
        }
        return
    }

    var isRefreshing by remember { mutableStateOf(false) }
    LaunchedEffect(isLoading) {
        if (!isLoading) isRefreshing = false
    }

    val currentBook = book ?: return
    val isAvailable = currentBook.effectiveAvailable
    val baseUrl = remember { ApiConfig.getStorageBaseUrl() }
    val coverUrl = remember(currentBook.cover) { currentBook.getCoverUrl(baseUrl) }

    Scaffold(
        snackbarHost = { SnackbarHost(snackbarHostState) },
        topBar = {
            TopAppBar(
                title = { },
                navigationIcon = {
                    IconButton(onClick = onBackClick) {
                        Icon(
                            imageVector = Icons.Default.ArrowBackIosNew,
                            contentDescription = "Back"
                        )
                    }
                },
                actions = {
                    IconButton(onClick = { /* Share */ }) {
                        Icon(
                            imageVector = Icons.Default.Share,
                            contentDescription = "Share"
                        )
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = Color.Transparent
                )
            )
        },
        bottomBar = {
            Surface(
                modifier = Modifier.fillMaxWidth(),
                color = MaterialTheme.colorScheme.surface,
                shadowElevation = 8.dp
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(16.dp)
                        .navigationBarsPadding(),
                    horizontalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    // Favorite Button
                    OutlinedButton(
                        onClick = {
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Tambahkan favorit hanya tersedia untuk member aktif. Silakan ajukan member di profil."
                                showMemberRequiredDialog = true
                            } else {
                                bookDetailViewModel.toggleFavorite()
                            }
                        },
                        modifier = Modifier.size(52.dp),
                        shape = RoundedCornerShape(12.dp),
                        contentPadding = PaddingValues(0.dp)
                    ) {
                        Icon(
                            imageVector = if (isFavorited) Icons.Default.Favorite else Icons.Outlined.FavoriteBorder,
                            contentDescription = "Favorite",
                            tint = if (isFavorited) Error else MaterialTheme.colorScheme.onSurface
                        )
                    }

                    // Borrow Button
                    Button(
                        onClick = {
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Fitur pinjam buku hanya untuk member aktif. Silakan ajukan member di profil."
                                showMemberRequiredDialog = true
                            } else {
                                showBorrowDialog = true
                            }
                        },
                        modifier = Modifier
                            .weight(1f)
                            .height(52.dp),
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = if (isAvailable) Primary else Color.Gray
                        ),
                        enabled = isAvailable
                    ) {
                        Text(
                            text = if (isAvailable) "Pinjam Buku" else "Tidak Tersedia",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold
                        )
                        if (isAvailable) {
                            Spacer(modifier = Modifier.width(8.dp))
                            Icon(
                                imageVector = Icons.Default.ArrowForward,
                                contentDescription = null,
                                modifier = Modifier.size(20.dp)
                            )
                        }
                    }
                }
            }
        }
    ) { padding ->
        PullToRefreshBox(
            isRefreshing = isRefreshing,
            onRefresh = {
                isRefreshing = true
                bookDetailViewModel.refresh()
            },
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
        ) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .background(MaterialTheme.colorScheme.background)
                .verticalScroll(rememberScrollState()),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Spacer(modifier = Modifier.height(16.dp))

            // Book Cover
            Box(
                modifier = Modifier
                    .width(176.dp)
                    .aspectRatio(2f / 3f)
                    .shadow(16.dp, RoundedCornerShape(8.dp))
                    .clip(RoundedCornerShape(8.dp)),
                contentAlignment = Alignment.Center
            ) {
                BookCoverImage(
                    coverUrl = coverUrl,
                    bookTitle = currentBook.title,
                    modifier = Modifier.fillMaxSize(),
                    cornerRadius = 8.dp
                )
            }

            Spacer(modifier = Modifier.height(24.dp))

            // Book Title
            Text(
                text = currentBook.title,
                style = MaterialTheme.typography.headlineMedium,
                fontWeight = FontWeight.Bold,
                textAlign = TextAlign.Center,
                modifier = Modifier.padding(horizontal = 20.dp)
            )

            Spacer(modifier = Modifier.height(4.dp))

            // Author
            Text(
                text = currentBook.author,
                style = MaterialTheme.typography.bodyLarge,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )

            Spacer(modifier = Modifier.height(8.dp))

            // Rating
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(4.dp)
            ) {
                val rating = currentBook.effectiveRating
                repeat(5) { index ->
                    Icon(
                        imageVector = when {
                            index < rating.toInt() -> Icons.Filled.Star
                            index < rating -> Icons.Filled.StarHalf
                            else -> Icons.Filled.StarOutline
                        },
                        contentDescription = null,
                        tint = Warning,
                        modifier = Modifier.size(20.dp)
                    )
                }
                Spacer(modifier = Modifier.width(4.dp))
                Text(
                    text = String.format("%.1f", currentBook.effectiveRating),
                    style = MaterialTheme.typography.labelLarge,
                    fontWeight = FontWeight.Bold
                )
                Text(
                    text = "(${formatNumber(currentBook.effectiveReviewCount)} Ulasan)",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }

            Spacer(modifier = Modifier.height(16.dp))

            // Availability Badge
            Surface(
                shape = RoundedCornerShape(50),
                color = if (isAvailable) Success.copy(alpha = 0.1f) else Error.copy(alpha = 0.1f),
                border = ButtonDefaults.outlinedButtonBorder.copy(
                    brush = Brush.linearGradient(
                        colors = listOf(
                            if (isAvailable) Success.copy(alpha = 0.2f) else Error.copy(alpha = 0.2f),
                            if (isAvailable) Success.copy(alpha = 0.2f) else Error.copy(alpha = 0.2f)
                        )
                    )
                )
            ) {
                Row(
                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 6.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(6.dp)
                ) {
                    Box(
                        modifier = Modifier
                            .size(8.dp)
                            .background(
                                if (isAvailable) Success else Error,
                                RoundedCornerShape(50)
                            )
                    )
                    Text(
                        text = if (isAvailable) "Tersedia • ${currentBook.availableStock} Stok" else "Tidak Tersedia",
                        style = MaterialTheme.typography.labelMedium,
                        fontWeight = FontWeight.Bold,
                        color = if (isAvailable) Success else Error,
                        letterSpacing = 0.5.sp
                    )
                }
            }

            Spacer(modifier = Modifier.height(24.dp))

            // Metadata Cards - all book information from database
            Row(
                modifier = Modifier
                    .horizontalScroll(rememberScrollState())
                    .padding(horizontal = 20.dp),
                horizontalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                MetadataCard("Kategori", currentBook.category?.name ?: "-")
                MetadataCard("Halaman", "${currentBook.pages ?: 0} Hal")
                MetadataCard("Bahasa", currentBook.language ?: "Indonesia")
                MetadataCard("Tahun", "${currentBook.publishYear ?: "-"}")
                MetadataCard("Penerbit", currentBook.publisher ?: "-")
                if (!currentBook.isbn.isNullOrEmpty()) {
                    MetadataCard("ISBN", currentBook.isbn.takeLast(7))
                }
                MetadataCard("Stok", "${currentBook.stock}")
            }

            Spacer(modifier = Modifier.height(24.dp))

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
                }
            ) {
                Tab(
                    selected = selectedTab == 0,
                    onClick = { selectedTab = 0 },
                    text = {
                        Text(
                            text = "Deskripsi",
                            fontWeight = if (selectedTab == 0) FontWeight.Bold else FontWeight.Medium
                        )
                    },
                    selectedContentColor = Primary,
                    unselectedContentColor = MaterialTheme.colorScheme.onSurfaceVariant
                )
                Tab(
                    selected = selectedTab == 1,
                    onClick = { selectedTab = 1 },
                    text = {
                        Text(
                            text = "Ulasan (${currentBook.effectiveReviewCount})",
                            fontWeight = if (selectedTab == 1) FontWeight.Bold else FontWeight.Medium
                        )
                    },
                    selectedContentColor = Primary,
                    unselectedContentColor = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }

            // Tab Content
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .animateContentSize()
            ) {
                when (selectedTab) {
                    0 -> DescriptionTab(currentBook)
                    1 -> ReviewsTab(
                        reviews = reviews,
                        ratingDistribution = ratingDistribution,
                        canReview = canReview,
                        hasActiveBorrowing = hasActiveBorrowing,
                        memberReview = memberReview,
                        isSubmittingReview = isSubmittingReview,
                        filterRating = filterRating,
                        reviewReplies = reviewReplies,
                        onFilterRating = { bookDetailViewModel.loadAllReviews(it) },
                        onSubmitReview = { rating, comment ->
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Menulis ulasan hanya untuk member aktif."
                                showMemberRequiredDialog = true
                            } else {
                                bookDetailViewModel.submitReview(rating, comment)
                            }
                        },
                        onUpdateReview = { reviewId, rating, comment ->
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Mengubah ulasan hanya untuk member aktif."
                                showMemberRequiredDialog = true
                            } else {
                                bookDetailViewModel.updateReview(reviewId, rating, comment)
                            }
                        },
                        onDeleteReview = { reviewId ->
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Menghapus ulasan hanya untuk member aktif."
                                showMemberRequiredDialog = true
                            } else {
                                bookDetailViewModel.deleteReview(reviewId)
                            }
                        },
                        onReportReview = { reviewId, reason ->
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Melaporkan ulasan hanya untuk member aktif."
                                showMemberRequiredDialog = true
                            } else {
                                bookDetailViewModel.reportReview(reviewId, reason)
                            }
                        },
                        onLoadMore = { bookDetailViewModel.loadMoreReviews() },
                        onToggleLike = { reviewId ->
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Like ulasan hanya untuk member aktif."
                                showMemberRequiredDialog = true
                            } else {
                                bookDetailViewModel.toggleLike(reviewId)
                            }
                        },
                        onLoadReplies = { reviewId -> bookDetailViewModel.loadReplies(reviewId) },
                        onSubmitReply = { reviewId, content ->
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Balas ulasan hanya untuk member aktif."
                                showMemberRequiredDialog = true
                            } else {
                                bookDetailViewModel.submitReply(reviewId, content)
                            }
                        },
                        onDeleteReply = { reviewId, replyId ->
                            if (!canUseMemberFeatures) {
                                memberRequiredMessage = "Menghapus balasan hanya untuk member aktif."
                                showMemberRequiredDialog = true
                            } else {
                                bookDetailViewModel.deleteReply(reviewId, replyId)
                            }
                        }
                    )
                }
            }

            Spacer(modifier = Modifier.height(100.dp))
        }
        } // PullToRefreshBox end
    }

    // Borrow Confirmation Dialog
    if (showBorrowDialog) {
        AlertDialog(
            onDismissRequest = { showBorrowDialog = false },
            shape = RoundedCornerShape(24.dp),
            containerColor = MaterialTheme.colorScheme.surface,
            title = {
                Text(
                    text = "Konfirmasi Peminjaman",
                    style = MaterialTheme.typography.headlineSmall,
                    fontWeight = FontWeight.Bold
                )
            },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text(
                        text = "Anda akan meminjam buku:",
                        style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                    Surface(
                        shape = RoundedCornerShape(12.dp),
                        color = MaterialTheme.colorScheme.surfaceVariant
                    ) {
                        Column(modifier = Modifier.padding(12.dp)) {
                            Text(
                                text = currentBook.title,
                                style = MaterialTheme.typography.titleSmall,
                                fontWeight = FontWeight.Bold
                            )
                            Text(
                                text = currentBook.author,
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        }
                    }
                    Divider()
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween
                    ) {
                        Text("Durasi Peminjaman", style = MaterialTheme.typography.bodyMedium)
                        Text(
                            "14 Hari",
                            style = MaterialTheme.typography.bodyMedium,
                            fontWeight = FontWeight.Bold,
                            color = Primary
                        )
                    }
                    Text(
                        text = "Buku harus dikembalikan sebelum jatuh tempo untuk menghindari denda.",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        bookDetailViewModel.requestBorrow()
                        showBorrowDialog = false
                    },
                    enabled = !isBorrowing,
                    colors = ButtonDefaults.buttonColors(containerColor = Primary),
                    shape = RoundedCornerShape(12.dp)
                ) {
                    if (isBorrowing) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(16.dp),
                            strokeWidth = 2.dp,
                            color = Color.White
                        )
                        Spacer(modifier = Modifier.width(8.dp))
                    }
                    Text("Ya, Pinjam", fontWeight = FontWeight.Bold)
                }
            },
            dismissButton = {
                TextButton(
                    onClick = { showBorrowDialog = false },
                    enabled = !isBorrowing
                ) {
                    Text("Batal", color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        )
    }

    if (showMemberRequiredDialog) {
        AlertDialog(
            onDismissRequest = { showMemberRequiredDialog = false },
            title = { Text("Perlu Menjadi Member") },
            text = { Text(memberRequiredMessage) },
            confirmButton = {
                TextButton(onClick = { showMemberRequiredDialog = false }) {
                    Text("Mengerti")
                }
            }
        )
    }

    // Borrow Success Dialog
    if (borrowSuccess != null) {
        SuccessDialog(
            title = "Pengajuan Peminjaman Berhasil!",
            message = "Buku ${currentBook.title} berhasil diajukan untuk dipinjam. Tunggu konfirmasi dari petugas.",
            onDismiss = {
                bookDetailViewModel.clearBorrowSuccess()
                onBorrowSuccess()
            }
        )
    }

    // Borrow Error Dialog
    if (borrowError != null) {
        AlertDialog(
            onDismissRequest = { bookDetailViewModel.clearBorrowError() },
            icon = {
                Icon(
                    imageVector = Icons.Default.Error,
                    contentDescription = null,
                    tint = Color(0xFFE53935)
                )
            },
            title = {
                Text("Gagal Meminjam", fontWeight = FontWeight.Bold)
            },
            text = {
                Text(borrowError ?: "Terjadi kesalahan")
            },
            confirmButton = {
                TextButton(onClick = { bookDetailViewModel.clearBorrowError() }) {
                    Text("OK")
                }
            }
        )
    }
}

// ==================== METADATA CARD ====================

@Composable
private fun MetadataCard(
    label: String,
    value: String
) {
    Surface(
        shape = RoundedCornerShape(12.dp),
        color = MaterialTheme.colorScheme.surface,
        border = ButtonDefaults.outlinedButtonBorder
    ) {
        Column(
            modifier = Modifier
                .width(100.dp)
                .padding(12.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            Text(
                text = label.uppercase(),
                style = MaterialTheme.typography.labelSmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                letterSpacing = 0.5.sp
            )
            Text(
                text = value,
                style = MaterialTheme.typography.titleSmall,
                fontWeight = FontWeight.SemiBold,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
                textAlign = TextAlign.Center
            )
        }
    }
}

// ==================== DESCRIPTION TAB ====================

@Composable
private fun DescriptionTab(book: BookResponse) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(20.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp)
    ) {
        // Description text
        Text(
            text = book.description ?: "Tidak ada deskripsi tersedia.",
            style = MaterialTheme.typography.bodyLarge,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            lineHeight = 28.sp
        )

        Divider()

        // Detailed Book Info
        Text(
            text = "Informasi Buku",
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold
        )

        BookInfoRow("Judul", book.title)
        BookInfoRow("Penulis", book.author)
        BookInfoRow("Penerbit", book.publisher ?: "-")
        BookInfoRow("Tahun Terbit", "${book.publishYear ?: "-"}")
        BookInfoRow("ISBN", book.isbn ?: "-")
        BookInfoRow("Kategori", book.category?.name ?: "-")
        BookInfoRow("Halaman", "${book.pages ?: 0}")
        BookInfoRow("Bahasa", book.language ?: "Indonesia")
        BookInfoRow("Total Stok", "${book.stock}")
        BookInfoRow("Stok Tersedia", "${book.availableStock}")
        BookInfoRow("Total Dipinjam", "${book.totalBorrowed}")
    }
}

@Composable
private fun BookInfoRow(label: String, value: String) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(vertical = 4.dp),
        horizontalArrangement = Arrangement.SpaceBetween
    ) {
        Text(
            text = label,
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.weight(0.4f)
        )
        Text(
            text = value,
            style = MaterialTheme.typography.bodyMedium,
            fontWeight = FontWeight.Medium,
            color = MaterialTheme.colorScheme.onSurface,
            modifier = Modifier.weight(0.6f),
            textAlign = TextAlign.End
        )
    }
}

// ==================== REVIEWS TAB ====================

@Composable
private fun ReviewsTab(
    reviews: List<ReviewResponse>,
    ratingDistribution: Map<String, Int>,
    canReview: Boolean,
    hasActiveBorrowing: Boolean,
    memberReview: ReviewResponse?,
    isSubmittingReview: Boolean,
    filterRating: Int?,
    reviewReplies: Map<Int, List<ReviewReplyResponse>>,
    onFilterRating: (Int?) -> Unit,
    onSubmitReview: (Int, String) -> Unit,
    onUpdateReview: (Int, Int, String) -> Unit,
    onDeleteReview: (Int) -> Unit,
    onReportReview: (Int, String) -> Unit,
    onLoadMore: () -> Unit,
    onToggleLike: (Int) -> Unit,
    onLoadReplies: (Int) -> Unit,
    onSubmitReply: (Int, String) -> Unit,
    onDeleteReply: (Int, Int) -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(20.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp)
    ) {
        // Rating Distribution
        if (ratingDistribution.isNotEmpty()) {
            RatingDistributionChart(ratingDistribution)
            Spacer(modifier = Modifier.height(8.dp))
        }

        // Filter by Rating
        Row(
            modifier = Modifier.horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            RatingFilterChip(
                label = "Semua",
                isSelected = filterRating == null,
                onClick = { onFilterRating(null) }
            )
            (5 downTo 1).forEach { rating ->
                RatingFilterChip(
                    label = "$rating ★",
                    isSelected = filterRating == rating,
                    onClick = { onFilterRating(rating) }
                )
            }
        }

        Divider()

        // Own Review / Submit Review Form / Eligibility Hint
        if (memberReview != null) {
            OwnReviewSection(
                review = memberReview,
                onUpdate = onUpdateReview,
                onDelete = onDeleteReview
            )
            Divider()
        } else if (canReview) {
            ReviewFormSection(
                isSubmitting = isSubmittingReview,
                onSubmit = onSubmitReview
            )
            Divider()
        } else {
            ReviewNotEligibleSection(hasActiveBorrowing = hasActiveBorrowing)
            Divider()
        }

        // Reviews Header
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                text = "Ulasan Pembaca",
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.Bold
            )
        }

        // Reviews List
        if (reviews.isEmpty()) {
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(32.dp),
                contentAlignment = Alignment.Center
            ) {
                Column(
                    horizontalAlignment = Alignment.CenterHorizontally,
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Icon(
                        imageVector = Icons.Default.RateReview,
                        contentDescription = null,
                        modifier = Modifier.size(48.dp),
                        tint = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.5f)
                    )
                    Text(
                        text = "Belum ada ulasan",
                        style = MaterialTheme.typography.bodyLarge,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }
        } else {
            reviews.forEach { review ->
                ReviewItem(
                    review = review,
                    isOwnReview = false,
                    replies = reviewReplies[review.id] ?: emptyList(),
                    onReport = { reason -> onReportReview(review.id, reason) },
                    onToggleLike = { onToggleLike(review.id) },
                    onLoadReplies = { onLoadReplies(review.id) },
                    onSubmitReply = { content -> onSubmitReply(review.id, content) },
                    onDeleteReply = { replyId -> onDeleteReply(review.id, replyId) }
                )
            }

            // Load More
            TextButton(
                onClick = onLoadMore,
                modifier = Modifier.fillMaxWidth()
            ) {
                Text("Muat Lebih Banyak", color = Primary, fontWeight = FontWeight.SemiBold)
            }
        }
    }
}

// ==================== RATING DISTRIBUTION ====================

@Composable
private fun RatingDistributionChart(distribution: Map<String, Int>) {
    val total = distribution.values.sum().coerceAtLeast(1)

    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Text(
            text = "Distribusi Rating",
            style = MaterialTheme.typography.titleSmall,
            fontWeight = FontWeight.Bold
        )
        (5 downTo 1).forEach { star ->
            val count = distribution[star.toString()] ?: 0
            val fraction = count.toFloat() / total

            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                modifier = Modifier.fillMaxWidth()
            ) {
                Text(
                    text = "$star",
                    style = MaterialTheme.typography.labelMedium,
                    fontWeight = FontWeight.Bold,
                    modifier = Modifier.width(14.dp)
                )
                Icon(
                    imageVector = Icons.Filled.Star,
                    contentDescription = null,
                    tint = Warning,
                    modifier = Modifier.size(14.dp)
                )
                // Progress bar
                Box(
                    modifier = Modifier
                        .weight(1f)
                        .height(8.dp)
                        .clip(RoundedCornerShape(4.dp))
                        .background(MaterialTheme.colorScheme.surfaceVariant)
                ) {
                    Box(
                        modifier = Modifier
                            .fillMaxHeight()
                            .fillMaxWidth(fraction)
                            .clip(RoundedCornerShape(4.dp))
                            .background(Warning)
                    )
                }
                Text(
                    text = "$count",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    modifier = Modifier.width(28.dp),
                    textAlign = TextAlign.End
                )
            }
        }
    }
}

// ==================== REVIEW FORM ====================

@Composable
private fun ReviewFormSection(
    isSubmitting: Boolean,
    onSubmit: (Int, String) -> Unit
) {
    var rating by remember { mutableIntStateOf(0) }
    var comment by remember { mutableStateOf("") }
    val maxCommentLength = 500

    val ratingLabels = listOf("", "Sangat Buruk", "Buruk", "Cukup", "Bagus", "Sangat Bagus")
    val ratingEmojis = listOf("", "\uD83D\uDE1E", "\uD83D\uDE15", "\uD83D\uDE10", "\uD83D\uDE0A", "\uD83E\uDD29")
    val ratingStarColors = listOf(
        Color.Transparent,
        Error,
        Color(0xFFFF6B35),
        Warning,
        Color(0xFF66BB6A),
        Color(0xFF43A047)
    )

    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(20.dp),
        colors = CardDefaults.cardColors(
            containerColor = PrimaryContainer.copy(alpha = 0.15f)
        ),
        border = BorderStroke(1.5.dp, Primary.copy(alpha = 0.25f))
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(20.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            // Header
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                Surface(
                    shape = CircleShape,
                    color = Primary.copy(alpha = 0.12f),
                    modifier = Modifier.size(40.dp)
                ) {
                    Box(contentAlignment = Alignment.Center) {
                        Icon(
                            imageVector = Icons.Default.RateReview,
                            contentDescription = null,
                            tint = Primary,
                            modifier = Modifier.size(22.dp)
                        )
                    }
                }
                Column {
                    Text(
                        text = "Tulis Ulasan Anda",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold,
                        color = Primary
                    )
                    Text(
                        text = "Bagikan pengalaman membaca Anda",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }

            HorizontalDivider(color = Primary.copy(alpha = 0.1f))

            // Star Rating Section
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                modifier = Modifier.fillMaxWidth()
            ) {
                Text(
                    text = "Berikan Rating",
                    style = MaterialTheme.typography.labelLarge,
                    fontWeight = FontWeight.SemiBold,
                    color = MaterialTheme.colorScheme.onSurface
                )

                Spacer(modifier = Modifier.height(12.dp))

                // Star Rating Row
                Row(
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    (1..5).forEach { star ->
                        Surface(
                            onClick = { rating = star },
                            shape = CircleShape,
                            color = if (star <= rating)
                                ratingStarColors[rating].copy(alpha = 0.12f)
                            else
                                Color.Transparent,
                            modifier = Modifier.size(52.dp)
                        ) {
                            Box(contentAlignment = Alignment.Center) {
                                Icon(
                                    imageVector = if (star <= rating) Icons.Filled.Star else Icons.Filled.StarOutline,
                                    contentDescription = "Rating $star",
                                    tint = if (star <= rating)
                                        ratingStarColors[rating]
                                    else
                                        MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.3f),
                                    modifier = Modifier.size(36.dp)
                                )
                            }
                        }
                    }
                }

                // Rating Label Badge
                if (rating > 0) {
                    Spacer(modifier = Modifier.height(10.dp))
                    Surface(
                        shape = RoundedCornerShape(24.dp),
                        color = ratingStarColors[rating].copy(alpha = 0.12f),
                        border = BorderStroke(1.dp, ratingStarColors[rating].copy(alpha = 0.3f))
                    ) {
                        Row(
                            modifier = Modifier.padding(horizontal = 16.dp, vertical = 6.dp),
                            horizontalArrangement = Arrangement.spacedBy(6.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text(
                                text = ratingEmojis[rating],
                                fontSize = 18.sp
                            )
                            Text(
                                text = "${ratingLabels[rating]} ($rating/5)",
                                style = MaterialTheme.typography.labelLarge,
                                fontWeight = FontWeight.Bold,
                                color = ratingStarColors[rating]
                            )
                        }
                    }
                }
            }

            // Comment Field
            Column {
                OutlinedTextField(
                    value = comment,
                    onValueChange = { if (it.length <= maxCommentLength) comment = it },
                    modifier = Modifier.fillMaxWidth(),
                    placeholder = {
                        Text(
                            "Ceritakan pengalaman membaca Anda, apa yang menarik dari buku ini?",
                            style = MaterialTheme.typography.bodyMedium
                        )
                    },
                    minLines = 4,
                    maxLines = 8,
                    shape = RoundedCornerShape(16.dp),
                    colors = OutlinedTextFieldDefaults.colors(
                        focusedBorderColor = Primary,
                        unfocusedBorderColor = MaterialTheme.colorScheme.outline.copy(alpha = 0.4f),
                        focusedContainerColor = MaterialTheme.colorScheme.surface,
                        unfocusedContainerColor = MaterialTheme.colorScheme.surface,
                        cursorColor = Primary
                    )
                )

                // Character counter
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(top = 6.dp, end = 4.dp),
                    horizontalArrangement = Arrangement.End
                ) {
                    Text(
                        text = "${comment.length}/$maxCommentLength",
                        style = MaterialTheme.typography.labelSmall,
                        color = if (comment.length > maxCommentLength * 0.9f)
                            Warning
                        else
                            MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.5f)
                    )
                }
            }

            // Submit Button
            Button(
                onClick = {
                    if (rating > 0 && comment.isNotBlank()) {
                        onSubmit(rating, comment.trim())
                        rating = 0
                        comment = ""
                    }
                },
                modifier = Modifier
                    .fillMaxWidth()
                    .height(52.dp),
                enabled = rating > 0 && comment.isNotBlank() && !isSubmitting,
                colors = ButtonDefaults.buttonColors(
                    containerColor = Primary,
                    disabledContainerColor = Primary.copy(alpha = 0.25f)
                ),
                shape = RoundedCornerShape(14.dp),
                elevation = ButtonDefaults.buttonElevation(
                    defaultElevation = 2.dp,
                    pressedElevation = 0.dp
                )
            ) {
                if (isSubmitting) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(20.dp),
                        color = Color.White,
                        strokeWidth = 2.dp
                    )
                    Spacer(Modifier.width(10.dp))
                }
                Icon(
                    imageVector = if (isSubmitting) Icons.Default.HourglassEmpty else Icons.Default.Send,
                    contentDescription = null,
                    modifier = Modifier.size(20.dp)
                )
                Spacer(Modifier.width(10.dp))
                Text(
                    text = if (isSubmitting) "Mengirim Ulasan..." else "Kirim Ulasan",
                    fontWeight = FontWeight.Bold,
                    fontSize = 16.sp
                )
            }

            // Validation hints
            if (rating == 0 || comment.isBlank()) {
                Surface(
                    shape = RoundedCornerShape(10.dp),
                    color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.5f)
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        Icon(
                            imageVector = Icons.Default.Info,
                            contentDescription = null,
                            tint = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.6f),
                            modifier = Modifier.size(16.dp)
                        )
                        Text(
                            text = when {
                                rating == 0 && comment.isBlank() -> "Pilih rating bintang dan tulis komentar untuk mengirim ulasan"
                                rating == 0 -> "Pilih rating bintang terlebih dahulu"
                                else -> "Tulis komentar Anda tentang buku ini"
                            },
                            style = MaterialTheme.typography.labelMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.6f)
                        )
                    }
                }
            }
        }
    }
}

// ==================== REVIEW NOT ELIGIBLE ====================

@Composable
private fun ReviewNotEligibleSection(hasActiveBorrowing: Boolean) {
    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(20.dp),
        colors = CardDefaults.cardColors(
            containerColor = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.4f)
        ),
        border = BorderStroke(1.dp, MaterialTheme.colorScheme.outline.copy(alpha = 0.15f))
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Surface(
                shape = CircleShape,
                color = if (hasActiveBorrowing)
                    Secondary.copy(alpha = 0.12f)
                else
                    Primary.copy(alpha = 0.08f),
                modifier = Modifier.size(56.dp)
            ) {
                Box(contentAlignment = Alignment.Center) {
                    Icon(
                        imageVector = if (hasActiveBorrowing)
                            Icons.Default.MenuBook
                        else
                            Icons.Default.AutoStories,
                        contentDescription = null,
                        tint = if (hasActiveBorrowing) Secondary else Primary.copy(alpha = 0.6f),
                        modifier = Modifier.size(28.dp)
                    )
                }
            }

            Text(
                text = if (hasActiveBorrowing)
                    "Kembalikan Buku Terlebih Dahulu"
                else
                    "Ingin Memberikan Ulasan?",
                style = MaterialTheme.typography.titleSmall,
                fontWeight = FontWeight.Bold,
                textAlign = TextAlign.Center,
                color = MaterialTheme.colorScheme.onSurface
            )

            Text(
                text = if (hasActiveBorrowing)
                    "Anda sedang meminjam buku ini. Setelah dikembalikan, Anda dapat memberikan ulasan dan rating."
                else
                    "Pinjam dan kembalikan buku ini untuk dapat memberikan ulasan dan rating kepada pembaca lainnya.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                textAlign = TextAlign.Center,
                lineHeight = 20.sp
            )

            Surface(
                shape = RoundedCornerShape(20.dp),
                color = if (hasActiveBorrowing)
                    SecondaryContainer.copy(alpha = 0.5f)
                else
                    PrimaryContainer.copy(alpha = 0.3f)
            ) {
                Row(
                    modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp),
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Icon(
                        imageVector = if (hasActiveBorrowing)
                            Icons.Default.Schedule
                        else
                            Icons.Default.LibraryBooks,
                        contentDescription = null,
                        tint = if (hasActiveBorrowing) Secondary else Primary,
                        modifier = Modifier.size(16.dp)
                    )
                    Text(
                        text = if (hasActiveBorrowing)
                            "Sedang dipinjam"
                        else
                            "Pinjam buku ini dulu",
                        style = MaterialTheme.typography.labelMedium,
                        fontWeight = FontWeight.SemiBold,
                        color = if (hasActiveBorrowing) Secondary else Primary
                    )
                }
            }
        }
    }
}

// ==================== OWN REVIEW SECTION ====================

@Composable
private fun OwnReviewSection(
    review: ReviewResponse,
    onUpdate: (Int, Int, String) -> Unit,
    onDelete: (Int) -> Unit
) {
    var isEditing by remember { mutableStateOf(false) }
    var editRating by remember { mutableIntStateOf(review.rating) }
    var editComment by remember { mutableStateOf(review.comment ?: "") }
    var showDeleteConfirm by remember { mutableStateOf(false) }
    val maxCommentLength = 500

    val ratingLabels = listOf("", "Sangat Buruk", "Buruk", "Cukup", "Bagus", "Sangat Bagus")
    val ratingStarColors = listOf(
        Color.Transparent,
        Error,
        Color(0xFFFF6B35),
        Warning,
        Color(0xFF66BB6A),
        Color(0xFF43A047)
    )

    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(20.dp),
        colors = CardDefaults.cardColors(
            containerColor = Primary.copy(alpha = 0.04f)
        ),
        border = BorderStroke(1.dp, Primary.copy(alpha = 0.15f))
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            // Header
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Row(
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Surface(
                        shape = CircleShape,
                        color = Primary.copy(alpha = 0.12f),
                        modifier = Modifier.size(32.dp)
                    ) {
                        Box(contentAlignment = Alignment.Center) {
                            Icon(
                                imageVector = Icons.Default.Person,
                                contentDescription = null,
                                tint = Primary,
                                modifier = Modifier.size(18.dp)
                            )
                        }
                    }
                    Text(
                        text = "Ulasan Anda",
                        style = MaterialTheme.typography.titleSmall,
                        fontWeight = FontWeight.Bold,
                        color = Primary
                    )
                }
                Row(horizontalArrangement = Arrangement.spacedBy(2.dp)) {
                    IconButton(
                        onClick = {
                            isEditing = !isEditing
                            if (!isEditing) {
                                editRating = review.rating
                                editComment = review.comment ?: ""
                            }
                        },
                        modifier = Modifier.size(36.dp)
                    ) {
                        Icon(
                            imageVector = if (isEditing) Icons.Default.Close else Icons.Default.Edit,
                            contentDescription = if (isEditing) "Batal" else "Edit",
                            modifier = Modifier.size(18.dp),
                            tint = Primary
                        )
                    }
                    IconButton(
                        onClick = { showDeleteConfirm = true },
                        modifier = Modifier.size(36.dp)
                    ) {
                        Icon(
                            Icons.Default.Delete, "Hapus",
                            modifier = Modifier.size(18.dp),
                            tint = Error
                        )
                    }
                }
            }

            if (isEditing) {
                HorizontalDivider(color = Primary.copy(alpha = 0.1f))

                // Edit mode - star picker
                Column(
                    horizontalAlignment = Alignment.CenterHorizontally,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                        (1..5).forEach { star ->
                            Surface(
                                onClick = { editRating = star },
                                shape = CircleShape,
                                color = if (star <= editRating)
                                    ratingStarColors[editRating].copy(alpha = 0.1f)
                                else Color.Transparent,
                                modifier = Modifier.size(44.dp)
                            ) {
                                Box(contentAlignment = Alignment.Center) {
                                    Icon(
                                        imageVector = if (star <= editRating) Icons.Filled.Star else Icons.Filled.StarOutline,
                                        contentDescription = null,
                                        tint = if (star <= editRating)
                                            ratingStarColors[editRating]
                                        else MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.3f),
                                        modifier = Modifier.size(32.dp)
                                    )
                                }
                            }
                        }
                    }
                    if (editRating > 0) {
                        Spacer(modifier = Modifier.height(4.dp))
                        Text(
                            text = "${ratingLabels[editRating]} ($editRating/5)",
                            style = MaterialTheme.typography.labelMedium,
                            fontWeight = FontWeight.SemiBold,
                            color = ratingStarColors[editRating]
                        )
                    }
                }

                Column {
                    OutlinedTextField(
                        value = editComment,
                        onValueChange = { if (it.length <= maxCommentLength) editComment = it },
                        modifier = Modifier.fillMaxWidth(),
                        minLines = 3,
                        maxLines = 6,
                        shape = RoundedCornerShape(14.dp),
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = Primary,
                            unfocusedBorderColor = MaterialTheme.colorScheme.outline.copy(alpha = 0.4f),
                            focusedContainerColor = MaterialTheme.colorScheme.surface,
                            unfocusedContainerColor = MaterialTheme.colorScheme.surface,
                            cursorColor = Primary
                        )
                    )
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(top = 4.dp, end = 4.dp),
                        horizontalArrangement = Arrangement.End
                    ) {
                        Text(
                            text = "${editComment.length}/$maxCommentLength",
                            style = MaterialTheme.typography.labelSmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.5f)
                        )
                    }
                }

                Button(
                    onClick = {
                        onUpdate(review.id, editRating, editComment.trim())
                        isEditing = false
                    },
                    enabled = editRating > 0 && editComment.isNotBlank(),
                    colors = ButtonDefaults.buttonColors(containerColor = Primary),
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(48.dp)
                ) {
                    Icon(
                        Icons.Default.Check,
                        contentDescription = null,
                        modifier = Modifier.size(18.dp)
                    )
                    Spacer(Modifier.width(8.dp))
                    Text("Perbarui Ulasan", fontWeight = FontWeight.Bold, fontSize = 15.sp)
                }
            } else {
                // Display mode
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Row {
                        repeat(review.rating) {
                            Icon(Icons.Filled.Star, null, tint = Warning, modifier = Modifier.size(20.dp))
                        }
                        repeat(5 - review.rating) {
                            Icon(Icons.Filled.StarOutline, null, tint = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.3f), modifier = Modifier.size(20.dp))
                        }
                    }
                    Surface(
                        shape = RoundedCornerShape(12.dp),
                        color = ratingStarColors[review.rating.coerceIn(1, 5)].copy(alpha = 0.1f)
                    ) {
                        Text(
                            text = ratingLabels[review.rating.coerceIn(1, 5)],
                            style = MaterialTheme.typography.labelSmall,
                            fontWeight = FontWeight.SemiBold,
                            color = ratingStarColors[review.rating.coerceIn(1, 5)],
                            modifier = Modifier.padding(horizontal = 8.dp, vertical = 3.dp)
                        )
                    }
                }

                Text(
                    text = review.comment ?: "",
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurface,
                    lineHeight = 22.sp
                )

                Row(
                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(
                        text = review.getFormattedDate(),
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.7f)
                    )
                    if (review.likesCount > 0) {
                        Row(
                            horizontalArrangement = Arrangement.spacedBy(3.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(
                                Icons.Default.Favorite,
                                contentDescription = null,
                                tint = Error.copy(alpha = 0.6f),
                                modifier = Modifier.size(14.dp)
                            )
                            Text(
                                text = "${review.likesCount}",
                                style = MaterialTheme.typography.labelSmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.7f)
                            )
                        }
                    }
                }
            }
        }
    }

    // Delete Confirmation Dialog
    if (showDeleteConfirm) {
        AlertDialog(
            onDismissRequest = { showDeleteConfirm = false },
            shape = RoundedCornerShape(20.dp),
            title = {
                Row(
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Icon(Icons.Default.Warning, null, tint = Error)
                    Text("Hapus Ulasan", fontWeight = FontWeight.Bold)
                }
            },
            text = { Text("Apakah Anda yakin ingin menghapus ulasan ini? Tindakan ini tidak dapat dibatalkan.") },
            confirmButton = {
                Button(
                    onClick = {
                        showDeleteConfirm = false
                        onDelete(review.id)
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = Error),
                    shape = RoundedCornerShape(12.dp)
                ) {
                    Icon(Icons.Default.Delete, null, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Hapus", fontWeight = FontWeight.Bold)
                }
            },
            dismissButton = {
                TextButton(onClick = { showDeleteConfirm = false }) {
                    Text("Batal", color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        )
    }
}

// ==================== REVIEW ITEM ====================

@Composable
private fun ReviewItem(
    review: ReviewResponse,
    isOwnReview: Boolean,
    replies: List<ReviewReplyResponse>,
    onReport: (String) -> Unit,
    onToggleLike: () -> Unit,
    onLoadReplies: () -> Unit,
    onSubmitReply: (String) -> Unit,
    onDeleteReply: (Int) -> Unit
) {
    val memberName = review.getMemberName()
    val initials = review.getMemberInitials()

    val avatarColors = listOf(
        Color(0xFFFFF3E0), Color(0xFFE3F2FD), Color(0xFFF3E5F5), Color(0xFFE8F5E9)
    )
    val textColors = listOf(
        Color(0xFFFF8F00), Color(0xFF1976D2), Color(0xFF7B1FA2), Color(0xFF388E3C)
    )
    val colorIndex = (initials.hashCode().mod(avatarColors.size)).let { if (it < 0) -it else it }

    var showReplyField by remember { mutableStateOf(false) }
    var replyText by remember { mutableStateOf("") }
    var showReportDialog by remember { mutableStateOf(false) }
    var showReplies by remember { mutableStateOf(false) }

    Column(
        modifier = Modifier.fillMaxWidth(),
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        // Header: Avatar + Name + Date + Stars
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.Top
        ) {
            Row(
                horizontalArrangement = Arrangement.spacedBy(12.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                // Avatar with initials
                Surface(
                    modifier = Modifier.size(40.dp),
                    shape = RoundedCornerShape(50),
                    color = avatarColors[colorIndex]
                ) {
                    Box(contentAlignment = Alignment.Center) {
                        Text(
                            text = initials,
                            style = MaterialTheme.typography.titleSmall,
                            fontWeight = FontWeight.Bold,
                            color = textColors[colorIndex]
                        )
                    }
                }

                Column {
                    Text(
                        text = memberName,
                        style = MaterialTheme.typography.titleSmall,
                        fontWeight = FontWeight.Bold
                    )
                    Text(
                        text = review.getFormattedDate(),
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }

            // Stars
            Row {
                repeat(review.rating) {
                    Icon(Icons.Filled.Star, null, tint = Warning, modifier = Modifier.size(16.dp))
                }
            }
        }

        // Comment
        Text(
            text = review.comment ?: "",
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )

        // Actions: Like, Reply, Report
        Row(
            horizontalArrangement = Arrangement.spacedBy(20.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            // Like button - API backed
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(4.dp),
                modifier = Modifier.clickable { onToggleLike() }
            ) {
                Icon(
                    imageVector = Icons.Default.ThumbUp,
                    contentDescription = "Like",
                    modifier = Modifier.size(16.dp),
                    tint = if (review.isLiked) Primary else MaterialTheme.colorScheme.onSurfaceVariant
                )
                Text(
                    text = if (review.likesCount > 0) "${review.likesCount}" else "Suka",
                    style = MaterialTheme.typography.labelSmall,
                    color = if (review.isLiked) Primary else MaterialTheme.colorScheme.onSurfaceVariant
                )
            }

            // Reply button
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(4.dp),
                modifier = Modifier.clickable { showReplyField = !showReplyField }
            ) {
                Icon(
                    imageVector = Icons.Default.Reply,
                    contentDescription = "Reply",
                    modifier = Modifier.size(16.dp),
                    tint = MaterialTheme.colorScheme.onSurfaceVariant
                )
                Text(
                    text = "Balas",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }

            // Show replies count button
            if (review.repliesCount > 0) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(4.dp),
                    modifier = Modifier.clickable {
                        showReplies = !showReplies
                        if (showReplies && replies.isEmpty()) {
                            onLoadReplies()
                        }
                    }
                ) {
                    Icon(
                        imageVector = Icons.Default.Forum,
                        contentDescription = "Replies",
                        modifier = Modifier.size(16.dp),
                        tint = Primary
                    )
                    Text(
                        text = "${review.repliesCount} Balasan",
                        style = MaterialTheme.typography.labelSmall,
                        color = Primary,
                        fontWeight = FontWeight.SemiBold
                    )
                }
            }

            // Report button (only for other people's reviews)
            if (!isOwnReview) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(4.dp),
                    modifier = Modifier.clickable { showReportDialog = true }
                ) {
                    Icon(
                        imageVector = Icons.Default.Flag,
                        contentDescription = "Report",
                        modifier = Modifier.size(16.dp),
                        tint = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                    Text(
                        text = "Laporkan",
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }
        }

        // Reply Input Field
        if (showReplyField) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(start = 52.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                OutlinedTextField(
                    value = replyText,
                    onValueChange = { replyText = it },
                    modifier = Modifier.weight(1f),
                    placeholder = { Text("Tulis balasan...") },
                    singleLine = true,
                    shape = RoundedCornerShape(20.dp),
                    colors = OutlinedTextFieldDefaults.colors(
                        focusedBorderColor = Primary,
                        cursorColor = Primary
                    ),
                    textStyle = MaterialTheme.typography.bodySmall
                )
                IconButton(
                    onClick = {
                        if (replyText.isNotBlank()) {
                            onSubmitReply(replyText)
                            replyText = ""
                            showReplyField = false
                            showReplies = true
                        }
                    },
                    enabled = replyText.isNotBlank()
                ) {
                    Icon(
                        Icons.Default.Send, "Send",
                        tint = if (replyText.isNotBlank()) Primary else MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }
        }

        // Replies List
        if (showReplies && replies.isNotEmpty()) {
            Column(
                modifier = Modifier.padding(start = 52.dp),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                replies.forEach { reply ->
                    ReplyItem(
                        reply = reply,
                        onDelete = { onDeleteReply(reply.id) }
                    )
                }
            }
        }

        Divider(color = MaterialTheme.colorScheme.outlineVariant)
    }

    // Report Dialog
    if (showReportDialog) {
        var reportReason by remember { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { showReportDialog = false },
            shape = RoundedCornerShape(16.dp),
            title = {
                Text("Laporkan Ulasan", fontWeight = FontWeight.Bold)
            },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text(
                        "Mengapa Anda melaporkan ulasan ini?",
                        style = MaterialTheme.typography.bodyMedium
                    )
                    OutlinedTextField(
                        value = reportReason,
                        onValueChange = { reportReason = it },
                        modifier = Modifier.fillMaxWidth(),
                        placeholder = { Text("Jelaskan alasan...") },
                        minLines = 2,
                        shape = RoundedCornerShape(12.dp),
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = Primary,
                            cursorColor = Primary
                        )
                    )
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        if (reportReason.isNotBlank()) {
                            onReport(reportReason)
                            showReportDialog = false
                        }
                    },
                    enabled = reportReason.isNotBlank(),
                    colors = ButtonDefaults.buttonColors(containerColor = Error),
                    shape = RoundedCornerShape(12.dp)
                ) {
                    Text("Laporkan", fontWeight = FontWeight.Bold)
                }
            },
            dismissButton = {
                TextButton(onClick = { showReportDialog = false }) {
                    Text("Batal")
                }
            }
        )
    }
}

// ==================== REPLY ITEM ====================

@Composable
private fun ReplyItem(
    reply: ReviewReplyResponse,
    onDelete: () -> Unit
) {
    val name = reply.getMemberName()
    val initials = reply.getMemberInitials()

    val avatarColors = listOf(
        Color(0xFFE3F2FD), Color(0xFFF3E5F5), Color(0xFFE8F5E9), Color(0xFFFFF3E0)
    )
    val textColors = listOf(
        Color(0xFF1976D2), Color(0xFF7B1FA2), Color(0xFF388E3C), Color(0xFFFF8F00)
    )
    val colorIndex = (initials.hashCode().mod(avatarColors.size)).let { if (it < 0) -it else it }

    Surface(
        shape = RoundedCornerShape(12.dp),
        color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.5f)
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(10.dp),
            verticalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Row(
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    // Small avatar
                    Surface(
                        modifier = Modifier.size(28.dp),
                        shape = RoundedCornerShape(50),
                        color = avatarColors[colorIndex]
                    ) {
                        Box(contentAlignment = Alignment.Center) {
                            Text(
                                text = initials,
                                style = MaterialTheme.typography.labelSmall,
                                fontWeight = FontWeight.Bold,
                                color = textColors[colorIndex],
                                fontSize = 10.sp
                            )
                        }
                    }
                    Column {
                        Text(
                            text = name,
                            style = MaterialTheme.typography.labelMedium,
                            fontWeight = FontWeight.SemiBold
                        )
                        Text(
                            text = reply.getFormattedDate(),
                            style = MaterialTheme.typography.labelSmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.7f),
                            fontSize = 10.sp
                        )
                    }
                }
            }
            Text(
                text = reply.content,
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}

// ==================== HELPER COMPOSABLES ====================

@Composable
private fun RatingFilterChip(
    label: String,
    isSelected: Boolean,
    onClick: () -> Unit
) {
    Surface(
        modifier = Modifier.clickable(onClick = onClick),
        shape = RoundedCornerShape(50),
        color = if (isSelected) Primary else MaterialTheme.colorScheme.surface,
        shadowElevation = if (isSelected) 2.dp else 0.dp,
        border = if (!isSelected) ButtonDefaults.outlinedButtonBorder else null
    ) {
        Text(
            text = label,
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 6.dp),
            style = MaterialTheme.typography.labelMedium,
            fontWeight = if (isSelected) FontWeight.Bold else FontWeight.Medium,
            color = if (isSelected) Color.White else MaterialTheme.colorScheme.onSurface
        )
    }
}

private fun formatNumber(number: Int): String {
    return when {
        number >= 1000 -> String.format("%.1fk", number / 1000f)
        else -> number.toString()
    }
}
