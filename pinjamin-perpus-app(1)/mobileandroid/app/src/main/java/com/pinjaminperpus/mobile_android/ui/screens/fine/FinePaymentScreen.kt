package com.pinjaminperpus.mobile_android.ui.screens.fine

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.History
import androidx.compose.material.icons.filled.Info
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Checkbox
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.FineCaseResponse
import com.pinjaminperpus.mobile_android.ui.components.BookCoverImage
import com.pinjaminperpus.mobile_android.ui.theme.Error
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import com.pinjaminperpus.mobile_android.ui.theme.Success
import com.pinjaminperpus.mobile_android.ui.theme.Warning
import com.pinjaminperpus.mobile_android.ui.viewmodel.BorrowingViewModel
import java.net.URI

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun FinePaymentScreen(
    borrowingViewModel: BorrowingViewModel,
    initialBorrowingId: Int?,
    onBackClick: () -> Unit,
    onOpenPaymentHistory: () -> Unit
) {
    val fineCases by borrowingViewModel.fineCases.collectAsState()
    val isLoadingFines by borrowingViewModel.isLoadingFines.collectAsState()
    val isCreatingFinePayment by borrowingViewModel.isCreatingFinePayment.collectAsState()
    val bulkPaymentLinks by borrowingViewModel.bulkPaymentLinks.collectAsState()
    val paymentRedirectUrl by borrowingViewModel.paymentRedirectUrl.collectAsState()
    val error by borrowingViewModel.error.collectAsState()
    val successMessage by borrowingViewModel.successMessage.collectAsState()
    val snackbarHostState = remember { SnackbarHostState() }
    val uriHandler = LocalUriHandler.current
    val context = LocalContext.current

    var selectedFineIds by rememberSaveable { mutableStateOf(setOf<Int>()) }

    /**
     * Tautan Snap yang sedang menunggu dibayar. Disimpan agar petugas/anggota
     * tetap bisa membukanya manual bila intent browser gagal atau tertutup.
     */
    var pendingPaymentUrl by rememberSaveable { mutableStateOf<String?>(null) }

    val openPaymentPage: (String) -> Unit = { url ->
        val intent = Intent(Intent.ACTION_VIEW, Uri.parse(url))
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        runCatching { context.startActivity(intent) }
            .onFailure { pendingPaymentUrl = url }
    }

    val payableFines = fineCases.filter { it.outstandingAmount > 0 }
    val totalOutstanding = payableFines.sumOf { it.outstandingAmount }
    val selectedTotal = payableFines
        .filter { selectedFineIds.contains(it.id) }
        .sumOf { it.outstandingAmount }

    LaunchedEffect(Unit) {
        borrowingViewModel.loadFineCases()
        borrowingViewModel.loadStatistics()
    }

    LaunchedEffect(initialBorrowingId, payableFines.size) {
        if (initialBorrowingId != null && initialBorrowingId > 0 && selectedFineIds.isEmpty()) {
            val targetIds = payableFines
                .filter { it.borrowingId == initialBorrowingId }
                .map { it.id }
                .toSet()
            if (targetIds.isNotEmpty()) {
                selectedFineIds = targetIds
            }
        }
    }

    LaunchedEffect(error) {
        error?.let {
            snackbarHostState.showSnackbar(it)
            borrowingViewModel.clearError()
        }
    }

    LaunchedEffect(successMessage) {
        successMessage?.let {
            snackbarHostState.showSnackbar(it)
            borrowingViewModel.clearSuccessMessage()
        }
    }

    LaunchedEffect(paymentRedirectUrl) {
        paymentRedirectUrl?.let { url ->
            pendingPaymentUrl = url
            openPaymentPage(url)
            borrowingViewModel.consumePaymentRedirectUrl()
        }
    }

    // Tagihan habis (lunas) → banner tautan pembayaran tidak diperlukan lagi.
    LaunchedEffect(payableFines.size) {
        if (payableFines.isEmpty()) pendingPaymentUrl = null
    }

    Scaffold(
        snackbarHost = { SnackbarHost(snackbarHostState) }
    ) { paddingValues ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .background(MaterialTheme.colorScheme.background)
                .padding(paddingValues)
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .statusBarsPadding()
                    .padding(horizontal = 12.dp, vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween
            ) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    IconButton(onClick = onBackClick) {
                        Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali")
                    }
                    Column {
                        Text("Bayar Denda", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold)
                        Text("Pilih satu atau banyak tagihan", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }

                IconButton(onClick = onOpenPaymentHistory) {
                    Icon(Icons.Default.History, contentDescription = "Riwayat Pembayaran")
                }
            }

            pendingPaymentUrl?.let { url ->
                Card(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 16.dp, vertical = 4.dp),
                    shape = RoundedCornerShape(14.dp),
                    colors = CardDefaults.cardColors(containerColor = Warning.copy(alpha = 0.12f))
                ) {
                    Column(Modifier.padding(12.dp)) {
                        Text(
                            "Selesaikan pembayaran di halaman Midtrans",
                            style = MaterialTheme.typography.titleSmall,
                            fontWeight = FontWeight.Bold
                        )
                        Text(
                            "Bila halaman pembayaran tidak terbuka otomatis, tekan tombol di bawah.",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                        Spacer(Modifier.height(8.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Button(
                                onClick = { openPaymentPage(url) },
                                shape = RoundedCornerShape(10.dp),
                                colors = ButtonDefaults.buttonColors(containerColor = Primary)
                            ) {
                                Text("Buka halaman pembayaran")
                            }
                            OutlinedButton(
                                onClick = { pendingPaymentUrl = null },
                                shape = RoundedCornerShape(10.dp)
                            ) {
                                Text("Nanti")
                            }
                        }
                    }
                }
            }

            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp),
                shape = RoundedCornerShape(16.dp),
                colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(14.dp),
                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    Surface(
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(12.dp),
                        color = Warning.copy(alpha = 0.14f)
                    ) {
                        Column(modifier = Modifier.padding(10.dp)) {
                            Text("Tagihan Aktif", style = MaterialTheme.typography.labelSmall)
                            Text("Rp ${String.format("%,d", totalOutstanding)}", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Error)
                        }
                    }

                    Surface(
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(12.dp),
                        color = Primary.copy(alpha = 0.1f)
                    ) {
                        Column(modifier = Modifier.padding(10.dp)) {
                            Text("Dipilih", style = MaterialTheme.typography.labelSmall)
                            Text("Rp ${String.format("%,d", selectedTotal)}", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Primary)
                        }
                    }
                }
            }

            if (isLoadingFines && fineCases.isEmpty()) {
                Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Primary)
                }
            } else if (payableFines.isEmpty()) {
                Box(
                    modifier = Modifier
                        .fillMaxSize()
                        .padding(20.dp),
                    contentAlignment = Alignment.Center
                ) {
                    Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Icon(Icons.Default.CheckCircle, contentDescription = null, tint = Success, modifier = Modifier.size(52.dp))
                        Text("Semua denda sudah dibayar", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                        Text("Status riwayat peminjaman akan tampil hijau.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        OutlinedButton(onClick = onOpenPaymentHistory) {
                            Text("Lihat Riwayat Pembayaran")
                        }
                    }
                }
            } else {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 16.dp, vertical = 8.dp),
                    horizontalArrangement = Arrangement.SpaceBetween
                ) {
                    TextButton(
                        onClick = {
                            selectedFineIds = payableFines.map { it.id }.toSet()
                        }
                    ) {
                        Text("Pilih Semua")
                    }
                    TextButton(onClick = { selectedFineIds = emptySet() }) {
                        Text("Reset")
                    }
                }

                LazyColumn(
                    modifier = Modifier.weight(1f),
                    contentPadding = PaddingValues(horizontal = 16.dp, vertical = 8.dp),
                    verticalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    items(payableFines, key = { it.id }) { fine ->
                        FinePayItemCard(
                            fine = fine,
                            checked = selectedFineIds.contains(fine.id),
                            onToggle = {
                                selectedFineIds = if (selectedFineIds.contains(fine.id)) selectedFineIds - fine.id else selectedFineIds + fine.id
                            },
                            onPaySingle = { borrowingViewModel.payFineOnline(fine.id) },
                            isCreatingFinePayment = isCreatingFinePayment
                        )
                    }
                }

                Button(
                    onClick = { borrowingViewModel.payMultipleFinesOnline(selectedFineIds.toList()) },
                    enabled = selectedFineIds.isNotEmpty() && !isCreatingFinePayment,
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(16.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = Primary)
                ) {
                    if (isCreatingFinePayment) {
                        CircularProgressIndicator(modifier = Modifier.size(16.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                        Spacer(modifier = Modifier.width(8.dp))
                    }
                    Text(
                        text = if (isCreatingFinePayment) "Menyiapkan pembayaran..." else "Bayar Terpilih (${selectedFineIds.size})",
                        fontWeight = FontWeight.Bold
                    )
                }
            }
        }
    }

    if (bulkPaymentLinks.isNotEmpty()) {
        AlertDialog(
            onDismissRequest = { borrowingViewModel.clearBulkPaymentLinks() },
            title = { Text("Transaksi Siap Dibayar", fontWeight = FontWeight.Bold) },
            text = {
                Column(
                    modifier = Modifier
                        .fillMaxWidth()
                        .verticalScroll(rememberScrollState()),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    bulkPaymentLinks.forEach { payment ->
                        Surface(
                            shape = RoundedCornerShape(10.dp),
                            color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.4f)
                        ) {
                            Row(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .padding(10.dp),
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.SpaceBetween
                            ) {
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(payment.fineCode, fontWeight = FontWeight.Bold)
                                    Text("Rp ${String.format("%,d", payment.outstandingAmount)}", style = MaterialTheme.typography.bodySmall)
                                }
                                TextButton(onClick = { uriHandler.openUri(payment.redirectUrl) }) {
                                    Text("Bayar")
                                }
                            }
                        }
                    }
                }
            },
            confirmButton = {
                Button(onClick = { bulkPaymentLinks.forEach { uriHandler.openUri(it.redirectUrl) } }) {
                    Text("Buka Semua")
                }
            },
            dismissButton = {
                TextButton(onClick = { borrowingViewModel.clearBulkPaymentLinks() }) {
                    Text("Tutup")
                }
            }
        )
    }
}

@Composable
private fun FinePayItemCard(
    fine: FineCaseResponse,
    checked: Boolean,
    onToggle: () -> Unit,
    onPaySingle: () -> Unit,
    isCreatingFinePayment: Boolean
) {
    val coverUrl = remember(fine.borrowing?.book?.cover) {
        normalizeCoverUrl(fine.borrowing?.book?.cover)
    }

    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(14.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(12.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Checkbox(checked = checked, onCheckedChange = { onToggle() })

            BookCoverImage(
                coverUrl = coverUrl,
                bookTitle = fine.borrowing?.book?.title ?: fine.code,
                modifier = Modifier
                    .width(52.dp)
                    .height(78.dp),
                cornerRadius = 8.dp
            )

            Column(
                modifier = Modifier
                    .weight(1f)
                    .clickable { onToggle() },
                verticalArrangement = Arrangement.spacedBy(2.dp)
            ) {
                Text(
                    text = fine.borrowing?.book?.title ?: "Tagihan ${fine.code}",
                    style = MaterialTheme.typography.titleSmall,
                    fontWeight = FontWeight.Bold,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    text = fine.borrowing?.book?.author ?: fine.code,
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    text = "Tagihan: Rp ${String.format("%,d", fine.outstandingAmount)}",
                    style = MaterialTheme.typography.labelMedium,
                    fontWeight = FontWeight.Bold,
                    color = Error
                )
            }

            OutlinedButton(
                onClick = onPaySingle,
                enabled = !isCreatingFinePayment,
                shape = RoundedCornerShape(10.dp)
            ) {
                Text("Bayar")
            }
        }
    }
}

private fun normalizeCoverUrl(rawCover: String?): String? {
    val value = rawCover?.trim().orEmpty()
    if (value.isEmpty()) return null

    val baseUrl = ApiConfig.getStorageBaseUrl().trimEnd('/')
    if (value.startsWith("http", ignoreCase = true)) {
        return try {
            val source = URI(value)
            val host = source.host?.lowercase().orEmpty()
            val isLocal = host == "localhost" || host == "127.0.0.1" || host == "10.0.2.2" || host.startsWith("192.168.") || host.startsWith("10.")
            if (!isLocal) {
                value
            } else {
                val path = source.rawPath ?: ""
                val query = source.rawQuery?.let { "?$it" } ?: ""
                "$baseUrl$path$query"
            }
        } catch (_: Exception) {
            value
        }
    }

    val normalizedPath = when {
        value.startsWith("/storage/") -> value
        value.startsWith("storage/") -> "/$value"
        else -> "/storage/${value.trimStart('/')}"
    }

    return "$baseUrl$normalizedPath"
}
