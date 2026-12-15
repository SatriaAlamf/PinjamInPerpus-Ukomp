package com.pinjaminperpus.mobile_android.ui.screens.social

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.data.remote.response.SocialPrivacyResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUpdatePrivacyRequest
import com.pinjaminperpus.mobile_android.ui.components.social.SocialErrorState
import com.pinjaminperpus.mobile_android.ui.components.social.SocialSectionTitle
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import com.pinjaminperpus.mobile_android.ui.viewmodel.PrivacySettingsViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.PrivacyUiState

private data class VisibilityOption(val value: String, val label: String)

private val visibilityOptions = listOf(
    VisibilityOption("public", "Publik"),
    VisibilityOption("followers", "Pengikut"),
    VisibilityOption("private", "Hanya Saya")
)

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PrivacySettingsScreen(
    onBack: () -> Unit
) {
    val context = androidx.compose.ui.platform.LocalContext.current
    val viewModel: PrivacySettingsViewModel = viewModel(
        factory = PrivacySettingsViewModel.factory(
            context.applicationContext as android.app.Application
        )
    )
    val state by viewModel.state.collectAsState()
    val snackbarHostState = remember { SnackbarHostState() }

    LaunchedEffect(Unit) { viewModel.load() }

    LaunchedEffect(state.message) {
        state.message?.let {
            snackbarHostState.showSnackbar(it)
            viewModel.clearMessage()
        }
    }

    LaunchedEffect(state.error) {
        state.error?.let {
            snackbarHostState.showSnackbar(it)
            viewModel.clearMessage()
        }
    }

    Scaffold(
        snackbarHost = { SnackbarHost(snackbarHostState) },
        topBar = {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .statusBarsPadding()
                    .padding(horizontal = 8.dp, vertical = 6.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(onClick = onBack) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali")
                }
                Text(
                    "Privasi Sosial",
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.Bold,
                    modifier = Modifier.weight(1f)
                )
                if (state.saving) {
                    CircularProgressIndicator(
                        modifier = Modifier
                            .padding(end = 16.dp)
                            .size(18.dp),
                        strokeWidth = 2.dp,
                        color = Primary
                    )
                }
            }
        }
    ) { padding ->
        when {
            state.loading && state.settings == null -> {
                Box(
                    modifier = Modifier
                        .fillMaxSize()
                        .padding(padding),
                    contentAlignment = Alignment.Center
                ) { CircularProgressIndicator(color = Primary) }
            }

            state.settings == null -> {
                Box(modifier = Modifier.padding(padding)) {
                    SocialErrorState(
                        message = state.error ?: "Gagal memuat pengaturan",
                        onRetry = { viewModel.load() }
                    )
                }
            }

            else -> {
                val settings = state.settings!!
                PrivacyContent(
                    settings = settings,
                    saving = state.saving,
                    modifier = Modifier
                        .fillMaxSize()
                        .padding(padding),
                    onVisibilityChange = { field, value ->
                        viewModel.update(
                            when (field) {
                                "collection" -> SocialUpdatePrivacyRequest(collectionVisibility = value)
                                "ratings" -> SocialUpdatePrivacyRequest(ratingsVisibility = value)
                                "followers" -> SocialUpdatePrivacyRequest(followersListVisibility = value)
                                "following" -> SocialUpdatePrivacyRequest(followingListVisibility = value)
                                else -> SocialUpdatePrivacyRequest(listsDefaultVisibility = value)
                            }
                        )
                    },
                    onToggleMentions = { enabled ->
                        viewModel.update(SocialUpdatePrivacyRequest(allowMentions = enabled))
                    },
                    onToggleSearch = { hidden ->
                        viewModel.update(SocialUpdatePrivacyRequest(hideFromSearch = hidden))
                    }
                )
            }
        }
    }
}

@Composable
private fun PrivacyContent(
    settings: SocialPrivacyResponse,
    saving: Boolean,
    modifier: Modifier,
    onVisibilityChange: (String, String) -> Unit,
    onToggleMentions: (Boolean) -> Unit,
    onToggleSearch: (Boolean) -> Unit
) {
    Column(
        modifier = modifier
            .verticalScroll(rememberScrollState())
    ) {
        Surface(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 20.dp, vertical = 12.dp),
            shape = MaterialTheme.shapes.medium,
            color = MaterialTheme.colorScheme.secondaryContainer
        ) {
            Text(
                "Profil Anda selalu dapat ditemukan melalui username. Pengaturan di bawah mengatur siapa yang dapat melihat isi aktivitas Anda.",
                style = MaterialTheme.typography.bodySmall,
                modifier = Modifier.padding(14.dp)
            )
        }

        SocialSectionTitle("Koleksi & Aktivitas")

        VisibilitySelector(
            title = "Koleksi buku",
            description = "Buku yang sedang dan sudah dibaca",
            value = settings.collectionVisibility,
            enabled = !saving,
            onSelect = { onVisibilityChange("collection", it) }
        )
        VisibilitySelector(
            title = "Rating buku",
            description = "Daftar rating yang Anda berikan",
            value = settings.ratingsVisibility,
            enabled = !saving,
            onSelect = { onVisibilityChange("ratings", it) }
        )

        SocialSectionTitle("Daftar Sosial")

        VisibilitySelector(
            title = "Daftar pengikut",
            description = "Siapa saja yang mengikuti Anda",
            value = settings.followersListVisibility,
            enabled = !saving,
            onSelect = { onVisibilityChange("followers", it) }
        )
        VisibilitySelector(
            title = "Daftar mengikuti",
            description = "Akun yang Anda ikuti",
            value = settings.followingListVisibility,
            enabled = !saving,
            onSelect = { onVisibilityChange("following", it) }
        )
        VisibilitySelector(
            title = "Visibilitas daftar bacaan baru",
            description = "Nilai awal saat membuat daftar bacaan",
            value = settings.listsDefaultVisibility,
            enabled = !saving,
            onSelect = { onVisibilityChange("lists", it) }
        )

        SocialSectionTitle("Lainnya")

        SwitchRow(
            title = "Izinkan penyebutan",
            description = "Pengguna lain dapat menyebut @username Anda",
            checked = settings.allowMentions,
            enabled = !saving,
            onCheckedChange = onToggleMentions
        )
        SwitchRow(
            title = "Sembunyikan dari pencarian",
            description = "Profil tidak muncul pada hasil pencarian pengguna",
            checked = settings.hideFromSearch,
            enabled = !saving,
            onCheckedChange = onToggleSearch
        )

        Spacer(modifier = Modifier.height(32.dp))
    }
}

@Composable
private fun VisibilitySelector(
    title: String,
    description: String,
    value: String,
    enabled: Boolean,
    onSelect: (String) -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 20.dp, vertical = 8.dp)
    ) {
        Text(title, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
        Text(
            description,
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
        Spacer(modifier = Modifier.height(8.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            visibilityOptions.forEach { option ->
                FilterChip(
                    selected = value == option.value,
                    onClick = { if (enabled && value != option.value) onSelect(option.value) },
                    enabled = enabled,
                    label = { Text(option.label) }
                )
            }
        }
    }
}

@Composable
private fun SwitchRow(
    title: String,
    description: String,
    checked: Boolean,
    enabled: Boolean,
    onCheckedChange: (Boolean) -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 20.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Column(modifier = Modifier.weight(1f)) {
            Text(title, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
            Text(
                description,
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
        Switch(checked = checked, onCheckedChange = onCheckedChange, enabled = enabled)
    }
}
