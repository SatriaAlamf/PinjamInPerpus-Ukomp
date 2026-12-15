package com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.OpenInNew
import androidx.compose.material.icons.filled.Article
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.DeleteOutline
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse

/**
 * Lembar tindakan & detail notifikasi.
 *
 * Aksi yang tersedia hanya yang didukung backend saat ini:
 * `POST mobile/notifications/{id}/read` dan `DELETE mobile/notifications/{id}`.
 * Tidak ada tombol "tandai belum dibaca" karena endpoint-nya belum ada.
 */

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun NotifActionSheet(
    notification: NotificationResponse,
    onDismiss: () -> Unit,
    onOpenDetail: () -> Unit,
    onMarkRead: () -> Unit,
    onDelete: () -> Unit
) {
    val sheetState = rememberModalBottomSheetState()
    val unread = !notification.isRead

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        sheetState = sheetState,
        containerColor = NotifColors.White,
        scrimColor = NotifColors.Scrim,
        shape = RoundedCornerShape(topStart = 20.dp, topEnd = 20.dp)
    ) {
        Column(Modifier.padding(bottom = 12.dp)) {
            Text(
                text = "TINDAKAN",
                style = NotifText.Kicker.copy(letterSpacing = 0.7.sp),
                modifier = Modifier.padding(horizontal = 20.dp, vertical = 4.dp)
            )
            Text(
                text = notification.title,
                style = NotifText.SummaryBody,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
                modifier = Modifier.padding(horizontal = 20.dp, vertical = 2.dp)
            )
            Spacer(Modifier.height(10.dp))

            SheetActionRow(
                icon = Icons.Filled.Article,
                label = "Buka detail aktivitas"
            ) {
                onDismiss()
                onOpenDetail()
            }

            if (unread) {
                SheetActionRow(icon = Icons.Filled.Check, label = "Tandai sudah dibaca") {
                    onDismiss()
                    onMarkRead()
                }
            } else {
                SheetActionRow(
                    icon = Icons.Filled.CheckCircle,
                    label = "Sudah dibaca",
                    enabled = false
                ) {}
            }

            SheetActionRow(
                icon = Icons.Filled.DeleteOutline,
                label = "Hapus notifikasi",
                danger = true
            ) {
                onDismiss()
                onDelete()
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun NotifDetailSheet(
    notification: NotificationResponse,
    deepLinkSupported: Boolean,
    onDismiss: () -> Unit,
    onOpen: () -> Unit,
    onMarkRead: () -> Unit,
    onDelete: () -> Unit
) {
    val sheetState = rememberModalBottomSheetState()
    val visual = NotifVisuals.of(notification.type, notification.category)
    val unread = !notification.isRead

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        sheetState = sheetState,
        containerColor = NotifColors.White,
        scrimColor = NotifColors.Scrim,
        shape = RoundedCornerShape(topStart = 20.dp, topEnd = 20.dp)
    ) {
        Column(
            Modifier
                .padding(horizontal = 20.dp)
                .navigationBarsPadding()
                .padding(bottom = 16.dp)
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(
                    modifier = Modifier
                        .size(36.dp)
                        .clip(RoundedCornerShape(9.dp))
                        .background(visual.tint),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        visual.icon,
                        contentDescription = null,
                        tint = visual.ink,
                        modifier = Modifier.size(18.dp)
                    )
                }
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(visual.label, style = NotifText.Tag.copy(color = visual.ink))
                    Text(
                        text = NotifFormat.full(notification.createdAt),
                        style = NotifText.CardMeta
                    )
                }
                if (unread) {
                    SurfaceBadge("Belum dibaca")
                }
            }

            Spacer(Modifier.height(14.dp))
            Text(notification.title, style = NotifText.SheetTitle)
            if (notification.message.isNotBlank()) {
                Spacer(Modifier.height(8.dp))
                Text(notification.message, style = NotifText.SheetBody)
            }

            notification.actor?.name?.takeIf { it.isNotBlank() }?.let { name ->
                Spacer(Modifier.height(10.dp))
                Text("Dari $name", style = NotifText.SummaryBody)
            }

            if (deepLinkSupported) {
                Spacer(Modifier.height(18.dp))
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(12.dp))
                        .background(NotifColors.Green)
                        .clickable {
                            onDismiss()
                            onOpen()
                        }
                        .padding(vertical = 12.dp),
                    horizontalArrangement = Arrangement.Center,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Icon(
                        Icons.AutoMirrored.Filled.OpenInNew,
                        contentDescription = null,
                        tint = NotifColors.White,
                        modifier = Modifier.size(16.dp)
                    )
                    Spacer(Modifier.width(8.dp))
                    Text("Buka terkait notifikasi", style = NotifText.ButtonLabel)
                }
            }

            Spacer(Modifier.height(6.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                if (unread) {
                    TextButton(onClick = {
                        onDismiss()
                        onMarkRead()
                    }) {
                        Text(
                            "Tandai sudah dibaca",
                            style = NotifText.Segmented.copy(color = NotifColors.GreenText)
                        )
                    }
                }
                TextButton(onClick = {
                    onDismiss()
                    onDelete()
                }) {
                    Text(
                        "Hapus",
                        style = NotifText.Segmented.copy(color = NotifColors.Danger)
                    )
                }
            }
        }
    }
}

@Composable
private fun SurfaceBadge(text: String) {
    Box(
        modifier = Modifier
            .clip(RoundedCornerShape(8.dp))
            .background(NotifColors.GreenTint)
            .padding(horizontal = 8.dp, vertical = 3.dp)
    ) {
        Text(text, style = NotifText.Tag.copy(color = NotifColors.GreenText))
    }
}

@Composable
private fun SheetActionRow(
    icon: ImageVector,
    label: String,
    danger: Boolean = false,
    enabled: Boolean = true,
    onClick: () -> Unit
) {
    Column {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .let { if (enabled) it.clickable(onClick = onClick) else it }
                .height(52.dp)
                .padding(horizontal = 20.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(
                icon,
                contentDescription = null,
                tint = when {
                    danger -> NotifColors.Danger
                    enabled -> NotifColors.GreenText
                    else -> NotifColors.MutedSoft
                },
                modifier = Modifier.size(20.dp)
            )
            Spacer(Modifier.width(14.dp))
            Text(
                text = label,
                style = when {
                    danger -> NotifText.ActionLabelDanger
                    enabled -> NotifText.ActionLabel
                    else -> NotifText.ActionLabel.copy(color = NotifColors.MutedSoft)
                }
            )
        }
        Box(
            Modifier
                .fillMaxWidth()
                .padding(start = 20.dp)
                .height(1.dp)
                .background(NotifColors.LineSoft)
        )
    }
}

/** Konfirmasi hapus. Backend menghapus permanen (`DELETE`), jadi tidak ada undo. */
@Composable
fun NotifDeleteDialog(
    title: String,
    body: String,
    confirmLabel: String,
    onConfirm: () -> Unit,
    onDismiss: () -> Unit
) {
    AlertDialog(
        onDismissRequest = onDismiss,
        containerColor = NotifColors.White,
        shape = RoundedCornerShape(16.dp),
        title = {
            Text(title, style = NotifText.SheetTitle, modifier = Modifier.padding(top = 4.dp))
        },
        text = {
            Text(body, style = NotifText.SummaryBody)
        },
        confirmButton = {
            TextButton(onClick = onConfirm) {
                Text(confirmLabel, style = NotifText.Segmented.copy(color = NotifColors.Danger))
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) {
                Text("Batal", style = NotifText.Segmented.copy(color = NotifColors.Muted))
            }
        }
    )
}
