package com.pinjaminperpus.mobile_android.ui.screens.activity

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BorrowingResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ExtensionResponse
import com.pinjaminperpus.mobile_android.data.remote.response.FineChargeResponse
import com.pinjaminperpus.mobile_android.data.remote.response.FineTransactionResponse
import com.pinjaminperpus.mobile_android.data.remote.response.FineCaseResponse
import com.pinjaminperpus.mobile_android.data.remote.response.methodLabel
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActAlert
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActBadge
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActButton
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActButtonStyle
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActColors
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActCover
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActDatePair
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActFormat
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActKeyValueRow
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActProgressBar
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActText
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.BadgeTone
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.CoverWidth
import com.pinjaminperpus.mobile_android.ui.viewmodel.BorrowingViewModel

/**
 * Detail satu transaksi peminjaman / denda.
 * Menggabungkan frame 05 (aktif), 06 (terlambat), 07 (selesai), 08 (denda)
 * dalam satu layar yang menyesuaikan diri menurut status backend.
 */
@Composable
fun ActivityDetailScreen(
    borrowingId: Int,
    fineId: Int?,
    borrowingViewModel: BorrowingViewModel,
    onBack: () -> Unit,
    onOpenFinePayment: (Int?) -> Unit
) {
    val detail by borrowingViewModel.borrowingDetail.collectAsState()
    val fineCases by borrowingViewModel.fineCases.collectAsState()
    val isProcessing by borrowingViewModel.isProcessing.collectAsState()
    val error by borrowingViewModel.error.collectAsState()
    val successMessage by borrowingViewModel.successMessage.collectAsState()

    var extendTarget by remember { mutableStateOf<BorrowingResponse?>(null) }
    var extendReason by remember { mutableStateOf("") }
    var returnTarget by remember { mutableStateOf<BorrowingResponse?>(null) }

    LaunchedEffect(borrowingId) {
        borrowingViewModel.loadBorrowingDetail(borrowingId)
        borrowingViewModel.loadFineCases()
    }

    LaunchedEffect(successMessage) {
        successMessage?.let {
            borrowingViewModel.clearSuccessMessage()
            borrowingViewModel.loadBorrowingDetail(borrowingId)
            extendTarget = null
            extendReason = ""
            returnTarget = null
        }
    }

    val borrowing = detail
    val baseUrl = remember { ApiConfig.getStorageBaseUrl() }
    val fine: FineCaseResponse? = remember(fineCases, fineId, borrowingId) {
        fineCases.firstOrNull { it.id == fineId }
            ?: fineCases.firstOrNull { it.borrowingId == borrowingId }
    }

    Box(Modifier.fillMaxSize().background(ActColors.Bg)) {
        Column(Modifier.fillMaxSize()) {
            // Header (.top.d)
            Column(Modifier.fillMaxWidth().background(ActColors.White)) {
                Row(
                    Modifier
                        .fillMaxWidth()
                        .statusBarsPadding()
                        .padding(start = 8.dp, end = 16.dp, top = 8.dp, bottom = 8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Box(
                        Modifier
                            .size(44.dp)
                            .clip(RoundedCornerShape(12.dp))
                            .clickable(onClick = onBack),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(
                            Icons.AutoMirrored.Filled.ArrowBack,
                            contentDescription = "Kembali",
                            tint = ActColors.Text,
                            modifier = Modifier.size(24.dp)
                        )
                    }
                    Text(
                        text = when {
                            fineId != null -> "Detail Denda"
                            borrowing?.status == "returned" -> "Detail Riwayat"
                            else -> "Detail Peminjaman"
                        },
                        style = ActText.TopTitleSmall
                    )
                }
                Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
            }

            if (borrowing == null) {
                Column(
                    Modifier.fillMaxSize(),
                    horizontalAlignment = Alignment.CenterHorizontally,
                    verticalArrangement = Arrangement.Center
                ) {
                    com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActSpinner(
                        color = ActColors.Green,
                        size = 28.dp
                    )
                }
            } else {
                val state = borrowing.loanState()
                val coverUrl = borrowing.getBookCoverUrl(baseUrl)
                val isReturned = borrowing.status == "returned"

                Column(
                    Modifier
                        .weight(1f)
                        .verticalScroll(rememberScrollState())
                ) {
                    // ---------- Blok buku ----------
                    Section {
                        Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                            ActCover(
                                title = borrowing.book?.title ?: "Buku",
                                author = borrowing.book?.author,
                                coverUrl = coverUrl,
                                seed = borrowing.bookId,
                                width = CoverWidth.Detail
                            )
                            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                ActBadge(state.label, state.tone)
                                Text(
                                    text = borrowing.book?.title ?: "Buku",
                                    style = ActText.BookTitleLarge,
                                    maxLines = 3,
                                    overflow = TextOverflow.Ellipsis
                                )
                                Text(borrowing.book?.author.orEmpty(), style = ActText.BookAuthor)
                                borrowing.copyIdLabel()?.let { Text(it, style = ActText.CopyId) }
                            }
                        }
                    }

                    // ---------- Masa peminjaman ----------
                    if (!isReturned) {
                        Section {
                            SectionTitle("Masa peminjaman")
                            ActDatePair(
                                startLabel = "Tanggal peminjaman",
                                startValue = ActFormat.date(borrowing.borrowDate),
                                endLabel = "Batas pengembalian",
                                endValue = ActFormat.date(borrowing.dueDate)
                            )
                            Spacer(Modifier.height(8.dp))
                            ActProgressBar(
                                fraction = borrowing.progressFraction(),
                                color = state.progressColor()
                            )
                            Spacer(Modifier.height(8.dp))
                            Row(
                                Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween
                            ) {
                                Text(
                                    borrowing.remainingLabel(),
                                    style = ActText.Remaining.copy(
                                        color = when (state) {
                                            LoanState.Overdue -> ActColors.RedText
                                            LoanState.DueSoon, LoanState.WaitingReturn,
                                            LoanState.ExtensionPending -> ActColors.AmberText
                                            else -> ActColors.GreenDeep
                                        }
                                    )
                                )
                                Text(
                                    borrowing.dayCounterLabel(),
                                    style = ActText.Extra.copy(fontWeight = FontWeight.SemiBold)
                                )
                            }
                        }
                    }

                    // ---------- Denda ----------
                    if (state == LoanState.Overdue || (fine != null && fine.outstandingAmount > 0)) {
                        val amount = if (fine != null && fine.outstandingAmount > 0) {
                            fine.outstandingAmount
                        } else borrowing.runningFine()
                        Section {
                            Row(
                                Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                SectionTitle("Denda")
                                ActBadge(
                                    if (state == LoanState.Overdue) "Denda Berjalan" else "Belum Dibayar",
                                    if (state == LoanState.Overdue) BadgeTone.Error else BadgeTone.Warn
                                )
                            }
                            Spacer(Modifier.height(8.dp))
                            Text(ActFormat.rupiah(amount), style = ActText.SerifNumber)
                            Spacer(Modifier.height(10.dp))
                            ActAlert(
                                text = if (state == LoanState.Overdue) {
                                    "Denda bertambah sampai staf mengonfirmasi pengembalian. " +
                                        "Mengajukan pengembalian tidak menghentikannya."
                                } else {
                                    "Buku sudah dikembalikan. Jumlah denda sudah final."
                                },
                                tone = if (state == LoanState.Overdue) BadgeTone.Error else BadgeTone.Warn,
                                icon = Icons.Outlined.WarningAmber
                            )
                            Spacer(Modifier.height(10.dp))
                            ActKeyValueRow(label = "Total denda", value = ActFormat.rupiah(fine?.subtotalAmount ?: amount))
                            ActKeyValueRow(label = "Sudah dibayar", value = ActFormat.rupiah(fine?.paidAmount ?: 0))
                            ActKeyValueRow(
                                label = "Sisa tagihan",
                                value = ActFormat.rupiah(fine?.outstandingAmount ?: amount),
                                big = true,
                                showDivider = false
                            )
                            val charges = (fine?.charges as List<FineChargeResponse>?).orEmpty()
                            if (charges.isNotEmpty()) {
                                Spacer(Modifier.height(6.dp))
                                charges.forEach { charge ->
                                    Text(
                                        text = "${charge.description} · ${ActFormat.rupiah(charge.amount)}",
                                        style = ActText.Extra
                                    )
                                }
                            }
                        }
                    }

                    // ---------- Perpanjangan ----------
                    Section {
                        Row(
                            Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            SectionTitle("Perpanjangan")
                            ActBadge(
                                text = when {
                                    isReturned -> "Tidak berlaku"
                                    borrowing.canExtend -> "Dapat diperpanjang"
                                    state == LoanState.Overdue -> "Tidak tersedia"
                                    else -> "Tidak tersedia"
                                },
                                tone = when {
                                    isReturned -> BadgeTone.Neutral
                                    borrowing.canExtend -> BadgeTone.Ok
                                    else -> BadgeTone.Neutral
                                }
                            )
                        }
                        Spacer(Modifier.height(4.dp))
                        val approved = borrowing.approvedExtensionCount()
                        val extensions = (borrowing.extensionRequests as List<ExtensionResponse>?) ?: emptyList()
                        ActKeyValueRow(
                            label = "Batas pengembalian saat ini",
                            value = ActFormat.date(borrowing.dueDate)
                        )
                        ActKeyValueRow(label = "Perpanjangan terpakai", value = "$approved dari maks. 2")
                        if (extensions.isNotEmpty()) {
                            extensions.forEach { extension ->
                                ActKeyValueRow(
                                    label = "Diajukan ${ActFormat.date(extension.requestDate ?: extension.createdAt)}",
                                    value = extension.getStatusText() +
                                        if (extension.newDueDate != null) " · ${ActFormat.date(extension.newDueDate)}" else ""
                                )
                            }
                        }
                        if (state == LoanState.Overdue) {
                            Text(
                                "Buku sudah melewati batas pengembalian ${ActFormat.date(borrowing.dueDate)}.",
                                style = ActText.Extra
                            )
                        }
                    }

                    // ---------- Informasi transaksi ----------
                    Section {
                        SectionTitle("Informasi transaksi")
                        Spacer(Modifier.height(4.dp))
                        ActKeyValueRow(label = "ID transaksi", value = "TRX-${borrowing.id}")
                        borrowing.copyCode?.takeIf { it.isNotBlank() }?.let {
                            ActKeyValueRow(label = "ID eksemplar", value = it)
                        }
                        ActKeyValueRow(label = "Dipinjam", value = ActFormat.dateTime(borrowing.borrowDate))
                        ActKeyValueRow(label = "Jatuh tempo awal", value = ActFormat.date(borrowing.dueDate))
                        if (isReturned) {
                            ActKeyValueRow(label = "Dikembalikan", value = ActFormat.date(borrowing.returnDate))
                            ActKeyValueRow(label = "Status akhir", value = "Selesai", showDivider = false)
                        }
                        if (!borrowing.notes.isNullOrBlank()) {
                            ActKeyValueRow(label = "Catatan", value = borrowing.notes.orEmpty(), showDivider = false)
                        }
                    }

                    // ---------- Aktivitas (timeline) ----------
                    Section {
                        SectionTitle("Aktivitas")
                        Spacer(Modifier.height(10.dp))
                        val events = buildTimeline(borrowing, fine)
                        events.forEachIndexed { index, event ->
                            TimelineRow(
                                event = event,
                                isLast = index == events.lastIndex
                            )
                        }
                    }

                    Spacer(Modifier.height(16.dp))
                }

                // ---------- Bar aksi ----------
                Column(Modifier.fillMaxWidth().background(ActColors.White)) {
                    Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
                    Row(
                        Modifier
                            .fillMaxWidth()
                            .navigationBarsPadding()
                            .padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 20.dp),
                        horizontalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        when {
                            isReturned -> {
                                ActButton(
                                    label = "Kembali ke Aktivitas",
                                    onClick = onBack,
                                    style = ActButtonStyle.Secondary,
                                    modifier = Modifier.weight(1f)
                                )
                            }
                            state == LoanState.Overdue -> {
                                ActButton(
                                    label = "Bayar Denda",
                                    onClick = { onOpenFinePayment(fine?.id) },
                                    style = ActButtonStyle.Secondary,
                                    modifier = Modifier.weight(1f)
                                )
                                ActButton(
                                    label = "Ajukan Pengembalian",
                                    onClick = { returnTarget = borrowing },
                                    style = ActButtonStyle.Primary,
                                    modifier = Modifier.weight(1f)
                                )
                            }
                            state == LoanState.WaitingReturn || state == LoanState.Pending -> {
                                ActButton(
                                    label = "Kembali ke Aktivitas",
                                    onClick = onBack,
                                    style = ActButtonStyle.Secondary,
                                    modifier = Modifier.weight(1f)
                                )
                            }
                            else -> {
                                ActButton(
                                    label = "Perpanjang",
                                    onClick = {
                                        extendTarget = borrowing
                                        extendReason = ""
                                    },
                                    style = if (borrowing.canExtend) ActButtonStyle.Secondary
                                    else ActButtonStyle.Disabled,
                                    enabled = borrowing.canExtend && state != LoanState.ExtensionPending,
                                    modifier = Modifier.weight(1f)
                                )
                                ActButton(
                                    label = "Ajukan Pengembalian",
                                    onClick = { returnTarget = borrowing },
                                    style = ActButtonStyle.Primary,
                                    modifier = Modifier.weight(1f)
                                )
                            }
                        }
                    }
                }
            }
        }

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
    }
}

// ====================================================================================
// BAGIAN PENDUKUNG
// ====================================================================================

@Composable
private fun Section(content: @Composable ColumnScope.() -> Unit) {
    Column(
        Modifier
            .fillMaxWidth()
            .background(ActColors.White)
            .padding(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 16.dp),
        content = content
    )
    Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
}

@Composable
private fun SectionTitle(text: String) {
    Text(text, style = ActText.SubSection)
}

private data class TimelineEvent(
    val title: String,
    val detail: String?,
    val whenLabel: String?,
    val tone: BadgeTone
)

/** Timeline disusun hanya dari timestamp yang benar-benar dikirim backend. */
private fun buildTimeline(borrowing: BorrowingResponse, fine: FineCaseResponse?): List<TimelineEvent> {
    val events = mutableListOf<TimelineEvent>()

    events += TimelineEvent(
        title = "Buku dipinjam",
        detail = borrowing.copyIdLabel(),
        whenLabel = ActFormat.dateTime(borrowing.borrowDate),
        tone = BadgeTone.Ok
    )

    val extensions = (borrowing.extensionRequests as List<ExtensionResponse>?) ?: emptyList()
    extensions.sortedBy { it.createdAt ?: "" }.forEach { extension ->
        events += TimelineEvent(
            title = when (extension.status) {
                "approved" -> "Perpanjangan disetujui"
                "rejected" -> "Perpanjangan ditolak"
                else -> "Perpanjangan diajukan"
            },
            detail = buildString {
                if (extension.newDueDate != null) {
                    append("Batas baru ${ActFormat.date(extension.newDueDate)}")
                }
                if (!extension.reason.isNullOrBlank()) {
                    if (isNotEmpty()) append(" · ")
                    append(extension.reason)
                }
            }.ifEmpty { null },
            whenLabel = ActFormat.dateTime(extension.processedDate ?: extension.createdAt ?: extension.requestDate),
            tone = when (extension.status) {
                "approved" -> BadgeTone.Ok
                "rejected" -> BadgeTone.Error
                else -> BadgeTone.Violet
            }
        )
    }

    if (borrowing.isOverdue) {
        events += TimelineEvent(
            title = "Melewati batas pengembalian",
            detail = fine?.let { "Denda ${ActFormat.rupiah(it.subtotalAmount)}" }
                ?: (borrowing.calculatedFine.takeIf { it > 0 }?.let { "Denda ${ActFormat.rupiah(it)}" }),
            whenLabel = ActFormat.date(borrowing.dueDate),
            tone = BadgeTone.Error
        )
    }

    if (borrowing.status == "waiting_return") {
        events += TimelineEvent(
            title = "Pengembalian diajukan",
            detail = "Menunggu pemeriksaan staf",
            whenLabel = ActFormat.dateTime(borrowing.updatedAt),
            tone = BadgeTone.Info
        )
    }

    if (borrowing.status == "returned") {
        val late = ActFormat.daysBetween(borrowing.dueDate, borrowing.returnDate)
        events += TimelineEvent(
            title = "Buku dikembalikan",
            detail = if (late > 0) "Terlambat $late hari" else "Tepat waktu",
            whenLabel = ActFormat.dateTime(borrowing.returnDate),
            tone = if (late > 0) BadgeTone.Warn else BadgeTone.Ok
        )
    }

    ((fine?.transactions as List<FineTransactionResponse>?).orEmpty())
        .filter { it.status == "paid" }.forEach { transaction ->
        events += TimelineEvent(
            title = "Pembayaran denda",
            detail = "${ActFormat.rupiah(transaction.paidAmount)} · ${transaction.methodLabel()}",
            whenLabel = ActFormat.dateTime(transaction.paidAt ?: transaction.createdAt),
            tone = BadgeTone.Ok
        )
    }

    return events
}

@Composable
private fun TimelineRow(event: TimelineEvent, isLast: Boolean) {
    val (bg, fg) = when (event.tone) {
        BadgeTone.Ok -> ActColors.Green to Color.White
        BadgeTone.Warn -> ActColors.Amber to Color(0xFF3B2600)
        BadgeTone.Error -> ActColors.Red to Color.White
        BadgeTone.Info -> ActColors.Blue to Color.White
        BadgeTone.Violet -> ActColors.Violet to Color.White
        BadgeTone.Neutral -> ActColors.NeutralTint to ActColors.NeutralText
    }
    Row(Modifier.fillMaxWidth()) {
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Box(
                Modifier.size(24.dp).clip(CircleShape).background(bg),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    Icons.Outlined.Check,
                    contentDescription = null,
                    tint = fg,
                    modifier = Modifier.size(14.dp)
                )
            }
            if (!isLast) {
                Box(
                    Modifier
                        .width(2.dp)
                        .height(40.dp)
                        .background(ActColors.Line)
                )
            }
        }
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f).padding(bottom = if (isLast) 0.dp else 16.dp)) {
            Text(
                event.title,
                fontSize = 14.sp,
                lineHeight = 19.sp,
                fontWeight = FontWeight.Bold,
                color = ActColors.Title
            )
            if (event.detail != null) {
                Text(
                    event.detail,
                    fontSize = 12.5.sp,
                    lineHeight = 17.sp,
                    color = ActColors.Muted
                )
            }
            if (event.whenLabel != null) {
                Text(
                    event.whenLabel,
                    fontSize = 12.sp,
                    lineHeight = 16.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = ActColors.Muted
                )
            }
        }
    }
}
