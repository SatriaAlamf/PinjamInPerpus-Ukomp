package com.pinjaminperpus.mobile_android.ui.screens.activity

import com.pinjaminperpus.mobile_android.data.remote.response.BorrowingResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ExtensionResponse
import com.pinjaminperpus.mobile_android.data.remote.response.FineCaseResponse
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActFormat
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActColors
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.BadgeTone
import androidx.compose.ui.graphics.Color

/**
 * Turunan status untuk layar Aktivitas.
 *
 * Semua nilai dihitung dari field backend yang benar-benar ada
 * (`status`, `due_date`, `borrow_date`, `days_remaining`, `is_overdue`,
 * `extension_requests`, `copy_code`, `calculated_fine`). Tidak ada
 * field baru yang diciptakan.
 */
enum class LoanState(val label: String, val tone: BadgeTone) {
    Overdue("Terlambat", BadgeTone.Error),
    WaitingReturn("Menunggu Pemeriksaan", BadgeTone.Info),
    ExtensionPending("Perpanjangan Diproses", BadgeTone.Violet),
    DueSoon("Segera Jatuh Tempo", BadgeTone.Warn),
    Active("Dipinjam", BadgeTone.Ok),
    Pending("Menunggu Konfirmasi", BadgeTone.Info),
    Cancelled("Dibatalkan", BadgeTone.Neutral),
    Returned("Selesai", BadgeTone.Ok)
}

/** Request perpanjangan yang masih menunggu keputusan staf. */
fun BorrowingResponse.pendingExtension(): ExtensionResponse? =
    (extensionRequests as List<ExtensionResponse>?)?.firstOrNull { it.status == "pending" }

/** Jumlah perpanjangan yang sudah disetujui. */
fun BorrowingResponse.approvedExtensionCount(): Int =
    (extensionRequests as List<ExtensionResponse>?)?.count { it.status == "approved" } ?: 0

fun BorrowingResponse.loanState(): LoanState = when {
    status == "returned" -> LoanState.Returned
    status == "cancelled" -> LoanState.Cancelled
    status == "pending" -> LoanState.Pending
    isOverdue || status == "overdue" -> LoanState.Overdue
    status == "waiting_return" -> LoanState.WaitingReturn
    pendingExtension() != null -> LoanState.ExtensionPending
    daysRemaining in 0..3 -> LoanState.DueSoon
    else -> LoanState.Active
}

/** Warna batang progress & teks sisa waktu menurut status (.bar i / .rem). */
fun LoanState.progressColor(): Color = when (this) {
    LoanState.Overdue -> ActColors.Red
    LoanState.WaitingReturn, LoanState.ExtensionPending, LoanState.DueSoon -> ActColors.Amber
    LoanState.Active, LoanState.Returned -> ActColors.Green
    LoanState.Pending -> ActColors.Blue
    LoanState.Cancelled -> ActColors.NeutralText
}

/** Total masa pinjam dalam hari (dari tanggal pinjam ke batas kembali). */
fun BorrowingResponse.loanDurationDays(): Int {
    val span = ActFormat.daysBetween(borrowDate, dueDate)
    return if (span > 0) span else 14
}

/** Hari berjalan sejak tanggal pinjam. */
fun BorrowingResponse.elapsedDays(): Int {
    val elapsed = ActFormat.daysBetween(borrowDate, ActFormat.nowIsoDate())
    return elapsed.coerceAtLeast(0)
}

/** Persentase bar masa pinjam (0f..1f) — memakai hari berjalan, sama seperti prototipe. */
fun BorrowingResponse.progressFraction(): Float {
    if (loanState() == LoanState.Overdue) return 1f
    val total = loanDurationDays().toFloat()
    if (total <= 0f) return 0f
    return (((elapsedDays() + 1).coerceAtLeast(1)) / total).coerceIn(0f, 1f)
}

/** Teks sisa waktu ("Sisa 9 hari" / "Terlambat 4 hari"). */
fun BorrowingResponse.remainingLabel(): String {
    val state = loanState()
    if (state == LoanState.Overdue) {
        val late = ActFormat.daysFromToday(dueDate) * -1
        return "Terlambat ${late.coerceAtLeast(1)} hari"
    }
    val left = daysRemaining.takeIf { it > 0 } ?: ActFormat.daysFromToday(dueDate)
    return when {
        left <= 0 -> "Batas kembali hari ini"
        left == 1 -> "Sisa 1 hari"
        state == LoanState.DueSoon -> "Sisa $left hari · batas makin dekat"
        else -> "Sisa $left hari"
    }
}

/** Baris keterangan masa pinjam ("Hari ke-5 dari 14"). */
fun BorrowingResponse.dayCounterLabel(): String {
    val total = loanDurationDays()
    if (loanState() == LoanState.Overdue) return "Masa pinjam $total hari"
    val day = (elapsedDays() + 1).coerceIn(1, total)
    return "Hari ke-$day dari $total"
}

/** "ID EKS-ATH-0231" dari `copy_code`; kosong bila backend tidak mengirimkannya. */
fun BorrowingResponse.copyIdLabel(): String? =
    copyCode?.takeIf { it.isNotBlank() }?.let { "ID $it" }

/** Denda berjalan (masih menunggu konfirmasi staf). */
fun BorrowingResponse.runningFine(): Int =
    if (loanState() == LoanState.Overdue) {
        if (calculatedFine > 0) calculatedFine else ActFormat.daysFromToday(dueDate) * -1 * fineRatePerDay(this)
    } else 0

/** Tarif denda per hari diturunkan dari denda dan jumlah hari terlambat. */
fun fineRatePerDay(borrowing: BorrowingResponse): Int {
    val late = ActFormat.daysFromToday(borrowing.dueDate) * -1
    if (late <= 0 || borrowing.calculatedFine <= 0) return 0
    return borrowing.calculatedFine / late
}

// ==================== DENDA ====================

/** Status tampilan tagihan denda (gabungan status gateway + status peminjaman). */
fun FineCaseResponse.displayTone(borrowingStillRunning: Boolean): Pair<String, BadgeTone> = when {
    status == "paid" -> "Lunas" to BadgeTone.Ok
    status == "partially_paid" -> "Dibayar Sebagian" to BadgeTone.Warn
    status == "pending" -> "Menunggu Pembayaran" to BadgeTone.Info
    status == "cancelled" -> "Dibatalkan" to BadgeTone.Neutral
    status == "expired" -> "Kedaluwarsa" to BadgeTone.Neutral
    borrowingStillRunning -> "Denda Berjalan" to BadgeTone.Error
    else -> "Belum Dibayar" to BadgeTone.Warn
}

/** Jumlah hari terlambat untuk satu tagihan (dari transaksi peminjaman terkait). */
fun FineCaseResponse.daysLate(borrowingsById: Map<Int, BorrowingResponse>): Int {
    val borrowing = borrowingId?.let { borrowingsById[it] } ?: return 0
    // Bila buku sudah dikembalikan, keterlambatan dihitung sampai tanggal kembali,
    // bukan sampai hari ini — denda berhenti saat buku diterima.
    val late = ActFormat.daysBetween(borrowing.dueDate, borrowing.returnDate)
    if (late > 0) return late
    val running = ActFormat.daysFromToday(borrowing.dueDate) * -1
    return if (running > 0) running else 0
}

/**
 * Tarif denda per hari. Diambil dari rincian tagihan terlambat (nominal ÷ jumlah hari),
 * karena backend menghitung denda per tagihan, bukan per peminjaman.
 */
fun FineCaseResponse.lateRatePerDay(daysLate: Int): Int {
    if (daysLate <= 0) return 0
    val lateAmount = charges.filter { it.type == "late" }.sumOf { it.amount }
    if (lateAmount <= 0) return 0
    return lateAmount / daysLate
}

/** Peminjaman terkait masih aktif/terlambat (denda masih berjalan). */
fun FineCaseResponse.borrowingRunning(borrowingsById: Map<Int, BorrowingResponse>): Boolean {
    val borrowing = borrowingId?.let { borrowingsById[it] } ?: return false
    return borrowing.status in listOf("active", "overdue", "waiting_return")
}

fun FineCaseResponse.bookTitle(): String = borrowing?.book?.title ?: "Tagihan denda"
