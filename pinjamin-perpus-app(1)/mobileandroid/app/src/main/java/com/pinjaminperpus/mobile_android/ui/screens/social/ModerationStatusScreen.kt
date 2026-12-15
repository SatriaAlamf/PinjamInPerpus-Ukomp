package com.pinjaminperpus.mobile_android.ui.screens.social

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Gavel
import androidx.compose.material.icons.filled.VerifiedUser
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.pinjaminperpus.mobile_android.data.remote.response.AppealItemResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RestrictionItemResponse
import com.pinjaminperpus.mobile_android.ui.theme.Warning
import com.pinjaminperpus.mobile_android.ui.viewmodel.ModerationStatusViewModel

private val RESTRICTION_LABELS = mapOf(
    "warning" to "Peringatan",
    "comment" to "Dibatasi menulis komentar",
    "social_interaction" to "Dibatasi berinteraksi sosial",
    "account_suspend" to "Akun dibekukan"
)

private val STATUS_LABELS = mapOf(
    "pending" to "Menunggu tinjauan",
    "accepted" to "Diterima",
    "rejected" to "Ditolak"
)

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ModerationStatusScreen(
    viewModel: ModerationStatusViewModel,
    onBack: () -> Unit
) {
    val state by viewModel.state.collectAsState()
    val snackbarHostState = remember { SnackbarHostState() }
    var appealTarget by remember { mutableStateOf<RestrictionItemResponse?>(null) }
    var appealText by remember { mutableStateOf("") }

    LaunchedEffect(Unit) { viewModel.load() }

    LaunchedEffect(state.message, state.error) {
        val text = state.message ?: state.error
        if (text != null) {
            snackbarHostState.showSnackbar(text)
            viewModel.clearMessage()
        }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("Status & Banding", fontWeight = FontWeight.SemiBold) },
                navigationIcon = {
                    IconButton(onClick = onBack) {
                        Icon(Icons.Default.ArrowBack, contentDescription = "Kembali")
                    }
                }
            )
        },
        snackbarHost = { SnackbarHost(snackbarHostState) }
    ) { padding ->
        when {
            state.loading -> Column(
                modifier = Modifier.fillMaxSize().padding(padding),
                verticalArrangement = Arrangement.Center,
                horizontalAlignment = androidx.compose.ui.Alignment.CenterHorizontally
            ) { CircularProgressIndicator() }

            else -> LazyColumn(
                modifier = Modifier.fillMaxSize().padding(padding),
                contentPadding = PaddingValues(16.dp)
            ) {
                item {
                    Text("Restriksi Aktif", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                    Spacer(Modifier.height(8.dp))
                }

                if (state.activeRestrictions.isEmpty()) {
                    item {
                        Card(
                            modifier = Modifier.fillMaxWidth(),
                            colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant)
                        ) {
                            Row(
                                modifier = Modifier.padding(16.dp),
                                horizontalArrangement = Arrangement.spacedBy(12.dp)
                            ) {
                                Icon(Icons.Default.VerifiedUser, contentDescription = null)
                                Column {
                                    Text("Tidak ada restriksi", style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold)
                                    Text(
                                        "Akun Anda dalam kondisi baik. Terima kasih telah menjaga komunitas.",
                                        style = MaterialTheme.typography.bodySmall,
                                        color = MaterialTheme.colorScheme.onSurfaceVariant
                                    )
                                }
                            }
                        }
                    }
                } else {
                    items(state.activeRestrictions) { restriction ->
                        RestrictionCard(
                            restriction = restriction,
                            onAppeal = {
                                appealTarget = restriction
                                appealText = ""
                            }
                        )
                        Spacer(Modifier.height(10.dp))
                    }
                }

                item {
                    Spacer(Modifier.height(20.dp))
                    Text("Riwayat Banding", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                    Spacer(Modifier.height(8.dp))
                }

                if (state.appeals.isEmpty()) {
                    item {
                        Text(
                            "Belum ada banding yang dikirim.",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                } else {
                    items(state.appeals) { appeal -> AppealCard(appeal) }
                }
            }
        }
    }

    appealTarget?.let { restriction ->
        AlertDialog(
            onDismissRequest = { appealTarget = null },
            icon = { Icon(Icons.Default.Gavel, contentDescription = null) },
            title = { Text("Ajukan Banding") },
            text = {
                Column {
                    Text(
                        RESTRICTION_LABELS[restriction.type] ?: restriction.type,
                        style = MaterialTheme.typography.bodyMedium,
                        fontWeight = FontWeight.SemiBold
                    )
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(
                        value = appealText,
                        onValueChange = { appealText = it },
                        label = { Text("Alasan banding (min. 10 karakter)") },
                        minLines = 3,
                        modifier = Modifier.fillMaxWidth()
                    )
                }
            },
            confirmButton = {
                Button(
                    enabled = !state.submitting && appealText.trim().length >= 10,
                    onClick = {
                        restriction.moderationActionId?.let { actionId ->
                            viewModel.appeal(actionId, appealText)
                        }
                        appealTarget = null
                    }
                ) { Text("Kirim") }
            },
            dismissButton = {
                TextButton(onClick = { appealTarget = null }) { Text("Batal") }
            }
        )
    }
}

@Composable
private fun RestrictionCard(
    restriction: RestrictionItemResponse,
    onAppeal: () -> Unit
) {
    Card(modifier = Modifier.fillMaxWidth()) {
        Column(modifier = Modifier.padding(16.dp)) {
            Row(verticalAlignment = androidx.compose.ui.Alignment.CenterVertically) {
                Icon(Icons.Default.Gavel, contentDescription = null, tint = Warning)
                Spacer(Modifier.width(8.dp))
                Text(
                    RESTRICTION_LABELS[restriction.type] ?: restriction.type,
                    style = MaterialTheme.typography.titleSmall,
                    fontWeight = FontWeight.Bold
                )
            }
            Spacer(Modifier.height(6.dp))
            if (restriction.reasonCode != null) {
                Text(
                    "Alasan: ${restriction.reasonCode}",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
            Text(
                "Berlaku hingga: ${restriction.endsAt?.take(10) ?: "tidak ditentukan"}",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
            if (restriction.appealable && restriction.moderationActionId != null) {
                Spacer(Modifier.height(8.dp))
                OutlinedButton(onClick = onAppeal) { Text("Ajukan Banding") }
            }
        }
    }
}

@Composable
private fun AppealCard(appeal: AppealItemResponse) {
    Card(modifier = Modifier.fillMaxWidth().padding(bottom = 10.dp)) {
        Column(modifier = Modifier.padding(16.dp)) {
            Text(
                STATUS_LABELS[appeal.status] ?: appeal.status,
                style = MaterialTheme.typography.labelLarge,
                fontWeight = FontWeight.SemiBold
            )
            Spacer(Modifier.height(4.dp))
            Text(appeal.message, style = MaterialTheme.typography.bodySmall)
            if (appeal.decisionNote != null) {
                Spacer(Modifier.height(6.dp))
                Text(
                    "Catatan moderator: ${appeal.decisionNote}",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }
    }
}
