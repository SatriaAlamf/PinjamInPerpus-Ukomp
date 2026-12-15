package com.pinjaminperpus.mobile_android.ui.screens.profile

import android.app.Application
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.People
import androidx.compose.material.icons.outlined.Tune
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfAvatar
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfColors
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfFormat
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfGroup
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfRow
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfText
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfUppercaseHeader
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialProfileViewModel

/**
 * "Pengaturan" — frame 11 prototipe.
 *
 * Setiap baris menuju fitur yang endpointnya benar-benar ada:
 * Edit Profil dan Privasi (PUT profile/privacy), Kelola Hubungan
 * (follow-requests/blocks/followers), Notifikasi (member/notification-preferences),
 * Keamanan Akun (member/change-password), Keluar (member/logout).
 *
 * Baris "Kelola Akun (Nonaktifkan atau hapus)" pada prototipe tidak dibuat karena
 * backend tidak menyediakan endpoint penonaktifan/penghapusan akun.
 */
@Composable
fun SettingsScreen(
    onBackClick: () -> Unit,
    onEditProfile: () -> Unit,
    onManageRelationships: () -> Unit,
    onNotifications: () -> Unit,
    onSecurity: () -> Unit,
    onMembership: () -> Unit,
    onAbout: () -> Unit,
    onLogout: () -> Unit
) {
    val application = LocalContext.current.applicationContext as Application
    val profileViewModel: SocialProfileViewModel = viewModel(factory = SocialProfileViewModel.factory(application))
    val state by profileViewModel.state.collectAsState()
    val profile = state.profile
    var confirmLogout by remember { mutableStateOf(false) }

    LaunchedEffect(Unit) { profileViewModel.load() }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(ProfColors.Bg)
            .statusBarsPadding()
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .height(64.dp)
                .padding(start = 4.dp, end = 4.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            IconButton(onClick = onBackClick) {
                Icon(
                    Icons.AutoMirrored.Filled.ArrowBack,
                    contentDescription = "Kembali",
                    tint = ProfColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
            Text("Pengaturan", style = ProfText.BarTitleLg, modifier = Modifier.weight(1f))
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))

        Column(Modifier.weight(1f).verticalScroll(rememberScrollState())) {
            // ---- Ringkasan akun ----
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(16.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                ProfAvatar(
                    displayName = profile?.displayName,
                    avatarUrl = profile?.avatarUrl,
                    size = 48.dp,
                    seed = profile?.username
                )
                Spacer(Modifier.width(12.dp))
                Column {
                    Text(profile?.displayName ?: "Memuat…", style = ProfText.RowTitle)
                    Text(
                        "@${profile?.username ?: "…"} · Akun " +
                            ProfFormat.visibilityLabel(profile?.profileVisibility).lowercase(),
                        style = ProfText.Meta
                    )
                }
            }

            ProfUppercaseHeader("Profil", topPadding = 12.dp)
            ProfGroup {
                ProfRow(
                    title = "Edit Profil dan Privasi",
                    icon = Icons.Outlined.Tune,
                    divider = false,
                    onClick = onEditProfile
                )
            }

            ProfUppercaseHeader("Hubungan")
            ProfGroup {
                ProfRow(
                    title = "Kelola Hubungan",
                    icon = Icons.Outlined.People,
                    value = (profile?.pendingFollowRequests ?: 0).let {
                        if (it > 0) "$it permintaan" else null
                    },
                    divider = false,
                    onClick = onManageRelationships
                )
            }

            ProfUppercaseHeader("Preferensi")
            ProfGroup {
                ProfRow(
                    title = "Notifikasi",
                    icon = Icons.Outlined.Notifications,
                    value = "Sosial dan perpustakaan",
                    divider = false,
                    onClick = onNotifications
                )
            }

            ProfUppercaseHeader("Akun")
            ProfGroup {
                ProfRow(
                    title = "Keamanan Akun",
                    icon = Icons.Outlined.Lock,
                    divider = false,
                    onClick = onSecurity
                )
            }

            ProfUppercaseHeader("Keanggotaan")
            ProfGroup {
                ProfRow(
                    title = "Keanggotaan perpustakaan",
                    icon = Icons.Outlined.People,
                    value = "Ajukan atau lihat status",
                    divider = false,
                    onClick = onMembership
                )
            }

            Spacer(Modifier.height(28.dp))
            ProfGroup {
                ProfRow(
                    title = "Keluar",
                    icon = Icons.AutoMirrored.Filled.Logout,
                    danger = true,
                    showChevron = false,
                    divider = false,
                    onClick = { confirmLogout = true }
                )
            }

            Text(
                "PinjamIn Perpus versi 1.0",
                style = ProfText.Meta,
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(top = 24.dp)
                    .clickable(onClick = onAbout),
                textAlign = androidx.compose.ui.text.style.TextAlign.Center
            )
            Spacer(Modifier.height(24.dp))
        }
    }

    if (confirmLogout) {
        AlertDialog(
            onDismissRequest = { confirmLogout = false },
            title = { Text("Keluar dari akun?", style = ProfText.SectionHeader) },
            text = {
                Text(
                    "Kamu perlu masuk lagi untuk meminjam buku atau mengelola profil.",
                    style = ProfText.GroupDesc
                )
            },
            confirmButton = {
                TextButton(onClick = {
                    confirmLogout = false
                    onLogout()
                }) {
                    Text("Keluar", style = ProfText.ButtonSmall.copy(color = ProfColors.Danger))
                }
            },
            dismissButton = {
                TextButton(onClick = { confirmLogout = false }) {
                    Text("Batal", style = ProfText.ButtonSmall)
                }
            }
        )
    }
}
