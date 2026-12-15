package com.pinjaminperpus.mobile_android.ui.screens.activity

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.response.BorrowingResponse
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActAlert
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActButton
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActButtonStyle
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActColors
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActCover
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActFormat
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActKeyValueRow
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActText
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.BadgeTone
import com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.CoverWidth

/**
 * Kerangka sheet sesuai prototype (.ov / .sht / .hnd).
 */
@Composable
fun ActSheet(
    visible: Boolean,
    onDismiss: () -> Unit,
    title: String,
    content: @Composable ColumnScope.() -> Unit
) {
    Box(Modifier.fillMaxSize()) {
        AnimatedVisibility(
            visible = visible,
            enter = fadeIn(tween(220)),
            exit = fadeOut(tween(220))
        ) {
            Box(
                Modifier
                    .fillMaxSize()
                    .background(ActColors.Scrim)
                    .clickable(onClick = onDismiss)
            )
        }
        AnimatedVisibility(
            visible = visible,
            modifier = Modifier.align(Alignment.BottomCenter),
            enter = slideInVertically(tween(300)) { it },
            exit = slideOutVertically(tween(240)) { it }
        ) {
            Column(
                Modifier
                    .fillMaxWidth()
                    .heightIn(max = 700.dp)
                    .clip(RoundedCornerShape(topStart = 12.dp, topEnd = 12.dp))
                    .background(ActColors.White)
                    .navigationBarsPadding()
                    .padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 24.dp)
            ) {
                Box(Modifier.fillMaxWidth().padding(bottom = 14.dp), contentAlignment = Alignment.Center) {
                    Box(
                        Modifier
                            .size(width = 36.dp, height = 4.dp)
                            .clip(RoundedCornerShape(2.dp))
                            .background(ActColors.Line2)
                    )
                }
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(title, style = ActText.SubSection, modifier = Modifier.weight(1f))
                    Box(
                        Modifier
                            .size(40.dp)
                            .clip(CircleShape)
                            .clickable(onClick = onDismiss),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(
                            Icons.Outlined.Close,
                            contentDescription = "Tutup",
                            tint = ActColors.Text,
                            modifier = Modifier.size(20.dp)
                        )
                    }
                }
                Spacer(Modifier.height(8.dp))
                Column(
                    Modifier
                        .fillMaxWidth()
                        .weight(1f, fill = false)
                        .verticalScroll(rememberScrollState()),
                    content = content
                )
            }
        }
    }
}

// ====================================================================================
// SHEET PERPANJANGAN
// ====================================================================================

@Composable
fun ExtensionSheet(
    visible: Boolean,
    borrowing: BorrowingResponse?,
    coverUrl: String?,
    reason: String,
    onReasonChange: (String) -> Unit,
    busy: Boolean,
    error: String?,
    onDismiss: () -> Unit,
    onSubmit: () -> Unit
) {
    if (borrowing == null) return
    val durationDays = 7
    val maxExtensions = 2
    val used = borrowing.approvedExtensionCount()
    val newDueDate = ActFormat.addDays(borrowing.dueDate, durationDays)

    ActSheet(visible = visible, onDismiss = onDismiss, title = "Ajukan Perpanjangan") {
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            ActCover(
                title = borrowing.book?.title ?: "Buku",
                author = borrowing.book?.author,
                coverUrl = coverUrl,
                seed = borrowing.bookId,
                width = CoverWidth.Row
            )
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                ActBadgeMini("Segera Jatuh Tempo", BadgeTone.Warn)
                Text(
                    borrowing.book?.title ?: "Buku",
                    style = ActText.BookTitle,
                    maxLines = 2
                )
                Text(borrowing.book?.author.orEmpty(), style = ActText.BookAuthor)
                borrowing.copyIdLabel()?.let { Text(it, style = ActText.CopyId) }
            }
        }

        Spacer(Modifier.height(16.dp))
        Text("Kelayakan perpanjangan", style = ActText.SubSection)
        Spacer(Modifier.height(8.dp))
        Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
            EligibilityLine("Belum melewati batas pengembalian.")
            EligibilityLine("Tidak ada denda yang belum dibayar untuk buku ini.")
            EligibilityLine("Perpanjangan terpakai $used dari maks. $maxExtensions kali.")
        }

        Spacer(Modifier.height(14.dp))
        Row(
            Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Column(
                Modifier
                    .weight(1f)
                    .clip(RoundedCornerShape(8.dp))
                    .background(ActColors.Bg)
                    .border(1.dp, ActColors.Line, RoundedCornerShape(8.dp))
                    .padding(12.dp)
            ) {
                Text("Saat ini", style = ActText.Label)
                Spacer(Modifier.height(2.dp))
                Text(
                    ActFormat.date(borrowing.dueDate),
                    fontSize = 15.sp, lineHeight = 20.sp,
                    fontWeight = FontWeight.ExtraBold, color = ActColors.Title
                )
            }
            Column(
                Modifier
                    .weight(1f)
                    .clip(RoundedCornerShape(8.dp))
                    .background(ActColors.GreenTint)
                    .border(1.dp, Color(0xFFBFD6C5), RoundedCornerShape(8.dp))
                    .padding(12.dp)
            ) {
                Text("Perkiraan baru", style = ActText.Label)
                Spacer(Modifier.height(2.dp))
                Text(
                    ActFormat.date(newDueDate),
                    fontSize = 15.sp, lineHeight = 20.sp,
                    fontWeight = FontWeight.ExtraBold, color = ActColors.Title
                )
            }
        }

        Spacer(Modifier.height(12.dp))
        ActKeyValueRow(label = "Durasi tambahan", value = "+$durationDays hari")
        ActKeyValueRow(
            label = "Perpanjangan ini",
            value = "ke-${(used + 1).coerceAtMost(maxExtensions)} dari maks. $maxExtensions",
            showDivider = false
        )

        Spacer(Modifier.height(10.dp))
        ActAlert(
            text = "Batas pengembalian belum berubah sampai permohonan disetujui.",
            tone = BadgeTone.Info,
            icon = Icons.Outlined.Info
        )

        Spacer(Modifier.height(14.dp))
        Text("Alasan perpanjangan", style = ActText.Small.copy(fontWeight = FontWeight.Bold, color = ActColors.Title))
        Spacer(Modifier.height(6.dp))
        Box(
            Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(8.dp))
                .background(ActColors.White)
                .border(
                    1.dp,
                    if (error != null) ActColors.Red else ActColors.Line2,
                    RoundedCornerShape(8.dp)
                )
                .padding(12.dp)
        ) {
            if (reason.isEmpty()) {
                Text("Tulis alasan singkat…", fontSize = 14.sp, color = ActColors.Muted)
            }
            BasicTextField(
                value = reason,
                onValueChange = { if (it.length <= 200) onReasonChange(it) },
                textStyle = ActText.Small.copy(color = ActColors.Text, fontSize = 14.sp),
                cursorBrush = SolidColor(ActColors.Green),
                minLines = 3,
                maxLines = 5,
                modifier = Modifier.fillMaxWidth()
            )
        }
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
            Text("${reason.length} / 200", style = ActText.Extra)
        }
        Text(
            "Alasan wajib diisi — permohonan tanpa alasan akan ditolak server.",
            style = ActText.Extra.copy(color = ActColors.Muted)
        )

        if (error != null) {
            Spacer(Modifier.height(8.dp))
            Text(error, style = ActText.Small.copy(color = ActColors.RedText, fontWeight = FontWeight.SemiBold))
        }

        Spacer(Modifier.height(14.dp))
        ActButton(
            label = "Ajukan Perpanjangan",
            onClick = onSubmit,
            style = if (reason.trim().isEmpty() || busy) ActButtonStyle.Disabled else ActButtonStyle.Primary,
            enabled = reason.trim().isNotEmpty() && !busy,
            loading = busy,
            modifier = Modifier.fillMaxWidth()
        )
    }
}

@Composable
private fun ActBadgeMini(text: String, tone: BadgeTone) {
    com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActBadge(text, tone)
}

@Composable
private fun EligibilityLine(text: String) {
    Row(
        Modifier.fillMaxWidth().padding(vertical = 4.dp),
        horizontalArrangement = Arrangement.spacedBy(10.dp),
        verticalAlignment = Alignment.Top
    ) {
        Box(
            Modifier.size(20.dp).clip(CircleShape).background(ActColors.GreenTint),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Outlined.Check,
                contentDescription = null,
                tint = ActColors.Green,
                modifier = Modifier.size(12.dp)
            )
        }
        Text(text, style = ActText.Small.copy(color = ActColors.Text))
    }
}

// ====================================================================================
// SHEET PENGEMBALIAN
// ====================================================================================

@Composable
fun ReturnSheet(
    visible: Boolean,
    borrowing: BorrowingResponse?,
    coverUrl: String?,
    busy: Boolean,
    error: String?,
    onDismiss: () -> Unit,
    onConfirm: () -> Unit
) {
    if (borrowing == null) return
    val state = borrowing.loanState()
    val runningFine = borrowing.runningFine()

    ActSheet(visible = visible, onDismiss = onDismiss, title = "Ajukan Pengembalian") {
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            ActCover(
                title = borrowing.book?.title ?: "Buku",
                author = borrowing.book?.author,
                coverUrl = coverUrl,
                seed = borrowing.bookId,
                width = CoverWidth.Row
            )
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme.ActBadge(state.label, state.tone)
                Text(borrowing.book?.title ?: "Buku", style = ActText.BookTitle, maxLines = 2)
                Text(borrowing.book?.author.orEmpty(), style = ActText.BookAuthor)
                borrowing.copyIdLabel()?.let { Text(it, style = ActText.CopyId) }
            }
        }

        Spacer(Modifier.height(16.dp))
        ActKeyValueRow(label = "Batas pengembalian", value = ActFormat.date(borrowing.dueDate))
        ActKeyValueRow(
            label = "Sisa waktu",
            value = borrowing.remainingLabel()
        )

        if (runningFine > 0) {
            Spacer(Modifier.height(8.dp))
            ActAlert(
                text = "Denda berjalan ${ActFormat.rupiah(runningFine)} tetap bertambah sampai staf " +
                    "mengonfirmasi pengembalian.",
                tone = BadgeTone.Error,
                icon = Icons.Outlined.WarningAmber
            )
        }

        Spacer(Modifier.height(12.dp))
        ActAlert(
            text = "Setelah diajukan, bawa buku fisik ke perpustakaan. Buku baru dianggap kembali " +
                "setelah petugas memeriksa dan mengonfirmasi.",
            tone = BadgeTone.Info,
            icon = Icons.Outlined.Info
        )

        if (error != null) {
            Spacer(Modifier.height(8.dp))
            Text(error, style = ActText.Small.copy(color = ActColors.RedText, fontWeight = FontWeight.SemiBold))
        }

        Spacer(Modifier.height(16.dp))
        ActButton(
            label = "Ajukan Pengembalian",
            onClick = onConfirm,
            style = if (busy) ActButtonStyle.Disabled else ActButtonStyle.Primary,
            enabled = !busy,
            loading = busy,
            modifier = Modifier.fillMaxWidth()
        )
        Spacer(Modifier.height(4.dp))
        TextButtonLike("Batal", onDismiss)
    }
}

@Composable
private fun TextButtonLike(label: String, onClick: () -> Unit) {
    Box(
        Modifier
            .fillMaxWidth()
            .height(44.dp)
            .clip(RoundedCornerShape(8.dp))
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        Text(label, style = ActText.Button.copy(color = ActColors.Muted))
    }
}

// ====================================================================================
// SHEET FILTER (tab Riwayat)
// ====================================================================================

data class HistoryFilter(
    val status: String? = null,     // null = semua, "late", "fine_unpaid", "fine_paid"
    val rangeDays: Int? = null,     // null = semua waktu
    val newestFirst: Boolean = true
)

@Composable
fun FilterSheet(
    visible: Boolean,
    filter: HistoryFilter,
    onFilterChange: (HistoryFilter) -> Unit,
    onDismiss: () -> Unit
) {
    val statuses = listOf(
        null to "Semua status",
        "late" to "Pernah terlambat",
        "fine_unpaid" to "Denda belum dibayar",
        "fine_paid" to "Denda sudah dibayar"
    )
    val ranges = listOf(
        null to "Semua waktu",
        30 to "30 hari terakhir",
        90 to "3 bulan terakhir",
        180 to "6 bulan terakhir",
        365 to "1 tahun terakhir"
    )

    ActSheet(visible = visible, onDismiss = onDismiss, title = "Filter Riwayat") {
        Text("Status", style = ActText.Label)
        Spacer(Modifier.height(4.dp))
        statuses.forEach { (value, label) ->
            FilterOption(
                label = label,
                selected = filter.status == value,
                onClick = { onFilterChange(filter.copy(status = value)) }
            )
        }

        Spacer(Modifier.height(12.dp))
        Text("Rentang tanggal", style = ActText.Label)
        Spacer(Modifier.height(4.dp))
        ranges.forEach { (value, label) ->
            FilterOption(
                label = label,
                selected = filter.rangeDays == value,
                onClick = { onFilterChange(filter.copy(rangeDays = value)) }
            )
        }

        Spacer(Modifier.height(12.dp))
        Text("Urutkan", style = ActText.Label)
        Spacer(Modifier.height(4.dp))
        FilterOption(
            label = "Terbaru dulu",
            selected = filter.newestFirst,
            onClick = { onFilterChange(filter.copy(newestFirst = true)) }
        )
        FilterOption(
            label = "Terlama dulu",
            selected = !filter.newestFirst,
            onClick = { onFilterChange(filter.copy(newestFirst = false)) }
        )

        Spacer(Modifier.height(16.dp))
        ActButton(
            label = "Terapkan",
            onClick = onDismiss,
            style = ActButtonStyle.Primary,
            modifier = Modifier.fillMaxWidth()
        )
    }
}

@Composable
private fun FilterOption(label: String, selected: Boolean, onClick: () -> Unit) {
    Row(
        Modifier
            .fillMaxWidth()
            .heightIn(min = 48.dp)
            .clickable(onClick = onClick),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        Box(
            Modifier
                .size(20.dp)
                .border(2.dp, if (selected) ActColors.Green else Color(0xFF9AA09B), CircleShape),
            contentAlignment = Alignment.Center
        ) {
            if (selected) {
                Box(Modifier.size(10.dp).background(ActColors.Green, CircleShape))
            }
        }
        Text(
            text = label,
            fontSize = 15.sp,
            fontWeight = FontWeight.SemiBold,
            color = ActColors.Text,
            textAlign = TextAlign.Start
        )
    }
}
