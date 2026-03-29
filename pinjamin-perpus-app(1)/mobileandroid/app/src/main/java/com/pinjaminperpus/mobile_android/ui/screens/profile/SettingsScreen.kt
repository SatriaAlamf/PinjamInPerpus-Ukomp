package com.pinjaminperpus.mobile_android.ui.screens.profile

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.ui.viewmodel.SettingsViewModel
import com.pinjaminperpus.mobile_android.ui.theme.*

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SettingsScreen(
    settingsViewModel: SettingsViewModel,
    onBackClick: () -> Unit
) {
    var darkModeEnabled by remember { mutableStateOf(false) }
    var biometricEnabled by remember { mutableStateOf(false) }
    var selectedLanguage by remember { mutableStateOf("Indonesia") }
    var showLanguageDialog by remember { mutableStateOf(false) }
    val uiState by settingsViewModel.uiState.collectAsState()

    LaunchedEffect(uiState.error, uiState.success) {
        if (uiState.error != null || uiState.success != null) {
            // Keep toast-free UX for now; reset transient state after compose frame.
            settingsViewModel.clearMessages()
        }
    }
    
    Scaffold(
        topBar = {
            TopAppBar(
                title = {
                    Text(
                        text = "Pengaturan",
                        fontWeight = FontWeight.Bold
                    )
                },
                navigationIcon = {
                    IconButton(onClick = onBackClick) {
                        Icon(
                            imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                            contentDescription = "Back"
                        )
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = MaterialTheme.colorScheme.background
                )
            )
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
                .verticalScroll(rememberScrollState())
        ) {
            if (uiState.isLoading) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(24.dp),
                    horizontalArrangement = Arrangement.Center
                ) {
                    CircularProgressIndicator()
                }
            }

            // Appearance Section
            SettingsSection(title = "Tampilan") {
                SettingsSwitchItem(
                    icon = Icons.Default.DarkMode,
                    title = "Mode Gelap",
                    subtitle = "Aktifkan tema gelap untuk tampilan",
                    checked = darkModeEnabled,
                    onCheckedChange = { darkModeEnabled = it }
                )
                
                HorizontalDivider(modifier = Modifier.padding(start = 56.dp))
                
                SettingsClickableItem(
                    icon = Icons.Default.Language,
                    title = "Bahasa",
                    subtitle = selectedLanguage,
                    onClick = { showLanguageDialog = true }
                )
            }
            
            Spacer(modifier = Modifier.height(16.dp))
            
            // Notifications Section
            SettingsSection(title = "Notifikasi") {
                SettingsSwitchItem(
                    icon = Icons.Default.Notifications,
                    title = "Notifikasi Push",
                    subtitle = "Terima pemberitahuan penting",
                    checked = uiState.pushEnabled,
                    onCheckedChange = { settingsViewModel.setPushEnabled(it) }
                )
                
                HorizontalDivider(modifier = Modifier.padding(start = 56.dp))
                
                SettingsSwitchItem(
                    icon = Icons.Default.Email,
                    title = "Notifikasi Email",
                    subtitle = "Terima notifikasi via email",
                    checked = uiState.emailEnabled,
                    onCheckedChange = { settingsViewModel.setEmailEnabled(it) }
                )

                HorizontalDivider(modifier = Modifier.padding(start = 56.dp))

                SettingsSwitchItem(
                    icon = Icons.Default.Apps,
                    title = "Notifikasi In-App",
                    subtitle = "Tampilkan notifikasi di dalam aplikasi",
                    checked = uiState.inAppEnabled,
                    onCheckedChange = { settingsViewModel.setInAppEnabled(it) }
                )
            }
            
            Spacer(modifier = Modifier.height(16.dp))
            
            // Security Section
            SettingsSection(title = "Keamanan") {
                SettingsSwitchItem(
                    icon = Icons.Default.Fingerprint,
                    title = "Login Biometrik",
                    subtitle = "Gunakan sidik jari atau face ID",
                    checked = biometricEnabled,
                    onCheckedChange = { biometricEnabled = it }
                )
                
                HorizontalDivider(modifier = Modifier.padding(start = 56.dp))
                
                SettingsClickableItem(
                    icon = Icons.Default.Lock,
                    title = "Ubah Password",
                    subtitle = "Perbarui kata sandi akun Anda",
                    onClick = { /* Navigate to change password */ }
                )
            }
            
            Spacer(modifier = Modifier.height(16.dp))
            
            // Data Section
            SettingsSection(title = "Data & Penyimpanan") {
                SettingsClickableItem(
                    icon = Icons.Default.Cached,
                    title = "Hapus Cache",
                    subtitle = "Bersihkan data sementara aplikasi",
                    onClick = { /* Clear cache */ }
                )
                
                HorizontalDivider(modifier = Modifier.padding(start = 56.dp))
                
                SettingsClickableItem(
                    icon = Icons.Default.Download,
                    title = "Unduh Riwayat",
                    subtitle = "Ekspor riwayat peminjaman",
                    onClick = { /* Download history */ }
                )
            }
            
            Spacer(modifier = Modifier.height(32.dp))

            if (uiState.isSaving) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 16.dp, vertical = 8.dp),
                    horizontalArrangement = Arrangement.Center
                ) {
                    Text(
                        text = "Menyimpan pengaturan notifikasi...",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }
        }
    }
    
    // Language Selection Dialog
    if (showLanguageDialog) {
        AlertDialog(
            onDismissRequest = { showLanguageDialog = false },
            title = {
                Text(
                    text = "Pilih Bahasa",
                    fontWeight = FontWeight.Bold
                )
            },
            text = {
                Column {
                    listOf("Indonesia", "English").forEach { language ->
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clickable {
                                    selectedLanguage = language
                                    showLanguageDialog = false
                                }
                                .padding(vertical = 12.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            RadioButton(
                                selected = selectedLanguage == language,
                                onClick = {
                                    selectedLanguage = language
                                    showLanguageDialog = false
                                },
                                colors = RadioButtonDefaults.colors(
                                    selectedColor = Primary
                                )
                            )
                            Spacer(modifier = Modifier.width(8.dp))
                            Text(text = language)
                        }
                    }
                }
            },
            confirmButton = { }
        )
    }
}

@Composable
private fun SettingsSection(
    title: String,
    content: @Composable ColumnScope.() -> Unit
) {
    Column {
        Text(
            text = title.uppercase(),
            style = MaterialTheme.typography.labelMedium,
            fontWeight = FontWeight.Bold,
            color = Primary,
            modifier = Modifier.padding(horizontal = 20.dp, vertical = 8.dp),
            letterSpacing = 1.sp
        )
        
        Card(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp),
            shape = RoundedCornerShape(16.dp),
            colors = CardDefaults.cardColors(
                containerColor = MaterialTheme.colorScheme.surface
            ),
            elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
        ) {
            Column(content = content)
        }
    }
}

@Composable
private fun SettingsSwitchItem(
    icon: ImageVector,
    title: String,
    subtitle: String,
    checked: Boolean,
    onCheckedChange: (Boolean) -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clickable { onCheckedChange(!checked) }
            .padding(16.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Icon(
            imageVector = icon,
            contentDescription = null,
            tint = Primary,
            modifier = Modifier.size(24.dp)
        )
        
        Spacer(modifier = Modifier.width(16.dp))
        
        Column(modifier = Modifier.weight(1f)) {
            Text(
                text = title,
                style = MaterialTheme.typography.bodyLarge,
                fontWeight = FontWeight.SemiBold
            )
            Text(
                text = subtitle,
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
        
        Switch(
            checked = checked,
            onCheckedChange = onCheckedChange,
            colors = SwitchDefaults.colors(
                checkedThumbColor = Color.White,
                checkedTrackColor = Primary,
                uncheckedThumbColor = Color.White,
                uncheckedTrackColor = MaterialTheme.colorScheme.outline
            )
        )
    }
}

@Composable
private fun SettingsClickableItem(
    icon: ImageVector,
    title: String,
    subtitle: String,
    onClick: () -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clickable(onClick = onClick)
            .padding(16.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Icon(
            imageVector = icon,
            contentDescription = null,
            tint = Primary,
            modifier = Modifier.size(24.dp)
        )
        
        Spacer(modifier = Modifier.width(16.dp))
        
        Column(modifier = Modifier.weight(1f)) {
            Text(
                text = title,
                style = MaterialTheme.typography.bodyLarge,
                fontWeight = FontWeight.SemiBold
            )
            Text(
                text = subtitle,
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
        
        Icon(
            imageVector = Icons.AutoMirrored.Filled.KeyboardArrowRight,
            contentDescription = null,
            tint = MaterialTheme.colorScheme.onSurfaceVariant
        )
    }
}
