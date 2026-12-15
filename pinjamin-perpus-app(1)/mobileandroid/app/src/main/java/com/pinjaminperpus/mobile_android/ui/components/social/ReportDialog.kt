package com.pinjaminperpus.mobile_android.ui.components.social

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.AssistChip
import androidx.compose.material3.AssistChipDefaults
import androidx.compose.material3.Button
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.pinjaminperpus.mobile_android.data.remote.response.ReportReasonResponse

/**
 * Dialog pelaporan konten (S-01). Dipakai untuk komentar, daftar bacaan, dan pengguna.
 */
@Composable
fun ReportDialog(
    reasons: List<ReportReasonResponse>,
    submitting: Boolean,
    onDismiss: () -> Unit,
    onSubmit: (reasonCode: String, reasonText: String?) -> Unit
) {
    var selected by remember { mutableStateOf<String?>(null) }
    var detail by remember { mutableStateOf("") }

    val requiresText = reasons.firstOrNull { it.code == selected }?.requiresText == true
    val canSubmit = selected != null &&
        !submitting &&
        (!requiresText || detail.trim().length >= 5)

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Laporkan Konten", fontWeight = FontWeight.SemiBold) },
        text = {
            Column {
                Text(
                    "Pilih alasan yang paling sesuai. Laporan Anda dikirim ke moderator.",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
                Spacer(Modifier.height(12.dp))

                FlowRow(
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                    verticalArrangement = Arrangement.spacedBy(6.dp),
                    modifier = Modifier.fillMaxWidth()
                ) {
                    reasons.forEach { reason ->
                        AssistChip(
                            onClick = { selected = reason.code },
                            label = {
                                Text(
                                    reason.label,
                                    style = MaterialTheme.typography.labelMedium,
                                    maxLines = 1
                                )
                            },
                            colors = AssistChipDefaults.assistChipColors(
                                containerColor = if (selected == reason.code) {
                                    MaterialTheme.colorScheme.primaryContainer
                                } else {
                                    MaterialTheme.colorScheme.surfaceVariant
                                }
                            )
                        )
                    }
                }

                Spacer(Modifier.height(12.dp))
                OutlinedTextField(
                    value = detail,
                    onValueChange = { if (it.length <= 500) detail = it },
                    label = { Text(if (requiresText) "Keterangan (wajib)" else "Keterangan tambahan") },
                    minLines = 2,
                    modifier = Modifier.fillMaxWidth()
                )
            }
        },
        confirmButton = {
            Button(
                enabled = canSubmit,
                onClick = { selected?.let { onSubmit(it, detail.trim().ifBlank { null }) } }
            ) { Text(if (submitting) "Mengirim…" else "Kirim Laporan") }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text("Batal") }
        }
    )
}
