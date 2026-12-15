package com.pinjaminperpus.mobile_android.ui.screens.detail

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
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.ContentCopy
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.FavoriteBorder
import androidx.compose.material.icons.outlined.Flag
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.LocationOn
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Share
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.response.BookCommentResponse
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReportReasonResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialProfileResponse
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.*

@Composable
fun DetailSheetHost(
    visible: Boolean,
    sheet: DetailSheet,
    onClose: () -> Unit,
    book: BookResponse?,
    coverUrl: String?,
    access: DetailAccess,
    onLogin: () -> Unit,
    onMembership: () -> Unit,
    racksAvailable: Int,
    racksTotal: Int,
    copiesAvailability: com.pinjaminperpus.mobile_android.data.remote.response.CopyAvailability? = null,
    myRating: Double,
    draftRating: Double,
    deleteConfirm: Boolean,
    ratingBusy: Boolean,
    ratingError: String?,
    onDraftChange: (Double) -> Unit,
    onSaveRating: () -> Unit,
    onAskDeleteRating: () -> Unit,
    onCancelDeleteRating: () -> Unit,
    onDeleteRating: () -> Unit,
    collectionStatus: String?,
    collectionFavorite: Boolean,
    collectionBusy: Boolean,
    onPickStatus: (String) -> Unit,
    onToggleFavorite: () -> Unit,
    onRemoveCollection: () -> Unit,
    shareSlug: String,
    onCopied: () -> Unit,
    onShareApps: () -> Unit,
    onReportBook: () -> Unit,
    targetComment: BookCommentResponse?,
    reportReasons: List<ReportReasonResponse>,
    reportReasonCode: String?,
    reporting: Boolean,
    onPickReportReason: (String) -> Unit,
    onSendReport: () -> Unit,
    onMenuEdit: () -> Unit,
    onMenuDelete: () -> Unit,
    onMenuReport: () -> Unit,
    profilePeek: SocialProfileResponse?,
    profilePeekLoading: Boolean,
    onOpenReaderProfile: () -> Unit
) {
    Box(Modifier.fillMaxSize()) {
        AnimatedVisibility(
            visible = visible,
            enter = fadeIn(tween(280)),
            exit = fadeOut(tween(280))
        ) {
            Box(
                Modifier
                    .fillMaxSize()
                    .background(DetailColors.Scrim)
                    .clickable(onClick = onClose)
            )
        }

        AnimatedVisibility(
            visible = visible,
            modifier = Modifier.align(Alignment.BottomCenter),
            enter = slideInVertically(tween(320)) { it },
            exit = slideOutVertically(tween(280)) { it }
        ) {
            Column(
                Modifier
                    .fillMaxWidth()
                    .heightIn(max = 700.dp)
                    .clip(RoundedCornerShape(topStart = 18.dp, topEnd = 18.dp))
                    .background(DetailColors.Paper)
                    .navigationBarsPadding()
            ) {
                // Drag handle
                Box(Modifier.fillMaxWidth().padding(top = 10.dp), contentAlignment = Alignment.Center) {
                    Box(
                        Modifier
                            .size(width = 36.dp, height = 4.dp)
                            .clip(RoundedCornerShape(2.dp))
                            .background(DetailColors.Control)
                    )
                }

                Column(
                    Modifier
                        .fillMaxWidth()
                        .weight(1f, fill = false)
                        .verticalScroll(rememberScrollState())
                        .padding(start = 20.dp, end = 20.dp, top = 4.dp, bottom = 22.dp)
                ) {
                    when (sheet) {
                        DetailSheet.Availability -> AvailabilitySheet(
                            book = book,
                            available = racksAvailable,
                            total = racksTotal,
                            availability = copiesAvailability,
                            onClose = onClose
                        )
                        DetailSheet.Rating -> RatingSheet(
                            book = book,
                            myRating = myRating,
                            draft = draftRating,
                            deleteConfirm = deleteConfirm,
                            busy = ratingBusy,
                            error = ratingError,
                            onDraftChange = onDraftChange,
                            onSave = onSaveRating,
                            onAskDelete = onAskDeleteRating,
                            onCancelDelete = onCancelDeleteRating,
                            onDelete = onDeleteRating,
                            onClose = onClose
                        )
                        DetailSheet.Collection -> CollectionSheet(
                            status = collectionStatus,
                            favorite = collectionFavorite,
                            busy = collectionBusy,
                            onPickStatus = onPickStatus,
                            onToggleFavorite = onToggleFavorite,
                            onRemove = onRemoveCollection,
                            onClose = onClose
                        )
                        DetailSheet.Login -> LoginSheet(
                            access = access,
                            onLogin = onLogin,
                            onMembership = onMembership,
                            onClose = onClose
                        )
                        DetailSheet.Share -> ShareSheet(
                            slug = shareSlug,
                            onCopied = onCopied,
                            onShareApps = onShareApps,
                            onClose = onClose
                        )
                        DetailSheet.More -> MoreSheet(
                            onShare = onShareApps,
                            onCopied = onCopied,
                            onReportBook = onReportBook
                        )
                        DetailSheet.CommentMenu -> CommentMenuSheet(
                            comment = targetComment,
                            onEdit = onMenuEdit,
                            onDelete = onMenuDelete,
                            onReport = onMenuReport
                        )
                        DetailSheet.Report -> ReportSheet(
                            reasons = reportReasons,
                            selectedCode = reportReasonCode,
                            busy = reporting,
                            onPick = onPickReportReason,
                            onSend = onSendReport,
                            onClose = onClose
                        )
                        DetailSheet.Profile -> ProfilePeekSheet(
                            profile = profilePeek,
                            loading = profilePeekLoading,
                            bookRating = myRating,
                            onOpenProfile = onOpenReaderProfile
                        )
                        DetailSheet.None -> Unit
                    }
                }
            }
        }
    }
}

// ====================================================================================
// BAGIAN UMUM
// ====================================================================================

@Composable
private fun SheetHeader(title: String, onClose: () -> Unit) {
    Row(
        Modifier.fillMaxWidth(),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(title, style = DetailText.SheetTitle, modifier = Modifier.weight(1f))
        Box(
            Modifier
                .size(44.dp)
                .clip(CircleShape)
                .clickable(onClick = onClose),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Outlined.Close,
                contentDescription = "Tutup",
                tint = DetailColors.Ink,
                modifier = Modifier.size(22.dp)
            )
        }
    }
}

@Composable
private fun SheetActionRow(
    label: String,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    tint: Color = DetailColors.Ink,
    showTopBorder: Boolean = true,
    onClick: () -> Unit
) {
    Column {
        if (showTopBorder) {
            Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
        }
        Row(
            Modifier
                .fillMaxWidth()
                .heightIn(min = 54.dp)
                .clickable(onClick = onClick),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(icon, contentDescription = null, tint = tint, modifier = Modifier.size(20.dp))
            Spacer(Modifier.width(12.dp))
            Text(
                text = label,
                fontSize = 14.5.sp,
                fontWeight = FontWeight.SemiBold,
                color = tint,
                fontFamily = ManropeFamily
            )
        }
    }
}

@Composable
private fun PrimarySheetButton(
    label: String,
    enabled: Boolean,
    busy: Boolean,
    onClick: () -> Unit
) {
    Row(
        Modifier
            .fillMaxWidth()
            .height(50.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(if (enabled) DetailColors.Green else DetailColors.DisabledBg)
            .clickable(enabled = enabled, onClick = onClick),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center
    ) {
        if (busy) {
            ButtonSpinner()
            Spacer(Modifier.width(10.dp))
        }
        Text(
            text = label,
            fontSize = 15.sp,
            fontWeight = FontWeight.ExtraBold,
            color = if (enabled) Color.White else DetailColors.DisabledFg,
            fontFamily = ManropeFamily
        )
    }
}

@Composable
private fun ErrorNote(text: String) {
    Box(
        Modifier
            .fillMaxWidth()
            .padding(top = 10.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(DetailColors.DangerSoft)
            .padding(horizontal = 12.dp, vertical = 10.dp)
    ) {
        Text(
            text = text,
            fontSize = 13.sp,
            lineHeight = 19.sp,
            color = DetailColors.Danger,
            fontFamily = ManropeFamily
        )
    }
}

// ====================================================================================
// KETERSEDIAAN
// ====================================================================================

@Composable
private fun AvailabilitySheet(
    book: BookResponse?,
    available: Int,
    total: Int,
    availability: com.pinjaminperpus.mobile_android.data.remote.response.CopyAvailability?,
    onClose: () -> Unit
) {
    val isAvailable = available > 0
    SheetHeader("Ketersediaan", onClose)
    Spacer(Modifier.height(2.dp))
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        Box(
            Modifier
                .size(8.dp)
                .background(if (isAvailable) DetailColors.Green else DetailColors.Warn, CircleShape)
        )
        Text(
            text = "$available dari $total tersedia · " + if (isAvailable) "Tersedia" else "Stok habis",
            fontSize = 14.sp,
            fontWeight = FontWeight.Bold,
            color = if (isAvailable) DetailColors.GreenDeep else DetailColors.WarnText,
            fontFamily = ManropeFamily
        )
    }
    Spacer(Modifier.height(18.dp))
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        Icon(
            imageVector = Icons.Outlined.LocationOn,
            contentDescription = null,
            tint = DetailColors.Green,
            modifier = Modifier.size(18.dp)
        )
        Text(
            text = "PinjamInPerpus · " + (book?.category?.name ?: "Koleksi umum"),
            fontSize = 13.5.sp,
            fontWeight = FontWeight.Bold,
            lineHeight = 19.sp,
            color = DetailColors.Ink,
            fontFamily = ManropeFamily
        )
    }
    Spacer(Modifier.height(12.dp))

    SheetStatRow("Eksemplar tersedia", "${book?.copiesAvailable ?: available} unit", DetailColors.GreenDeep)
    SheetStatRow("Sedang dipinjam", "${book?.copiesOnLoan ?: 0} unit", DetailColors.Muted)
    SheetStatRow("Dalam perawatan", "${book?.copiesMaintenance ?: 0} unit", DetailColors.Muted)
    SheetStatRow("Total eksemplar", "${book?.copiesTotal ?: total} unit", DetailColors.Ink)

    val items = availability?.items.orEmpty()
    if (items.isNotEmpty()) {
        Spacer(Modifier.height(20.dp))
        Text(
            text = "Lokasi rak setiap eksemplar",
            fontSize = 14.sp,
            fontWeight = FontWeight.ExtraBold,
            color = DetailColors.Ink,
            fontFamily = ManropeFamily
        )
        Spacer(Modifier.height(4.dp))
        Text(
            text = "Ambil buku di rak berikut, lalu pindai QR pada label eksemplarnya.",
            fontSize = 12.5.sp,
            lineHeight = 18.sp,
            color = DetailColors.Muted,
            fontFamily = ManropeFamily
        )
        Spacer(Modifier.height(8.dp))
        items.forEach { item ->
            Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
            Row(
                Modifier.fillMaxWidth().padding(vertical = 12.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                Icon(
                    imageVector = Icons.Outlined.LocationOn,
                    contentDescription = null,
                    tint = if (item.loanable) DetailColors.Green else DetailColors.Muted,
                    modifier = Modifier.size(18.dp)
                )
                Column(Modifier.weight(1f)) {
                    Text(
                        text = item.location?.rackLabel ?: "Rak belum ditentukan",
                        fontSize = 13.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = DetailColors.Ink,
                        fontFamily = ManropeFamily,
                        maxLines = 2
                    )
                    val floorZone = buildList {
                        item.location?.floor?.takeIf { it.isNotBlank() }?.let { add("Lantai $it") }
                        item.location?.zone?.takeIf { it.isNotBlank() }?.let { add("Zona $it") }
                        item.location?.shelf?.takeIf { it.isNotBlank() }?.let { add("Rak $it") }
                    }.joinToString(" · ")
                    Text(
                        text = item.label + if (floorZone.isNotEmpty()) " · $floorZone" else "",
                        fontSize = 12.sp,
                        color = DetailColors.Muted,
                        fontFamily = ManropeFamily
                    )
                }
                Box(
                    Modifier
                        .clip(RoundedCornerShape(6.dp))
                        .background(
                            if (item.loanable) DetailColors.GreenSoft else DetailColors.ChipBg
                        )
                        .padding(horizontal = 8.dp, vertical = 4.dp)
                ) {
                    Text(
                        text = item.statusLabel,
                        fontSize = 11.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = if (item.loanable) DetailColors.GreenDeep else DetailColors.Muted,
                        fontFamily = ManropeFamily
                    )
                }
            }
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
    } else {
        val racks = availability?.byLocation.orEmpty()
        if (racks.isNotEmpty()) {
            Spacer(Modifier.height(20.dp))
            Text(
                text = "Lokasi rak",
                fontSize = 14.sp,
                fontWeight = FontWeight.ExtraBold,
                color = DetailColors.Ink,
                fontFamily = ManropeFamily
            )
            Spacer(Modifier.height(6.dp))
            racks.forEach { rack ->
                SheetStatRow(rack.rackLabel, "${rack.available} tersedia", DetailColors.GreenDeep)
            }
            Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
        }
    }

    Spacer(Modifier.height(14.dp))
    Row(
        Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .background(DetailColors.ChipBg)
            .padding(horizontal = 14.dp, vertical = 12.dp),
        horizontalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        Icon(
            imageVector = Icons.Outlined.Info,
            contentDescription = null,
            tint = DetailColors.InkSoft,
            modifier = Modifier.size(18.dp)
        )
        Text(
            text = "Peminjaman dikaitkan dengan eksemplar yang kamu pindai, jadi pastikan QR di label buku sesuai dengan buku yang kamu ambil dari rak.",
            fontSize = 12.5.sp,
            lineHeight = 19.sp,
            color = DetailColors.InkSoft,
            fontFamily = ManropeFamily
        )
    }
}

@Composable
private fun SheetStatRow(label: String, value: String, valueColor: Color) {
    Column {
        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
        Row(
            Modifier.fillMaxWidth().heightIn(min = 52.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                text = label,
                fontSize = 14.sp,
                fontWeight = FontWeight.Bold,
                color = DetailColors.Ink,
                fontFamily = ManropeFamily,
                modifier = Modifier.weight(1f)
            )
            Text(
                text = value,
                fontSize = 14.sp,
                fontWeight = FontWeight.SemiBold,
                color = valueColor,
                fontFamily = ManropeFamily
            )
        }
    }
}

// ====================================================================================
// RATING
// ====================================================================================

@Composable
private fun RatingSheet(
    book: BookResponse?,
    myRating: Double,
    draft: Double,
    deleteConfirm: Boolean,
    busy: Boolean,
    error: String?,
    onDraftChange: (Double) -> Unit,
    onSave: () -> Unit,
    onAskDelete: () -> Unit,
    onCancelDelete: () -> Unit,
    onDelete: () -> Unit,
    onClose: () -> Unit
) {
    SheetHeader(if (myRating > 0) "Ubah Rating" else "Beri Rating", onClose)

    Text(
        text = "Bagaimana penilaianmu terhadap ${book?.title.orEmpty()}?",
        fontSize = 14.sp,
        lineHeight = 21.sp,
        color = DetailColors.InkSoft,
        fontFamily = ManropeFamily
    )

    Spacer(Modifier.height(16.dp))
    Row(
        Modifier.fillMaxWidth(),
        horizontalArrangement = Arrangement.Center
    ) {
        for (i in 0 until 5) {
            Box(
                Modifier
                    .size(width = 52.dp, height = 56.dp),
                contentAlignment = Alignment.Center
            ) {
                val fraction = when {
                    draft >= i + 1 -> 1f
                    draft >= i + 0.5 -> 0.5f
                    else -> 0f
                }
                DetailStar(fraction = fraction, size = 40.dp)
                Row(Modifier.matchParentSize()) {
                    Box(
                        Modifier
                            .weight(1f)
                            .fillMaxHeight()
                            .clickable { onDraftChange(i + 0.5) }
                    )
                    Box(
                        Modifier
                            .weight(1f)
                            .fillMaxHeight()
                            .clickable { onDraftChange(i + 1.0) }
                    )
                }
            }
        }
    }

    Spacer(Modifier.height(4.dp))
    Row(
        Modifier.fillMaxWidth(),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center
    ) {
        Box(
            Modifier
                .size(44.dp)
                .clip(CircleShape)
                .clickable { onDraftChange(((draft - 0.5).coerceAtLeast(0.5))) },
            contentAlignment = Alignment.Center
        ) {
            Text(
                "−",
                fontSize = 22.sp,
                fontWeight = FontWeight.SemiBold,
                color = DetailColors.GreenDeep,
                fontFamily = ManropeFamily
            )
        }
        Box(Modifier.widthIn(min = 112.dp), contentAlignment = Alignment.Center) {
            Text(
                text = if (draft > 0) "${formatOneDecimal(draft)} dari 5" else "Pilih bintang",
                fontSize = 15.sp,
                fontWeight = FontWeight.ExtraBold,
                color = if (draft > 0) DetailColors.StarText else DetailColors.Muted,
                fontFamily = ManropeFamily,
                textAlign = TextAlign.Center
            )
        }
        Box(
            Modifier
                .size(44.dp)
                .clip(CircleShape)
                .clickable { onDraftChange(((draft + 0.5).coerceAtMost(5.0))) },
            contentAlignment = Alignment.Center
        ) {
            Text(
                "+",
                fontSize = 22.sp,
                fontWeight = FontWeight.SemiBold,
                color = DetailColors.GreenDeep,
                fontFamily = ManropeFamily
            )
        }
    }

    if (!error.isNullOrBlank()) {
        ErrorNote(error)
    }

    if (!deleteConfirm) {
        Spacer(Modifier.height(14.dp))
        val changed = draft > 0 && draft != myRating
        PrimarySheetButton(
            label = when {
                busy -> "Menyimpan…"
                !error.isNullOrBlank() -> "Coba Lagi"
                else -> "Simpan Rating"
            },
            enabled = changed && !busy,
            busy = busy,
            onClick = onSave
        )
        Row(
            Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.Center,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                text = "Batal",
                fontSize = 14.sp,
                fontWeight = FontWeight.Bold,
                color = DetailColors.Muted,
                fontFamily = ManropeFamily,
                modifier = Modifier
                    .clip(RoundedCornerShape(10.dp))
                    .clickable(onClick = onClose)
                    .padding(horizontal = 16.dp, vertical = 12.dp)
            )
            if (myRating > 0) {
                Text(
                    text = "Hapus Rating",
                    fontSize = 14.sp,
                    fontWeight = FontWeight.Bold,
                    color = DetailColors.Danger,
                    fontFamily = ManropeFamily,
                    modifier = Modifier
                        .clip(RoundedCornerShape(10.dp))
                        .clickable(onClick = onAskDelete)
                        .padding(horizontal = 16.dp, vertical = 12.dp)
                )
            }
        }
    } else {
        Spacer(Modifier.height(14.dp))
        Column(
            Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(10.dp))
                .background(DetailColors.Surface)
                .border(1.dp, DetailColors.Line, RoundedCornerShape(10.dp))
                .padding(14.dp)
        ) {
            Text(
                "Hapus ratingmu?",
                fontSize = 14.sp,
                fontWeight = FontWeight.ExtraBold,
                color = DetailColors.Ink,
                fontFamily = ManropeFamily
            )
            Spacer(Modifier.height(4.dp))
            Text(
                "Rating rata-rata buku akan diperbarui. Komentarmu tidak ikut terhapus.",
                style = DetailText.LabelSmall,
                lineHeight = 19.sp
            )
            Spacer(Modifier.height(12.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                Box(
                    Modifier
                        .weight(1f)
                        .height(46.dp)
                        .clip(RoundedCornerShape(10.dp))
                        .border(1.dp, DetailColors.Control, RoundedCornerShape(10.dp))
                        .clickable(onClick = onCancelDelete),
                    contentAlignment = Alignment.Center
                ) {
                    Text(
                        "Batal",
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Bold,
                        color = DetailColors.Ink,
                        fontFamily = ManropeFamily
                    )
                }
                Row(
                    Modifier
                        .weight(1f)
                        .height(46.dp)
                        .clip(RoundedCornerShape(10.dp))
                        .background(DetailColors.Danger)
                        .clickable(enabled = !busy, onClick = onDelete),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.Center
                ) {
                    if (busy) {
                        ButtonSpinner(size = 14.dp)
                        Spacer(Modifier.width(8.dp))
                    }
                    Text(
                        "Hapus",
                        fontSize = 14.sp,
                        fontWeight = FontWeight.ExtraBold,
                        color = Color.White,
                        fontFamily = ManropeFamily
                    )
                }
            }
        }
    }
}

// ====================================================================================
// BUKU SAYA
// ====================================================================================

@Composable
private fun CollectionSheet(
    status: String?,
    favorite: Boolean,
    busy: Boolean,
    onPickStatus: (String) -> Unit,
    onToggleFavorite: () -> Unit,
    onRemove: () -> Unit,
    onClose: () -> Unit
) {
    val inCollection = !status.isNullOrBlank()
    SheetHeader(if (inCollection) "Ubah Status Bacaan" else "Tambah ke Buku Saya", onClose)
    Text("Pilih status bacaan untuk buku ini.", style = DetailText.LabelSmall)

    Spacer(Modifier.height(8.dp))
    Column(Modifier.fillMaxWidth()) {
        COLLECTION_STATUSES.forEach { (code, label) ->
            val selected = status == code
            Column {
                Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
                Row(
                    Modifier
                        .fillMaxWidth()
                        .heightIn(min = 52.dp)
                        .clickable(enabled = !busy) { onPickStatus(code) },
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    RadioDot(selected = selected)
                    Text(
                        text = label,
                        fontSize = 14.5.sp,
                        fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold,
                        color = DetailColors.Ink,
                        fontFamily = ManropeFamily,
                        modifier = Modifier.weight(1f)
                    )
                    if (busy && selected) {
                        ButtonSpinner(size = 16.dp, color = DetailColors.Green, track = DetailColors.GreenBorder)
                    }
                }
            }
        }
    }

    if (inCollection) {
        SheetActionRow(
            label = if (favorite) "Hapus dari Favorit" else "Tandai sebagai Favorit",
            icon = if (favorite) Icons.Filled.Favorite else Icons.Outlined.FavoriteBorder,
            tint = DetailColors.Ink,
            onClick = onToggleFavorite
        )
        SheetActionRow(
            label = "Hapus dari Buku Saya",
            icon = Icons.Outlined.Delete,
            tint = DetailColors.Danger,
            onClick = onRemove
        )
    }
}

// ====================================================================================
// LOGIN / KEANGGOTAAN
// ====================================================================================

@Composable
private fun LoginSheet(
    access: DetailAccess,
    onLogin: () -> Unit,
    onMembership: () -> Unit,
    onClose: () -> Unit
) {
    val isAnon = access == DetailAccess.Anonymous
    Column(
        Modifier.fillMaxWidth().padding(top = 14.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            Modifier.size(52.dp).background(DetailColors.GreenSoft, CircleShape),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Outlined.Lock,
                contentDescription = null,
                tint = DetailColors.GreenDeep,
                modifier = Modifier.size(24.dp)
            )
        }
        Spacer(Modifier.height(14.dp))
        Text(
            text = if (isAnon) "Masuk untuk melanjutkan" else "Keanggotaan belum aktif",
            style = DetailText.SheetTitle.copy(fontSize = 21.sp),
            textAlign = TextAlign.Center
        )
        Spacer(Modifier.height(8.dp))
        Text(
            text = if (isAnon) {
                "Kamu perlu masuk sebagai Member untuk menggunakan fitur ini. Informasi buku dan diskusi tetap bisa kamu baca."
            } else {
                "Akun tamu hanya bisa melihat informasi buku dan diskusi. Aktifkan keanggotaan untuk menggunakan fitur ini."
            },
            fontSize = 14.sp,
            lineHeight = 22.sp,
            color = DetailColors.Muted,
            fontFamily = ManropeFamily,
            textAlign = TextAlign.Center
        )
        Spacer(Modifier.height(18.dp))
        PrimarySheetButton(
            label = if (isAnon) "Masuk" else "Aktifkan Keanggotaan",
            enabled = true,
            busy = false,
            onClick = if (isAnon) onLogin else onMembership
        )
        Spacer(Modifier.height(6.dp))
        Text(
            "Nanti Saja",
            fontSize = 14.sp,
            fontWeight = FontWeight.Bold,
            color = DetailColors.Muted,
            fontFamily = ManropeFamily,
            modifier = Modifier
                .clip(RoundedCornerShape(10.dp))
                .clickable(onClick = onClose)
                .padding(horizontal = 16.dp, vertical = 12.dp)
        )
    }
}

// ====================================================================================
// BAGIKAN
// ====================================================================================

@Composable
private fun shareUrl(slug: String): String =
    if (slug.isBlank()) "pinjaminperpus.id/buku" else "pinjaminperpus.id/buku/$slug"

@Composable
private fun ShareSheet(
    slug: String,
    onCopied: () -> Unit,
    onShareApps: () -> Unit,
    onClose: () -> Unit
) {
    SheetHeader("Bagikan Buku", onClose)
    Spacer(Modifier.height(4.dp))
    Box(
        Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .background(DetailColors.ChipBg)
            .padding(horizontal = 14.dp, vertical = 12.dp)
    ) {
        Text(
            text = shareUrl(slug),
            fontSize = 13.sp,
            color = DetailColors.InkSoft,
            fontFamily = ManropeFamily,
            maxLines = 1
        )
    }
    Spacer(Modifier.height(6.dp))
    SheetActionRow("Salin Link", Icons.Outlined.ContentCopy, onClick = onCopied)
    SheetActionRow("Bagikan ke Aplikasi Lain", Icons.Outlined.Share, onClick = onShareApps)
}

@Composable
private fun MoreSheet(
    onShare: () -> Unit,
    onCopied: () -> Unit,
    onReportBook: () -> Unit
) {
    Spacer(Modifier.height(8.dp))
    SheetActionRow("Bagikan buku", Icons.Outlined.Share, onClick = onShare)
    SheetActionRow("Salin link", Icons.Outlined.ContentCopy, onClick = onCopied)
    SheetActionRow("Laporkan informasi buku", Icons.Outlined.Flag, onClick = onReportBook)
}

// ====================================================================================
// MENU & LAPORAN KOMENTAR
// ====================================================================================

@Composable
private fun CommentMenuSheet(
    comment: BookCommentResponse?,
    onEdit: () -> Unit,
    onDelete: () -> Unit,
    onReport: () -> Unit
) {
    Spacer(Modifier.height(6.dp))
    if (comment?.isMine == true) {
        SheetActionRow("Edit komentar", Icons.Outlined.Edit, onClick = onEdit)
        SheetActionRow("Hapus komentar", Icons.Outlined.Delete, tint = DetailColors.Danger, onClick = onDelete)
    } else {
        SheetActionRow("Laporkan komentar", Icons.Outlined.Flag, onClick = onReport)
    }
}

@Composable
private fun ReportSheet(
    reasons: List<ReportReasonResponse>,
    selectedCode: String?,
    busy: Boolean,
    onPick: (String) -> Unit,
    onSend: () -> Unit,
    onClose: () -> Unit
) {
    SheetHeader("Laporkan Komentar", onClose)
    Text("Apa yang salah dengan komentar ini?", style = DetailText.LabelSmall)
    Spacer(Modifier.height(8.dp))
    Column(Modifier.fillMaxWidth()) {
        (reasons as List<ReportReasonResponse>?).orEmpty().forEach { reason ->
            val selected = selectedCode == reason.code
            Column {
                Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
                Row(
                    Modifier
                        .fillMaxWidth()
                        .heightIn(min = 50.dp)
                        .clickable { onPick(reason.code) },
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    RadioDot(selected = selected)
                    Text(
                        text = reason.label,
                        fontSize = 14.5.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = DetailColors.Ink,
                        fontFamily = ManropeFamily
                    )
                }
            }
        }
    }
    Spacer(Modifier.height(12.dp))
    PrimarySheetButton(
        label = "Kirim Laporan",
        enabled = selectedCode != null && !busy,
        busy = busy,
        onClick = onSend
    )
}

// ====================================================================================
// PROFIL PEMBACA
// ====================================================================================

@Composable
private fun ProfilePeekSheet(
    profile: SocialProfileResponse?,
    loading: Boolean,
    bookRating: Double,
    onOpenProfile: () -> Unit
) {
    Spacer(Modifier.height(12.dp))
    if (loading || profile == null) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            SkeletonBox(Modifier.size(56.dp), radius = 28.dp)
            Spacer(Modifier.width(14.dp))
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                SkeletonBox(Modifier.width(140.dp).height(16.dp), radius = 4.dp)
                SkeletonBox(Modifier.width(90.dp).height(12.dp), radius = 3.dp)
            }
        }
        return
    }

    val initials = remember(profile.displayName) {
        val parts = profile.displayName.trim().split(" ").filter { it.isNotBlank() }
        if (parts.size >= 2) "${parts[0].first()}${parts[1].first()}".uppercase()
        else profile.displayName.take(2).uppercase()
    }

    Row(verticalAlignment = Alignment.CenterVertically) {
        InitialAvatar(initials = initials, size = 56.dp, fontSize = 17.sp)
        Spacer(Modifier.width(14.dp))
        Column {
            Text(
                text = profile.displayName,
                fontSize = 17.sp,
                fontWeight = FontWeight.ExtraBold,
                color = DetailColors.Ink,
                fontFamily = ManropeFamily
            )
            Text(
                text = "@${profile.username}",
                fontSize = 13.sp,
                color = DetailColors.Muted,
                fontFamily = ManropeFamily
            )
        }
    }

    Spacer(Modifier.height(16.dp))
    Row(Modifier.fillMaxWidth()) {
        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
    }
    Row(Modifier.fillMaxWidth()) {
        Column(Modifier.weight(1f).padding(vertical = 12.dp)) {
            Text(
                "${(profile.stats as com.pinjaminperpus.mobile_android.data.remote.response.SocialStatsResponse?)?.booksRead ?: 0}",
                fontSize = 18.sp,
                fontWeight = FontWeight.ExtraBold,
                color = DetailColors.Ink,
                fontFamily = ManropeFamily
            )
            Text("Buku dibaca", fontSize = 12.sp, color = DetailColors.Muted, fontFamily = ManropeFamily)
        }
        Column(Modifier.weight(1f).padding(vertical = 12.dp)) {
            Text(
                "${profile.counts?.ratings ?: 0}",
                fontSize = 18.sp,
                fontWeight = FontWeight.ExtraBold,
                color = DetailColors.Ink,
                fontFamily = ManropeFamily
            )
            Text("Rating diberikan", fontSize = 12.sp, color = DetailColors.Muted, fontFamily = ManropeFamily)
        }
    }
    Row(Modifier.fillMaxWidth()) {
        Box(Modifier.fillMaxWidth().height(1.dp).background(DetailColors.Line))
    }

    if (bookRating > 0) {
        Spacer(Modifier.height(12.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                "Memberi rating ",
                fontSize = 13.5.sp,
                color = DetailColors.InkSoft,
                fontFamily = ManropeFamily
            )
            DetailStarSolid(size = 12.dp)
            Spacer(Modifier.width(4.dp))
            Text(
                formatOneDecimal(bookRating),
                fontSize = 13.5.sp,
                fontWeight = FontWeight.ExtraBold,
                color = DetailColors.StarText,
                fontFamily = ManropeFamily
            )
            Text(
                " untuk buku ini.",
                fontSize = 13.5.sp,
                color = DetailColors.InkSoft,
                fontFamily = ManropeFamily
            )
        }
    }

    Spacer(Modifier.height(14.dp))
    Box(
        Modifier
            .fillMaxWidth()
            .height(48.dp)
            .clip(RoundedCornerShape(12.dp))
            .border(1.5.dp, DetailColors.Green, RoundedCornerShape(12.dp))
            .clickable(onClick = onOpenProfile),
        contentAlignment = Alignment.Center
    ) {
        Text(
            "Lihat Profil Pembaca",
            fontSize = 14.5.sp,
            fontWeight = FontWeight.Bold,
            color = DetailColors.GreenDeep,
            fontFamily = ManropeFamily
        )
    }
}
