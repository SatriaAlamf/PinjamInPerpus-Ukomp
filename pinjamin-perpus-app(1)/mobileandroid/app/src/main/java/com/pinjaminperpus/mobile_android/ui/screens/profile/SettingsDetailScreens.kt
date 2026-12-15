package com.pinjaminperpus.mobile_android.ui.screens.profile

import android.app.Application
import androidx.compose.foundation.background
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
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfButton
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfButtonStyle
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfColors
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfField
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfGroup
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfGroupDesc
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfRow
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfText
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfUppercaseHeader
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.SettingsViewModel

@Composable
private fun SimpleTopBar(title: String, onBack: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .height(64.dp)
            .padding(start = 4.dp, end = 4.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        IconButton(onClick = onBack) {
            Icon(
                Icons.AutoMirrored.Filled.ArrowBack,
                contentDescription = "Kembali",
                tint = ProfColors.Body,
                modifier = Modifier.size(22.dp)
            )
        }
        Text(title, style = ProfText.BarTitleLg, modifier = Modifier.weight(1f))
    }
    Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))
}

/**
 * Preferensi notifikasi — `GET/PUT mobile/member/notification-preferences`
 * (push, email, in-app). Angka dan label diambil dari NotificationPreferenceResponse.
 */
@Composable
fun NotificationPreferencesScreen(
    onBack: () -> Unit,
    settingsViewModel: SettingsViewModel = viewModel()
) {
    val state by settingsViewModel.uiState.collectAsState()

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(ProfColors.Bg)
            .statusBarsPadding()
    ) {
        SimpleTopBar("Notifikasi", onBack)

        Column(Modifier.weight(1f).verticalScroll(rememberScrollState())) {
            ProfUppercaseHeader("Kanal notifikasi", topPadding = 24.dp)
            ProfGroupDesc(
                "Pilih kanal yang dipakai untuk mengabarkan aktivitas sosial dan perpustakaan."
            )

            if (state.isLoading) {
                Row(
                    modifier = Modifier.fillMaxWidth().background(ProfColors.White).padding(24.dp),
                    horizontalArrangement = androidx.compose.foundation.layout.Arrangement.Center
                ) {
                    CircularProgressIndicator(color = ProfColors.Green, modifier = Modifier.size(20.dp))
                }
            } else {
                ProfGroup {
                    ToggleRow(
                        title = "Notifikasi push",
                        hint = "Ke perangkat ini",
                        checked = state.pushEnabled,
                        divider = false
                    ) { settingsViewModel.setPushEnabled(it) }
                    ToggleRow(
                        title = "Email",
                        hint = "Ringkasan ke email akun",
                        checked = state.emailEnabled
                    ) { settingsViewModel.setEmailEnabled(it) }
                    ToggleRow(
                        title = "Dalam aplikasi",
                        hint = "Lencana pada tab Notifikasi",
                        checked = state.inAppEnabled
                    ) { settingsViewModel.setInAppEnabled(it) }
                }
            }

            val error = state.error
            val success = state.success
            if (error != null || success != null) {
                Text(
                    error ?: success ?: "",
                    style = ProfText.Meta.copy(color = if (error != null) ProfColors.Danger else ProfColors.GreenText),
                    modifier = Modifier.padding(16.dp)
                )
            }

            Spacer(Modifier.height(24.dp))
        }
    }
}

@Composable
private fun ToggleRow(
    title: String,
    hint: String? = null,
    checked: Boolean,
    divider: Boolean = true,
    onChange: (Boolean) -> Unit
) {
    Column {
        if (divider) Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 10.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Column(Modifier.weight(1f)) {
                Text(title, style = ProfText.RowTitle)
                if (hint != null) Text(hint, style = ProfText.Meta)
            }
            Switch(
                checked = checked,
                onCheckedChange = onChange,
                colors = SwitchDefaults.colors(
                    checkedThumbColor = ProfColors.White,
                    checkedTrackColor = ProfColors.Green,
                    uncheckedThumbColor = ProfColors.White,
                    uncheckedTrackColor = ProfColors.MutedSoft
                )
            )
        }
    }
}

/**
 * Keamanan Akun — `POST mobile/member/change-password` lewat AuthViewModel.
 * Batas panjang sandi mengikuti validasi backend (minimal 6 karakter).
 */
@Composable
fun SecurityScreen(
    onBack: () -> Unit,
    authViewModel: AuthViewModel
) {
    val loading by authViewModel.loading.collectAsState()
    val error by authViewModel.error.collectAsState()

    var current by remember { mutableStateOf("") }
    var next by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(ProfColors.Bg)
            .statusBarsPadding()
    ) {
        SimpleTopBar("Keamanan Akun", onBack)

        Column(Modifier.weight(1f).verticalScroll(rememberScrollState())) {
            ProfUppercaseHeader("Ubah kata sandi", topPadding = 24.dp)
            ProfGroupDesc("Minimal 6 karakter. Kamu tetap masuk di perangkat ini setelah mengganti.")

            Column(Modifier.fillMaxWidth().background(ProfColors.White).padding(16.dp)) {
                Text("Kata sandi saat ini", style = ProfText.FieldLabel)
                Spacer(Modifier.height(6.dp))
                ProfField(
                    value = current,
                    onValueChange = { current = it },
                    singleLine = true,
                    keyboardType = KeyboardType.Password,
                    imeAction = ImeAction.Next
                )
                Spacer(Modifier.height(14.dp))
                Text("Kata sandi baru", style = ProfText.FieldLabel)
                Spacer(Modifier.height(6.dp))
                ProfField(
                    value = next,
                    onValueChange = { next = it },
                    singleLine = true,
                    keyboardType = KeyboardType.Password,
                    imeAction = ImeAction.Next
                )
                Spacer(Modifier.height(14.dp))
                Text("Ulangi kata sandi baru", style = ProfText.FieldLabel)
                Spacer(Modifier.height(6.dp))
                ProfField(
                    value = confirm,
                    onValueChange = { confirm = it },
                    singleLine = true,
                    keyboardType = KeyboardType.Password,
                    imeAction = ImeAction.Done
                )

                if (error != null) {
                    Spacer(Modifier.height(10.dp))
                    Text(error ?: "", style = ProfText.Meta.copy(color = ProfColors.Danger))
                }

                Spacer(Modifier.height(16.dp))
                ProfButton(
                    label = if (loading) "Menyimpan…" else "Simpan kata sandi",
                    onClick = { authViewModel.changePassword(current, next, confirm) },
                    modifier = Modifier.fillMaxWidth(),
                    style = ProfButtonStyle.SolidGreen,
                    enabled = !loading && current.isNotBlank() && next.length >= 6 && next == confirm
                )
            }

            ProfUppercaseHeader("Sesi perangkat")
            ProfGroup {
                ProfRow(
                    title = "Perangkat ini",
                    value = "Aktif",
                    valueTone = true,
                    showChevron = false,
                    divider = false
                )
            }

            Spacer(Modifier.height(24.dp))
        }
    }
}
