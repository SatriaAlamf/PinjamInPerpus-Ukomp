package com.pinjaminperpus.mobile_android.ui.screens.activity

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.response.BorrowingResponse
import com.pinjaminperpus.mobile_android.data.remote.response.FineCaseResponse
import com.pinjaminperpus.mobile_android.data.remote.response.FineTransactionResponse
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

// ====================================================================================
// RINGKASAN (.sum) — 3 kolom angka
// ====================================================================================

@Composable
fun ActivitySummaryStrip(
    activeCount: Int,
    dueSoonCount: Int,
    overdueCount: Int
) {
    val columns = listOf(
        Triple("$activeCount", "Sedang dipinjam", ActColors.Title),
        Triple("$dueSoonCount", "Segera jatuh tempo", ActColors.AmberText),
        Triple("$overdueCount", "Terlambat", ActColors.Red)
    )
    Row(
        Modifier
            .fillMaxWidth()
            .height(IntrinsicSize.Min)
            .clip(RoundedCornerShape(8.dp))
            .background(ActColors.White)
            .border(1.dp, ActColors.Line, RoundedCornerShape(8.dp))
    ) {
        columns.forEachIndexed { index, (value, label, color) ->
            if (index > 0) {
                Box(Modifier.width(1.dp).fillMaxHeight().background(ActColors.Line))
            }
            Column(Modifier.weight(1f).padding(horizontal = 14.dp, vertical = 12.dp)) {
                Text(value, style = ActText.BigNumber.copy(color = color))
                Spacer(Modifier.height(2.dp))
                Text(label, style = ActText.Extra.copy(fontWeight = FontWeight.SemiBold), maxLines = 1)
            }
        }
    }
}

// ====================================================================================
// KARTU PEMINJAMAN AKTIF (.bc)
// ====================================================================================

@Composable
fun LoanCard(
    borrowing: BorrowingResponse,
    coverUrl: String?,
    onOpenDetail: () -> Unit,
    onExtend: () -> Unit,
    onReturn: () -> Unit,
    onPayFine: () -> Unit,
    /** Outstanding tagihan denda nyata untuk peminjaman ini, bila sudah ada di backend. */
    fineOutstanding: Int? = null
) {
    val state = borrowing.loanState()
    val book = borrowing.book
    val runningFine = fineOutstanding ?: borrowing.runningFine()
    val rate = fineRatePerDay(borrowing)

    Column(
        Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .background(ActColors.White)
            .border(1.dp, ActColors.Line, RoundedCornerShape(8.dp))
            .padding(12.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Row(
            Modifier.fillMaxWidth().clickable(onClick = onOpenDetail),
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            ActCover(
                title = book?.title ?: "Buku",
                author = book?.author,
                coverUrl = coverUrl,
                seed = borrowing.bookId,
                width = CoverWidth.Row
            )
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                ActBadge(state.label, state.tone)
                Text(
                    text = book?.title ?: "Buku",
                    style = ActText.BookTitle,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                if (!book?.author.isNullOrBlank()) {
                    Text(
                        text = book.author.orEmpty(),
                        style = ActText.BookAuthor,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
                borrowing.copyIdLabel()?.let { Text(it, style = ActText.CopyId) }
            }
        }

        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            ActDatePair(
                startLabel = "Dipinjam",
                startValue = ActFormat.date(borrowing.borrowDate),
                endLabel = "Batas kembali",
                endValue = ActFormat.date(borrowing.dueDate)
            )
            ActProgressBar(
                fraction = borrowing.progressFraction(),
                color = state.progressColor()
            )
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                Text(
                    text = borrowing.remainingLabel(),
                    style = ActText.Remaining.copy(color = remainingTone(state))
                )
                Text(
                    borrowing.dayCounterLabel(),
                    style = ActText.Extra.copy(fontWeight = FontWeight.SemiBold)
                )
            }
        }

        when (state) {
            LoanState.Overdue -> ActAlert(
                text = "Denda berjalan ${ActFormat.rupiah(runningFine)}" +
                    (if (rate > 0) " · ${ActFormat.rupiah(rate)} per hari" else "") +
                    ". Terus bertambah sampai staf mengonfirmasi pengembalian.",
                tone = BadgeTone.Error
            )
            LoanState.WaitingReturn -> ActAlert(
                text = "Pengembalian sudah diajukan. Bawa buku ke perpustakaan — buku belum dianggap " +
                    "kembali sebelum staf mengonfirmasi.",
                tone = BadgeTone.Info,
                icon = Icons.Outlined.Info
            )
            LoanState.ExtensionPending -> ActAlert(
                text = "Perpanjangan diajukan dan menunggu keputusan. Batas kembali masih " +
                    "${ActFormat.date(borrowing.dueDate)} sampai permohonan disetujui.",
                tone = BadgeTone.Violet,
                icon = Icons.Outlined.Info
            )
            LoanState.Pending -> ActAlert(
                text = "Pengajuan peminjaman menunggu konfirmasi petugas.",
                tone = BadgeTone.Info,
                icon = Icons.Outlined.Info
            )
            else -> Unit
        }

        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            ActButton(
                label = "Detail",
                onClick = onOpenDetail,
                style = ActButtonStyle.Text,
                small = true
            )
            when (state) {
                LoanState.Overdue -> {
                    ActButton(
                        label = "Perpanjang",
                        onClick = {},
                        style = ActButtonStyle.Disabled,
                        small = true,
                        modifier = Modifier.weight(1f)
                    )
                    if (runningFine > 0) {
                        ActButton(
                            label = "Bayar Denda",
                            onClick = onPayFine,
                            style = ActButtonStyle.Secondary,
                            small = true,
                            modifier = Modifier.weight(1f)
                        )
                    }
                    ActButton(
                        label = "Kembalikan",
                        onClick = onReturn,
                        style = ActButtonStyle.Primary,
                        small = true,
                        modifier = Modifier.weight(1f)
                    )
                }
                LoanState.WaitingReturn, LoanState.Pending -> {
                    ActButton(
                        label = "Lihat Status Pemeriksaan",
                        onClick = onOpenDetail,
                        style = ActButtonStyle.Secondary,
                        small = true,
                        modifier = Modifier.weight(1f)
                    )
                }
                else -> {
                    val canExtend = borrowing.canExtend && state != LoanState.ExtensionPending
                    ActButton(
                        label = if (state == LoanState.ExtensionPending) "Perpanjangan Diproses" else "Perpanjang",
                        onClick = onExtend,
                        style = if (canExtend) ActButtonStyle.Secondary else ActButtonStyle.Disabled,
                        small = true,
                        enabled = canExtend,
                        modifier = Modifier.weight(1f)
                    )
                    ActButton(
                        label = "Kembalikan",
                        onClick = onReturn,
                        style = ActButtonStyle.Primary,
                        small = true,
                        modifier = Modifier.weight(1f)
                    )
                }
            }
        }
    }
}

private fun remainingTone(state: LoanState): Color = when (state) {
    LoanState.Overdue -> ActColors.RedText
    LoanState.DueSoon, LoanState.WaitingReturn, LoanState.ExtensionPending -> ActColors.AmberText
    LoanState.Pending -> ActColors.BlueText
    else -> ActColors.GreenDeep
}

// ====================================================================================
// BARIS RIWAYAT (.hr)
// ====================================================================================

@Composable
fun HistoryRow(
    borrowing: BorrowingResponse,
    coverUrl: String?,
    fine: FineCaseResponse?,
    onOpen: () -> Unit
) {
    val book = borrowing.book
    val lateDays = ActFormat.daysBetween(borrowing.dueDate, borrowing.returnDate)

    Column(Modifier.fillMaxWidth().background(ActColors.White).clickable(onClick = onOpen)) {
        Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
        Row(
            Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 14.dp),
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            ActCover(
                title = book?.title ?: "Buku",
                author = book?.author,
                coverUrl = coverUrl,
                seed = borrowing.bookId,
                width = CoverWidth.Row
            )
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    ActBadge("Selesai", BadgeTone.Ok)
                    if (lateDays > 0) ActBadge("Terlambat $lateDays hari", BadgeTone.Error)
                    if (borrowing.fine > 0) {
                        val paid = fine == null || fine.status == "paid"
                        ActBadge(
                            if (paid) "Denda lunas" else "Denda belum dibayar",
                            if (paid) BadgeTone.Ok else BadgeTone.Warn
                        )
                    }
                }
                Text(
                    text = book?.title ?: "Buku",
                    style = ActText.BookTitle,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                if (!book?.author.isNullOrBlank()) {
                    Text(
                        text = book.author.orEmpty(),
                        style = ActText.BookAuthor,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
                borrowing.copyIdLabel()?.let { Text(it, style = ActText.CopyId) }
                Spacer(Modifier.height(2.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(24.dp)) {
                    Column {
                        Text("Dipinjam", style = ActText.Label)
                        Spacer(Modifier.height(2.dp))
                        Text(
                            ActFormat.date(borrowing.borrowDate),
                            style = ActText.Small.copy(fontWeight = FontWeight.Bold, color = ActColors.Title)
                        )
                    }
                    Column {
                        Text("Dikembalikan", style = ActText.Label)
                        Spacer(Modifier.height(2.dp))
                        Text(
                            ActFormat.date(borrowing.returnDate),
                            style = ActText.Small.copy(fontWeight = FontWeight.Bold, color = ActColors.Title)
                        )
                    }
                }
            }
            Icon(
                Icons.AutoMirrored.Filled.KeyboardArrowRight,
                contentDescription = null,
                tint = ActColors.Chevron,
                modifier = Modifier.align(Alignment.CenterVertically).size(20.dp)
            )
        }
    }
}

// ====================================================================================
// KARTU DENDA (.bc)
// ====================================================================================

@Composable
fun FineCard(
    fine: FineCaseResponse,
    coverUrl: String?,
    borrowing: BorrowingResponse?,
    onOpenDetail: () -> Unit,
    onPay: () -> Unit
) {
    val map = if (borrowing != null) mapOf(borrowing.id to borrowing) else emptyMap()
    val stillRunning = fine.borrowingRunning(map)
    val (label, tone) = fine.displayTone(stillRunning)
    val title = fine.bookTitle()
    val author = borrowing?.book?.author
    val daysLate = fine.daysLate(map)
    val rate = fine.lateRatePerDay(daysLate)
    val isPaid = fine.status == "paid"

    Column(
        Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .background(ActColors.White)
            .border(1.dp, ActColors.Line, RoundedCornerShape(8.dp))
            .padding(12.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Row(
            Modifier.fillMaxWidth().clickable(onClick = onOpenDetail),
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            ActCover(
                title = title,
                author = author,
                coverUrl = coverUrl,
                seed = fine.id,
                width = CoverWidth.Row
            )
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                ActBadge(label, tone)
                Text(title, style = ActText.BookTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(
                    text = buildString {
                        append(fine.code)
                        if (stillRunning) append(" · belum dikonfirmasi staf")
                        else if (borrowing?.returnDate != null) {
                            append(" · dikembalikan ")
                            append(ActFormat.date(borrowing.returnDate))
                        }
                    },
                    style = ActText.CopyId,
                    maxLines = 2
                )
            }
        }

        Row(Modifier.fillMaxWidth()) {
            Column(Modifier.weight(1f)) {
                Text("Jatuh tempo", style = ActText.Label)
                Spacer(Modifier.height(2.dp))
                Text(
                    ActFormat.date(borrowing?.dueDate),
                    style = ActText.Small.copy(fontWeight = FontWeight.Bold, color = ActColors.Title)
                )
            }
            Column(Modifier.weight(1f)) {
                Text("Terlambat", style = ActText.Label)
                Spacer(Modifier.height(2.dp))
                Text(
                    if (daysLate > 0) "$daysLate hari" else "—",
                    style = ActText.Small.copy(fontWeight = FontWeight.Bold, color = ActColors.Title)
                )
            }
            Column(Modifier.weight(1f)) {
                Text(if (isPaid) "Total denda" else "Tarif", style = ActText.Label)
                Spacer(Modifier.height(2.dp))
                Text(
                    when {
                        isPaid -> ActFormat.rupiah(fine.subtotalAmount)
                        rate > 0 -> "${ActFormat.rupiah(rate)}/hari"
                        else -> "—"
                    },
                    style = ActText.Small.copy(fontWeight = FontWeight.Bold, color = ActColors.Title)
                )
            }
        }

        Column {
            Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
            ActKeyValueRow(
                label = if (stillRunning) "Total denda saat ini" else "Total denda",
                value = ActFormat.rupiah(fine.subtotalAmount)
            )
            ActKeyValueRow(label = "Sudah dibayar", value = ActFormat.rupiah(fine.paidAmount))
            ActKeyValueRow(
                label = "Sisa kewajiban",
                value = ActFormat.rupiah(fine.outstandingAmount),
                big = true,
                showDivider = fine.dueAt.isNullOrBlank()
            )
            // Tenggat pelunasan dari fine_due_days. Tanpa baris ini anggota tidak
            // tahu ada batas waktu pelunasan sampai peminjaman berikutnya ditolak.
            if (!fine.dueAt.isNullOrBlank()) {
                ActKeyValueRow(
                    label = "Tenggat pelunasan",
                    value = ActFormat.date(fine.dueAt),
                    showDivider = false
                )
            }
        }

        if (!isPaid) {
            Text(
                text = if (stillRunning) "Masih dapat bertambah sampai pengembalian dikonfirmasi staf."
                else "Buku sudah dikembalikan. Jumlah denda sudah final.",
                style = ActText.Extra
            )
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                ActButton(
                    label = "Rincian",
                    onClick = onOpenDetail,
                    style = ActButtonStyle.Secondary,
                    small = true
                )
                ActButton(
                    label = "Bayar Denda ${ActFormat.rupiah(fine.outstandingAmount)}",
                    onClick = onPay,
                    style = ActButtonStyle.Primary,
                    modifier = Modifier.weight(1f)
                )
            }
        }
    }
}

// ====================================================================================
// HERO DENDA (.hero)
// ====================================================================================

@Composable
fun FineHero(totalOutstanding: Int, running: Int, paid: Int) {
    Column(
        Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .background(ActColors.GreenDeep)
            .padding(16.dp)
    ) {
        Text("Total denda belum dibayar", style = ActText.Label.copy(color = Color(0xFFB9D2C1)))
        Spacer(Modifier.height(4.dp))
        Text(ActFormat.rupiah(totalOutstanding), style = ActText.HeroNumber)
        Spacer(Modifier.height(14.dp))
        Box(Modifier.fillMaxWidth().height(1.dp).background(Color.White.copy(alpha = 0.2f)))
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Column(Modifier.weight(1f)) {
                Text(
                    ActFormat.rupiah(running),
                    fontSize = 16.sp,
                    lineHeight = 20.sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = Color.White
                )
                Text(
                    "Denda berjalan",
                    style = ActText.Extra.copy(color = Color(0xFFB9D2C1), fontWeight = FontWeight.SemiBold)
                )
            }
            Column(Modifier.weight(1f)) {
                Text(
                    ActFormat.rupiah(paid),
                    fontSize = 16.sp,
                    lineHeight = 20.sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = Color.White
                )
                Text(
                    "Sudah dibayar",
                    style = ActText.Extra.copy(color = Color(0xFFB9D2C1), fontWeight = FontWeight.SemiBold)
                )
            }
        }
    }
}

// ====================================================================================
// BARIS RIWAYAT PEMBAYARAN
// ====================================================================================

@Composable
fun PaymentRow(transaction: FineTransactionResponse, fineCode: String) {
    Row(
        Modifier.fillMaxWidth().padding(vertical = 12.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Box(
            Modifier.size(40.dp).clip(RoundedCornerShape(8.dp)).background(ActColors.GreenTint),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Outlined.CheckCircle,
                contentDescription = null,
                tint = ActColors.Green,
                modifier = Modifier.size(20.dp)
            )
        }
        Column(Modifier.weight(1f)) {
            Text(
                ActFormat.rupiah(if (transaction.paidAmount > 0) transaction.paidAmount else transaction.requestedAmount),
                style = ActText.Small.copy(fontWeight = FontWeight.ExtraBold, color = ActColors.Title)
            )
            // Metode asli, bukan "MANUAL": pembayaran tunai di meja harus terbaca
            // sebagai Tunai, bukan sekadar "manual" hasil method API.
            Text(
                "$fineCode · ${transaction.methodLabel()}",
                style = ActText.Extra
            )
            transaction.processedByUser?.name?.takeIf { it.isNotBlank() }?.let { staffName ->
                Text("Diproses: $staffName", style = ActText.Extra)
            }
            Text(
                ActFormat.dateTime(transaction.paidAt ?: transaction.createdAt),
                style = ActText.Extra
            )
        }
        ActBadge(
            text = when (transaction.status) {
                "paid" -> "Berhasil"
                "pending" -> "Menunggu"
                "failed" -> "Gagal"
                "expired" -> "Kedaluwarsa"
                "cancelled" -> "Dibatalkan"
                else -> transaction.status
            },
            tone = when (transaction.status) {
                "paid" -> BadgeTone.Ok
                "pending" -> BadgeTone.Info
                "failed" -> BadgeTone.Error
                else -> BadgeTone.Neutral
            }
        )
    }
}
