package com.pinjaminperpus.mobile_android.ui.screens.detail

import androidx.compose.animation.core.tween
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.MoreVert
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.MenuBook
import androidx.compose.material.icons.outlined.Share
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookCommentResponse
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.*
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookCommentsViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookDetailViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookRatingViewModel
import kotlinx.coroutines.delay

/** Semua sheet yang dipakai layar detail buku. */
enum class DetailSheet {
    None, Availability, Rating, Collection, Login, Share, More, CommentMenu, Report, Profile
}

/** Tingkat akses pengguna — memetakan ke `access` prototipe (member/guest/anon). */
enum class DetailAccess { Member, Guest, Anonymous }

private const val BORROW_BAR_HEIGHT = 72

@OptIn(ExperimentalFoundationApi::class)
@Composable
fun BookDetailScreen(
    bookId: String,
    authViewModel: AuthViewModel,
    bookDetailViewModel: BookDetailViewModel,
    onBackClick: () -> Unit,
    onBorrowSuccess: () -> Unit,
    onOpenLogin: () -> Unit = {},
    onOpenMembership: () -> Unit = {},
    onOpenReaderProfile: (String) -> Unit = {},
    onOpenBook: (Int) -> Unit = {},
    onAuthorClick: (String) -> Unit = {},
    onRequestBorrowScan: (Int, String) -> Unit = { _, _ -> }
) {
    val app = LocalContext.current.applicationContext as android.app.Application
    val numericBookId = bookId.toIntOrNull() ?: 0

    val ratingViewModel: BookRatingViewModel = viewModel(
        factory = BookRatingViewModel.factory(numericBookId, app)
    )
    val commentsViewModel: BookCommentsViewModel = viewModel(
        factory = BookCommentsViewModel.factory(numericBookId, app)
    )

    // ---------------- State dari ViewModel ----------------
    val book by bookDetailViewModel.book.collectAsState()
    val hasActiveBorrowing by bookDetailViewModel.hasActiveBorrowing.collectAsState()
    val isLoading by bookDetailViewModel.isLoading.collectAsState()
    val loadError by bookDetailViewModel.error.collectAsState()
    val isBorrowing by bookDetailViewModel.isBorrowing.collectAsState()
    val borrowSuccess by bookDetailViewModel.borrowSuccess.collectAsState()
    val borrowError by bookDetailViewModel.borrowError.collectAsState()

    val collectionStatus by bookDetailViewModel.collectionStatus.collectAsState()
    val collectionFavorite by bookDetailViewModel.collectionFavorite.collectAsState()
    val collectionBusy by bookDetailViewModel.collectionBusy.collectAsState()
    val collectionMessage by bookDetailViewModel.collectionMessage.collectAsState()

    val relatedBooks by bookDetailViewModel.relatedBooks.collectAsState()
    val authorWorks by bookDetailViewModel.authorWorks.collectAsState()
    val profilePeek by bookDetailViewModel.profilePeek.collectAsState()
    val profilePeekLoading by bookDetailViewModel.profilePeekLoading.collectAsState()
    val myUsername by bookDetailViewModel.myUsername.collectAsState()
    val myAvatarUrl by bookDetailViewModel.myAvatarUrl.collectAsState()
    val myUserId by bookDetailViewModel.myUserId.collectAsState()
    val copiesAvailability by bookDetailViewModel.copiesAvailability.collectAsState()

    val ratingState by ratingViewModel.state.collectAsState()
    val commentState by commentsViewModel.state.collectAsState()

    val isAuthenticated by authViewModel.isAuthenticated.collectAsState()
    val canUseMemberFeatures by authViewModel.canUseMemberFeatures.collectAsState()
    val memberName by authViewModel.memberName.collectAsState()

    val access = when {
        !isAuthenticated -> DetailAccess.Anonymous
        canUseMemberFeatures -> DetailAccess.Member
        else -> DetailAccess.Guest
    }
    val isMember = access == DetailAccess.Member

    // ---------------- State lokal UI ----------------
    var sheet by remember(numericBookId) { mutableStateOf(DetailSheet.None) }
    var sheetCommentId by remember(numericBookId) { mutableStateOf<Int?>(null) }
    var profileTarget by remember(numericBookId) { mutableStateOf<String?>(null) }
    var tab by remember(numericBookId) { mutableStateOf(0) } // 0 = Sinopsis, 1 = Komentar
    var synopsisExpanded by remember(numericBookId) { mutableStateOf(false) }
    var bibExpanded by remember(numericBookId) { mutableStateOf(false) }
    var draftRating by remember(numericBookId) { mutableStateOf(0.0) }
    var deleteRatingConfirm by remember { mutableStateOf(false) }
    var composing by remember { mutableStateOf(false) }
    var composerText by remember { mutableStateOf("") }
    var replyTargetId by remember { mutableStateOf<Int?>(null) }
    var replyText by remember { mutableStateOf("") }
    var editTargetId by remember { mutableStateOf<Int?>(null) }
    var editText by remember { mutableStateOf("") }
    var reportReasonCode by remember { mutableStateOf<String?>(null) }
    var toast by remember { mutableStateOf<String?>(null) }
    var toastIsError by remember { mutableStateOf(false) }
    var ratingSheetError by remember { mutableStateOf<String?>(null) }

    val listState = rememberLazyListState()

    fun showToast(message: String?, error: Boolean = false) {
        toast = message
        toastIsError = error
    }

    // ---------------- Efek ----------------
    LaunchedEffect(numericBookId) {
        if (numericBookId <= 0) return@LaunchedEffect
        bookDetailViewModel.loadBookDetail(numericBookId)
        bookDetailViewModel.loadMyUsername()
        ratingViewModel.load()
        commentsViewModel.load()
    }

    // Foto profil bisa berubah di layar lain: muat ulang komentar setiap layar
    // kembali aktif agar PP terbaru semua pembaca langsung terpakai.
    val lifecycleOwner = LocalLifecycleOwner.current
    var firstResume by remember(numericBookId) { mutableStateOf(true) }
    DisposableEffect(lifecycleOwner, numericBookId) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) {
                if (firstResume) {
                    firstResume = false
                } else {
                    commentsViewModel.load(refresh = true)
                    bookDetailViewModel.loadMyUsername()
                    // Status pinjam & stok bisa berubah setelah scan QR eksemplar.
                    bookDetailViewModel.refresh()
                }
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    LaunchedEffect(ratingState.error, ratingState.message) {
        val error = ratingState.error
        val message = ratingState.message
        ratingSheetError = error
        when {
            error != null -> showToast(error, true)
            message != null -> {
                showToast(message)
                sheet = DetailSheet.None
            }
        }
        if (error != null || message != null) ratingViewModel.clearMessage()
    }

    LaunchedEffect(commentState.error, commentState.message) {
        val error = commentState.error
        val message = commentState.message
        when {
            error != null -> showToast(error, true)
            message != null -> showToast(message)
        }
        if (error != null || message != null) commentsViewModel.clearMessage()
    }

    LaunchedEffect(collectionMessage) {
        collectionMessage?.let {
            showToast(it)
            bookDetailViewModel.clearCollectionMessage()
        }
    }

    LaunchedEffect(borrowError) {
        borrowError?.let {
            showToast(it, true)
            bookDetailViewModel.clearBorrowError()
        }
    }

    LaunchedEffect(toast) {
        if (toast != null) {
            delay(2400)
            toast = null
        }
    }

    // Saat rating berhasil dimuat, selaraskan draft dengan rating milik user
    LaunchedEffect(ratingState.mine.myRating) {
        draftRating = ratingState.mine.myRating ?: 0.0
    }

    // ---------------- Isi ----------------
    val currentBook = book
    val coverUrl = remember(currentBook?.cover) {
        currentBook?.getCoverUrl(ApiConfig.getStorageBaseUrl())
    }
    val meInitials = remember(memberName) {
        val name = memberName?.takeIf { it.isNotBlank() } ?: "Saya"
        val parts = name.trim().split(" ").filter { it.isNotBlank() }
        if (parts.size >= 2) "${parts[0].first()}${parts[1].first()}".uppercase()
        else name.take(2).uppercase()
    }
    val meHandle = remember(memberName, myUsername) {
        myUsername ?: memberName?.lowercase()?.replace(" ", "") ?: "member"
    }

    val myRating = ratingState.mine.myRating ?: 0.0
    val averageRating = ratingState.summary.averageRating
    val ratingsCount = ratingState.summary.ratingsCount
    val inCollection = !collectionStatus.isNullOrBlank()

    val canBorrow = currentBook?.effectiveAvailable == true
    val borrowLimitReached = remember(borrowError, numericBookId) {
        false // ditampilkan lewat toast; status batas diputuskan backend
    }
    val ctaLabel = when {
        currentBook == null -> "Pinjam Sekarang"
        hasActiveBorrowing -> "Sudah Dipinjam"
        !canBorrow -> "Stok Habis"
        access == DetailAccess.Anonymous -> "Masuk untuk Meminjam"
        access == DetailAccess.Guest -> "Aktifkan Keanggotaan"
        borrowLimitReached -> "Batas Pinjam Tercapai"
        else -> "Scan QR & Pinjam"
    }
    val ctaEnabled = currentBook != null && canBorrow && !borrowLimitReached &&
        !hasActiveBorrowing && access == DetailAccess.Member && !isBorrowing

    val sheetVisible = sheet != DetailSheet.None
    val navBarInset = WindowInsets.navigationBars.asPaddingValues().calculateBottomPadding()
    val bottomReserve = if (composing) 96.dp + navBarInset else (BORROW_BAR_HEIGHT.dp + navBarInset)

    // Tombol kembali perangkat: tutup sheet / composer lebih dulu.
    BackHandler(enabled = sheetVisible || composing || replyTargetId != null || editTargetId != null) {
        when {
            sheetVisible -> {
                sheet = DetailSheet.None
                deleteRatingConfirm = false
                reportReasonCode = null
            }
            editTargetId != null -> editTargetId = null
            replyTargetId != null -> {
                replyTargetId = null
                replyText = ""
            }
            composing -> {
                composing = false
                composerText = ""
            }
        }
    }

    Box(Modifier.fillMaxSize().background(DetailColors.Paper)) {
        Column(Modifier.fillMaxSize()) {
            DetailHeader(
                onBack = onBackClick,
                onShare = { sheet = DetailSheet.Share },
                onMore = { sheet = DetailSheet.More }
            )

            when {
                currentBook == null && isLoading -> LoadingState()
                currentBook == null && loadError != null -> ErrorState(
                    onRetry = { bookDetailViewModel.refresh() },
                    onBack = onBackClick
                )
                currentBook == null -> NotFoundState(onBack = onBackClick)
                else -> {
                    LazyColumn(
                        state = listState,
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(
                            bottom = bottomReserve + 28.dp
                        )
                    ) {
                        item {
                            HeroSection(
                                book = currentBook,
                                coverUrl = coverUrl,
                                averageRating = averageRating.toFloat(),
                                ratingsCount = ratingsCount,
                                hasRatings = ratingsCount > 0,
                                onAuthorClick = { onAuthorClick(currentBook.author) }
                            )
                        }

                        item {
                            PersonalActions(
                                myRating = myRating,
                                inCollection = inCollection,
                                collectionFavorite = collectionFavorite,
                                collectionStatus = collectionStatus,
                                onRate = {
                                    if (!isMember) {
                                        sheet = DetailSheet.Login
                                    } else {
                                        draftRating = myRating
                                        deleteRatingConfirm = false
                                        sheet = DetailSheet.Rating
                                    }
                                },
                                onCollection = {
                                    if (!isMember) sheet = DetailSheet.Login
                                    else sheet = DetailSheet.Collection
                                }
                            )
                        }

                        item {
                            AvailabilitySection(
                                book = currentBook,
                                availability = copiesAvailability,
                                onOpenDetail = { sheet = DetailSheet.Availability }
                            )
                        }

                        item {
                            BibliographySection(
                                book = currentBook,
                                expanded = bibExpanded,
                                onToggle = { bibExpanded = !bibExpanded }
                            )
                        }

                        stickyHeader {
                            TabStrip(
                                selectedTab = tab,
                                commentCount = commentState.items.size,
                                commentsLoading = commentState.loading,
                                onSelect = { tab = it }
                            )
                        }

                        if (tab == 0) {
                            item {
                                SynopsisSection(
                                    book = currentBook,
                                    expanded = synopsisExpanded,
                                    onToggle = { synopsisExpanded = !synopsisExpanded }
                                )
                            }
                        } else {
                            item {
                                CommentsSection(
                                    state = commentState,
                                    isMember = isMember,
                                    access = access,
                                    meInitials = meInitials,
                                    editingId = editTargetId,
                                    editText = editText,
                                    replyTargetId = replyTargetId,
                                    replyText = replyText,
                                    onEditChange = { editText = it },
                                    onEditSave = {
                                        val id = editTargetId
                                        val text = editText.trim()
                                        if (id != null && text.isNotEmpty()) {
                                            commentsViewModel.update(id, text)
                                        }
                                        editTargetId = null
                                    },
                                    onEditCancel = { editTargetId = null },
                                    onReplyChange = { replyText = it },
                                    onReplySend = {
                                        val target = replyTargetId
                                        if (target != null && replyText.trim().isNotEmpty()) {
                                            commentsViewModel.reply(
                                                target,
                                                replyText.trim(),
                                                false
                                            )
                                            replyText = ""
                                            replyTargetId = null
                                        }
                                    },
                                    onReplyCancel = {
                                        replyTargetId = null
                                        replyText = ""
                                    },
                                    onOpenComposer = {
                                        if (!isMember) sheet = DetailSheet.Login
                                        else composing = true
                                    },
                                    onToggleLike = { commentsViewModel.toggleLike(it) },
                                    onReply = { comment ->
                                        if (!isMember) {
                                            sheet = DetailSheet.Login
                                        } else {
                                            replyTargetId = comment.id
                                            replyText = ""
                                        }
                                    },
                                    onMenu = { comment ->
                                        sheetCommentId = comment.id
                                        sheet = DetailSheet.CommentMenu
                                    },
                                    onOpenProfile = { comment ->
                                        val username = comment.author.username
                                        if (username.isNullOrBlank()) {
                                            showToast("Profil pembaca tidak tersedia")
                                        } else {
                                            profileTarget = username
                                            bookDetailViewModel.loadProfilePeek(username)
                                            sheet = DetailSheet.Profile
                                        }
                                    },
                                    meAvatarUrl = myAvatarUrl,
                                    myUserId = myUserId
                                )
                            }
                        }

                        if (relatedBooks.isNotEmpty()) {
                            item {
                                CarouselSection(
                                    title = "Buku Serupa",
                                    subtitle = "Mungkin kamu juga menyukai buku-buku ini.",
                                    books = relatedBooks,
                                    onOpenBook = onOpenBook
                                )
                            }
                        }

                        if (authorWorks.isNotEmpty()) {
                            item {
                                CarouselSection(
                                    title = "Karya Lain dari ${currentBook.author}",
                                    subtitle = null,
                                    books = authorWorks,
                                    onOpenBook = onOpenBook
                                )
                            }
                        }

                        item { Spacer(Modifier.height(28.dp)) }
                    }
                }
            }
        }

        // ---------- Bar pinjam / composer di bawah ----------
        if (currentBook != null) {
            if (composing) {
                DockedComposer(
                    meInitials = meInitials,
                    meHandle = meHandle,
                    text = composerText,
                    posting = commentState.posting,
                    onTextChange = { composerText = it },
                    onCancel = {
                        composing = false
                        composerText = ""
                    },
                    onSend = {
                        val text = composerText.trim()
                        if (text.isNotEmpty()) {
                            commentsViewModel.post(text, false)
                            composerText = ""
                            composing = false
                        }
                    },
                    modifier = Modifier.align(Alignment.BottomCenter),
                    meAvatarUrl = myAvatarUrl
                )
            } else {
                BorrowBar(
                    available = currentBook.availableStock,
                    total = currentBook.stock,
                    label = ctaLabel,
                    enabled = ctaEnabled,
                    busy = isBorrowing,
                    onAvailableClick = {
                        sheet = DetailSheet.Availability
                    },
                    onBorrowClick = {
                        when (access) {
                            DetailAccess.Anonymous -> onOpenLogin()
                            DetailAccess.Guest -> onOpenMembership()
                            DetailAccess.Member -> onRequestBorrowScan(
                                numericBookId,
                                currentBook.title
                            )
                        }
                    },
                    modifier = Modifier.align(Alignment.BottomCenter)
                )
            }
        }

        // ---------- Toast ----------
        DetailToast(
            message = toast,
            isError = toastIsError,
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .padding(bottom = bottomReserve + 18.dp, start = 20.dp, end = 20.dp)
        )

        // ---------- Sheet ----------
        DetailSheetHost(
            visible = sheetVisible,
            sheet = sheet,
            onClose = {
                sheet = DetailSheet.None
                deleteRatingConfirm = false
                reportReasonCode = null
            },
            book = currentBook,
            coverUrl = coverUrl,
            access = access,
            onLogin = {
                sheet = DetailSheet.None
                onOpenLogin()
            },
            onMembership = {
                sheet = DetailSheet.None
                onOpenMembership()
            },
            // Availability
            racksAvailable = currentBook?.availableStock ?: 0,
            racksTotal = currentBook?.stock ?: 0,
            copiesAvailability = copiesAvailability,
            // Rating
            myRating = myRating,
            draftRating = draftRating,
            deleteConfirm = deleteRatingConfirm,
            ratingBusy = ratingState.submitting,
            ratingError = ratingSheetError,
            onDraftChange = { draftRating = it },
            onSaveRating = { ratingViewModel.submit(draftRating) },
            onAskDeleteRating = { deleteRatingConfirm = true },
            onCancelDeleteRating = { deleteRatingConfirm = false },
            onDeleteRating = { ratingViewModel.remove() },
            // Collection
            collectionStatus = collectionStatus,
            collectionFavorite = collectionFavorite,
            collectionBusy = collectionBusy,
            onPickStatus = { bookDetailViewModel.setCollectionStatus(it) },
            onToggleFavorite = { bookDetailViewModel.toggleCollectionFavorite() },
            onRemoveCollection = { bookDetailViewModel.removeFromCollection() },
            // Share
            shareSlug = currentBook?.id?.toString() ?: "",
            onCopied = { showToast("Link buku disalin") },
            onShareApps = { showToast("Membuka menu bagikan Android") },
            onReportBook = { showToast("Terima kasih. Laporanmu kami teruskan ke pustakawan.") },
            // Comment menu / report
            targetComment = commentState.items.firstOrNull { it.id == sheetCommentId },
            reportReasons = commentState.reportReasons,
            reportReasonCode = reportReasonCode,
            reporting = commentState.reporting,
            onPickReportReason = { reportReasonCode = it },
            onSendReport = {
                reportReasonCode?.let { code ->
                    commentsViewModel.submitReport(code, null)
                }
                sheet = DetailSheet.None
            },
            onMenuEdit = {
                val comment = commentState.items.firstOrNull { it.id == sheetCommentId }
                editTargetId = sheetCommentId
                editText = comment?.body.orEmpty()
                sheet = DetailSheet.None
            },
            onMenuDelete = {
                sheetCommentId?.let { commentsViewModel.delete(it) }
                sheet = DetailSheet.None
            },
            onMenuReport = {
                sheetCommentId?.let { commentsViewModel.openReport(it) }
                reportReasonCode = null
                sheet = DetailSheet.Report
            },
            // Profile peek
            profilePeek = profilePeek,
            profilePeekLoading = profilePeekLoading,
            onOpenReaderProfile = {
                val username = profileTarget
                sheet = DetailSheet.None
                if (!username.isNullOrBlank()) onOpenReaderProfile(username)
            }
        )

        if (sheet == DetailSheet.None) bookDetailViewModel.clearProfilePeek()

        // Borrow success dialog
        if (borrowSuccess != null) {
            BorrowSuccessDialog(
                bookTitle = currentBook?.title.orEmpty(),
                message = borrowSuccess.orEmpty(),
                onDismiss = {
                    bookDetailViewModel.clearBorrowSuccess()
                    onBorrowSuccess()
                }
            )
        }
    }
}

// ====================================================================================
// HEADER
// ====================================================================================

@Composable
private fun DetailHeader(
    onBack: () -> Unit,
    onShare: () -> Unit,
    onMore: () -> Unit
) {
    Column(
        Modifier
            .fillMaxWidth()
            .background(DetailColors.Paper)
    ) {
        Row(
            Modifier
                .fillMaxWidth()
                .windowInsetsPadding(WindowInsets.statusBars)
                .height(52.dp)
                .padding(horizontal = 8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            HeaderIconButton(
                icon = {
                    Icon(
                        imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                        contentDescription = "Kembali",
                        tint = DetailColors.Ink,
                        modifier = Modifier.size(24.dp)
                    )
                },
                onClick = onBack
            )
            Spacer(Modifier.weight(1f))
            HeaderIconButton(
                icon = {
                    Icon(
                        imageVector = Icons.Outlined.Share,
                        contentDescription = "Bagikan",
                        tint = DetailColors.Ink,
                        modifier = Modifier.size(23.dp)
                    )
                },
                onClick = onShare
            )
            HeaderIconButton(
                icon = {
                    Icon(
                        imageVector = Icons.Filled.MoreVert,
                        contentDescription = "Opsi lainnya",
                        tint = DetailColors.Ink,
                        modifier = Modifier.size(24.dp)
                    )
                },
                onClick = onMore
            )
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
    }
}

@Composable
private fun HeaderIconButton(icon: @Composable () -> Unit, onClick: () -> Unit) {
    Box(
        Modifier
            .size(44.dp)
            .clip(RoundedCornerShape(10.dp))
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) { icon() }
}

// ====================================================================================
// STATE HALAMAN
// ====================================================================================

@Composable
private fun LoadingState() {
    val alpha = rememberPulseAlpha()
    Column(Modifier.fillMaxSize().padding(horizontal = 20.dp, vertical = 24.dp)) {
        Row {
            SkeletonBox(Modifier.size(width = 148.dp, height = 222.dp), radius = 6.dp, alpha = alpha)
            Spacer(Modifier.width(18.dp))
            Column(Modifier.weight(1f).padding(top = 6.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                SkeletonBox(Modifier.width(60.dp).height(10.dp), radius = 3.dp, alpha = alpha)
                SkeletonBox(Modifier.fillMaxWidth().height(26.dp), radius = 4.dp, alpha = alpha)
                SkeletonBox(Modifier.fillMaxWidth(0.7f).height(26.dp), radius = 4.dp, alpha = alpha)
                SkeletonBox(Modifier.fillMaxWidth(0.5f).height(14.dp), radius = 3.dp, alpha = alpha)
                SkeletonBox(Modifier.fillMaxWidth(0.65f).height(14.dp), radius = 3.dp, alpha = alpha)
            }
        }
        Spacer(Modifier.height(22.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            SkeletonBox(Modifier.weight(1f).height(52.dp), radius = 10.dp, alpha = alpha)
            SkeletonBox(Modifier.weight(1f).height(52.dp), radius = 10.dp, alpha = alpha)
        }
        Spacer(Modifier.height(30.dp))
        SkeletonBox(Modifier.fillMaxWidth(0.4f).height(20.dp), alpha = alpha)
        Spacer(Modifier.height(16.dp))
        SkeletonBox(Modifier.fillMaxWidth().height(64.dp), alpha = alpha)
        Spacer(Modifier.height(30.dp))
        SkeletonBox(Modifier.fillMaxWidth().height(14.dp), radius = 3.dp, alpha = alpha)
        Spacer(Modifier.height(10.dp))
        SkeletonBox(Modifier.fillMaxWidth(0.9f).height(14.dp), radius = 3.dp, alpha = alpha)
        Spacer(Modifier.height(10.dp))
        SkeletonBox(Modifier.fillMaxWidth(0.8f).height(14.dp), radius = 3.dp, alpha = alpha)
    }
}

@Composable
private fun ErrorState(onRetry: () -> Unit, onBack: () -> Unit) {
    Column(
        Modifier.fillMaxSize().padding(horizontal = 40.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Box(
            Modifier.size(64.dp).background(DetailColors.DangerSoft, CircleShape),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Outlined.ErrorOutline,
                contentDescription = null,
                tint = DetailColors.Danger,
                modifier = Modifier.size(28.dp)
            )
        }
        Spacer(Modifier.height(18.dp))
        Text("Halaman gagal dimuat", style = DetailText.EmptyStateTitle.copy(fontSize = 22.sp))
        Spacer(Modifier.height(8.dp))
        Text(
            text = "Periksa koneksi internetmu, lalu coba lagi.",
            style = DetailText.BodySmall.copy(fontSize = 14.sp, lineHeight = 22.sp),
            textAlign = TextAlign.Center
        )
        Spacer(Modifier.height(20.dp))
        Box(
            Modifier
                .clip(RoundedCornerShape(10.dp))
                .background(DetailColors.Green)
                .clickable(onClick = onRetry)
                .padding(horizontal = 28.dp, vertical = 13.dp)
        ) {
            Text(
                "Coba Lagi",
                fontSize = 14.sp,
                fontWeight = FontWeight.ExtraBold,
                color = Color.White,
                fontFamily = ManropeFamily
            )
        }
        Spacer(Modifier.height(8.dp))
        Text(
            "Kembali",
            fontSize = 14.sp,
            fontWeight = FontWeight.Bold,
            color = DetailColors.Muted,
            fontFamily = ManropeFamily,
            modifier = Modifier
                .clip(RoundedCornerShape(10.dp))
                .clickable(onClick = onBack)
                .padding(horizontal = 16.dp, vertical = 12.dp)
        )
    }
}

@Composable
private fun NotFoundState(onBack: () -> Unit) {
    Column(
        Modifier.fillMaxSize().padding(horizontal = 40.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Box(
            Modifier.size(64.dp).background(DetailColors.ChipBg, CircleShape),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Outlined.MenuBook,
                contentDescription = null,
                tint = DetailColors.Muted,
                modifier = Modifier.size(28.dp)
            )
        }
        Spacer(Modifier.height(18.dp))
        Text("Buku tidak ditemukan", style = DetailText.EmptyStateTitle.copy(fontSize = 22.sp))
        Spacer(Modifier.height(8.dp))
        Text(
            text = "Buku ini mungkin sudah dihapus dari katalog atau tautannya kurang tepat.",
            style = DetailText.BodySmall.copy(fontSize = 14.sp, lineHeight = 22.sp),
            textAlign = TextAlign.Center
        )
        Spacer(Modifier.height(20.dp))
        Box(
            Modifier
                .clip(RoundedCornerShape(10.dp))
                .border(1.5.dp, DetailColors.Green, RoundedCornerShape(10.dp))
                .clickable(onClick = onBack)
                .padding(horizontal = 24.dp, vertical = 12.dp)
        ) {
            Text(
                "Kembali",
                fontSize = 14.sp,
                fontWeight = FontWeight.Bold,
                color = DetailColors.GreenDeep,
                fontFamily = ManropeFamily
            )
        }
    }
}
