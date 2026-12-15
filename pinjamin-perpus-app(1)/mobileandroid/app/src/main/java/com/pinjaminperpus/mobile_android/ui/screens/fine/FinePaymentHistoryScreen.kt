package com.pinjaminperpus.mobile_android.ui.screens.fine

import androidx.compose.foundation.background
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
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.ReceiptLong
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.pinjaminperpus.mobile_android.data.remote.response.methodLabel
import com.pinjaminperpus.mobile_android.ui.theme.Success
import com.pinjaminperpus.mobile_android.ui.viewmodel.BorrowingViewModel

@Composable
fun FinePaymentHistoryScreen(
    borrowingViewModel: BorrowingViewModel,
    onBackClick: () -> Unit
) {
    val fineCases by borrowingViewModel.fineCases.collectAsState()
    val isLoadingFines by borrowingViewModel.isLoadingFines.collectAsState()

    val paidTransactions = remember(fineCases) {
        fineCases
            .flatMap { fine ->
                fine.transactions
                    .filter { it.status == "paid" || it.status == "settlement" || it.status == "capture" }
                    .map { tx ->
                        FinePaymentHistoryItem(
                            fineCode = fine.code,
                            bookTitle = fine.borrowing?.book?.title ?: "Denda ${fine.code}",
                            amount = tx.paidAmount.takeIf { it > 0 } ?: tx.requestedAmount,
                            paidAt = tx.paidAt ?: tx.createdAt,
                            method = tx.methodLabel(),
                            processedBy = tx.processedByUser?.name?.takeIf { it.isNotBlank() },
                            orderId = tx.paymentCode.ifBlank { "-" }
                        )
                    }
            }
            .sortedByDescending { it.paidAt }
    }

    val totalPaid = paidTransactions.sumOf { it.amount }

    LaunchedEffect(Unit) {
        borrowingViewModel.loadFineCases()
    }

    Scaffold { paddingValues ->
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
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(onClick = onBackClick) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali")
                }
                Text("Riwayat Pembayaran Denda", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold)
            }

            Surface(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp),
                color = Success.copy(alpha = 0.12f),
                shape = RoundedCornerShape(14.dp)
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(14.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.SpaceBetween
                ) {
                    Column {
                        Text("Total Pembayaran", style = MaterialTheme.typography.labelMedium)
                        Text("Rp ${String.format("%,d", totalPaid)}", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                    }
                    Icon(Icons.Default.CheckCircle, contentDescription = null, tint = Success)
                }
            }

            Spacer(modifier = Modifier.height(8.dp))

            when {
                isLoadingFines && fineCases.isEmpty() -> {
                    Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                        CircularProgressIndicator()
                    }
                }

                paidTransactions.isEmpty() -> {
                    Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                        Column(horizontalAlignment = Alignment.CenterHorizontally) {
                            Icon(Icons.Default.ReceiptLong, contentDescription = null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
                            Spacer(modifier = Modifier.height(8.dp))
                            Text("Belum ada pembayaran denda", style = MaterialTheme.typography.titleSmall)
                        }
                    }
                }

                else -> {
                    LazyColumn(
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(16.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        items(paidTransactions) { payment ->
                            Card(
                                shape = RoundedCornerShape(14.dp),
                                colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                                elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
                            ) {
                                Column(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(12.dp),
                                    verticalArrangement = Arrangement.spacedBy(4.dp)
                                ) {
                                    Text(payment.bookTitle, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
                                    Text(payment.fineCode, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                    Text("Rp ${String.format("%,d", payment.amount)}", style = MaterialTheme.typography.titleMedium, color = Success, fontWeight = FontWeight.Bold)
                                    Text("Metode: ${payment.method}", style = MaterialTheme.typography.bodySmall)
                                    payment.processedBy?.let { staffName ->
                                        Text("Diproses: $staffName", style = MaterialTheme.typography.bodySmall)
                                    }
                                    Text("Order: ${payment.orderId}", style = MaterialTheme.typography.bodySmall)
                                    Text("Waktu: ${payment.paidAt ?: "-"}", style = MaterialTheme.typography.bodySmall)
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

data class FinePaymentHistoryItem(
    val fineCode: String,
    val bookTitle: String,
    val amount: Int,
    val paidAt: String?,
    val method: String,
    val processedBy: String? = null,
    val orderId: String
)
