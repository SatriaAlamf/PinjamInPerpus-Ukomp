package com.pinjaminperpus.mobile_android.ui.screens.social

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Search
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.PersonSearch
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalSoftwareKeyboardController
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.ui.components.social.*
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialSearchViewModel

/**
 * Pencarian pembaca lain — bisa dibuka akun tamu (belum anggota aktif) maupun anggota.
 *
 * - Semua tingkat akun (guest → member) bisa mencari username / nama tampilan dan
 *   membuka profil publik hasil pencarian.
 * - Tombol "Ikuti" mengikuti kapabilitas server (`capabilities.can_follow`); akun tamu
 *   boleh mengikuti, tetapi koleksi & rating baru terbuka setelah keanggotaan aktif.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SocialSearchScreen(
    onBack: () -> Unit,
    onOpenProfile: (String) -> Unit,
    onOpenMembership: () -> Unit = {}
) {
    val context = LocalContext.current
    val viewModel: SocialSearchViewModel = viewModel(
        factory = SocialSearchViewModel.factory(context.applicationContext as android.app.Application)
    )
    val state by viewModel.state.collectAsState()
    val snackbarHostState = remember { SnackbarHostState() }
    val focusRequester = remember { FocusRequester() }
    val keyboard = LocalSoftwareKeyboardController.current

    LaunchedEffect(Unit) { focusRequester.requestFocus() }

    LaunchedEffect(state.message) {
        state.message?.let {
            snackbarHostState.showSnackbar(it)
            viewModel.clearMessage()
        }
    }

    Scaffold(
        snackbarHost = { SnackbarHost(snackbarHostState) },
        topBar = {
            Column(Modifier.background(MaterialTheme.colorScheme.surface)) {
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
                    OutlinedTextField(
                        value = state.query,
                        onValueChange = viewModel::onQueryChange,
                        placeholder = { Text("Cari username atau nama") },
                        leadingIcon = { Icon(Icons.Default.Search, contentDescription = null) },
                        trailingIcon = {
                            if (state.query.isNotEmpty()) {
                                IconButton(onClick = { viewModel.onQueryChange("") }) {
                                    Icon(Icons.Default.Close, contentDescription = "Hapus")
                                }
                            }
                        },
                        singleLine = true,
                        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                        keyboardActions = KeyboardActions(
                            onSearch = {
                                keyboard?.hide()
                                viewModel.retry()
                            }
                        ),
                        modifier = Modifier
                            .weight(1f)
                            .focusRequester(focusRequester)
                    )
                }

                if (state.limitedAccess) {
                    GuestSearchNotice(onOpenMembership = onOpenMembership)
                }
            }
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
        ) {
            when {
                state.query.trim().length < SocialSearchViewModel.MIN_QUERY_LENGTH -> {
                    SearchIntroTips()
                }

                state.loading -> {
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(24.dp),
                        contentAlignment = Alignment.Center
                    ) { CircularProgressIndicator(color = Primary) }
                }

                state.error != null && state.items.isEmpty() -> {
                    SocialErrorState(
                        message = state.error!!,
                        onRetry = viewModel::retry
                    )
                }

                state.searched && state.items.isEmpty() -> {
                    SocialEmptyState(
                        title = "Tidak ditemukan",
                        description = "Tidak ada pengguna yang cocok dengan \"${state.query.trim()}\". Coba nama lain atau username tanpa @."
                    )
                }

                else -> {
                    LazyColumn(modifier = Modifier.fillMaxSize()) {
                        item(key = "result-count") {
                            Text(
                                text = when (val total = state.total) {
                                    0 -> if (state.items.size == 1) "1 pembaca ditemukan" else "${state.items.size} pembaca ditemukan"
                                    1 -> "1 pembaca ditemukan"
                                    else -> "$total pembaca ditemukan"
                                },
                                style = MaterialTheme.typography.labelMedium,
                                color = MaterialTheme.colorScheme.onSurfaceVariant,
                                modifier = Modifier.padding(horizontal = 20.dp, vertical = 10.dp)
                            )
                        }

                        items(state.items, key = { it.userId }) { item ->
                            SocialUserRow(
                                item = item,
                                busy = state.busyUserId == item.userId,
                                onOpen = {
                                    item.username?.let(onOpenProfile)
                                },
                                trailing = {
                                    if (state.canFollow && item.username != null) {
                                        SocialFollowButton(
                                            status = if (item.following) "following" else "none",
                                            busy = state.busyUserId == item.userId,
                                            onClick = { viewModel.toggleFollow(item) }
                                        )
                                    } else {
                                        Icon(
                                            Icons.AutoMirrored.Filled.KeyboardArrowRight,
                                            contentDescription = "Buka profil",
                                            tint = MaterialTheme.colorScheme.onSurfaceVariant
                                        )
                                    }
                                }
                            )
                            HorizontalDivider(modifier = Modifier.padding(start = 76.dp))
                        }

                        if (state.page < state.lastPage) {
                            item {
                                Box(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(16.dp),
                                    contentAlignment = Alignment.Center
                                ) {
                                    if (state.loadingMore) {
                                        CircularProgressIndicator(
                                            modifier = Modifier.size(22.dp),
                                            strokeWidth = 2.dp
                                        )
                                    } else {
                                        OutlinedButton(onClick = viewModel::loadMore) {
                                            Text("Muat lebih banyak")
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

/** Ajakan keanggotaan untuk akun tamu — pencarian tetap bebas dipakai. */
@Composable
private fun GuestSearchNotice(onOpenMembership: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 8.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(MaterialTheme.colorScheme.secondaryContainer)
            .padding(horizontal = 14.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        Icon(
            Icons.Outlined.Lock,
            contentDescription = null,
            tint = MaterialTheme.colorScheme.onSecondaryContainer,
            modifier = Modifier.size(18.dp)
        )
        Column(Modifier.weight(1f)) {
            Text(
                "Akun tamu",
                style = MaterialTheme.typography.labelLarge,
                fontWeight = FontWeight.SemiBold,
                color = MaterialTheme.colorScheme.onSecondaryContainer
            )
            Text(
                "Kamu tetap bisa mencari dan mengikuti pembaca. Koleksi bacaan dan rating terbuka setelah keanggotaan aktif.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSecondaryContainer
            )
        }
        TextButton(onClick = onOpenMembership) {
            Text("Keanggotaan")
        }
    }
}

/** Panduan singkat saat kolom pencarian masih kosong. */
@Composable
private fun SearchIntroTips() {
    Column(
        modifier = Modifier
            .fillMaxSize()
            .padding(horizontal = 20.dp)
            .padding(top = 24.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        Box(
            modifier = Modifier
                .size(56.dp)
                .clip(RoundedCornerShape(16.dp))
                .background(MaterialTheme.colorScheme.primaryContainer),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                Icons.Outlined.PersonSearch,
                contentDescription = null,
                tint = MaterialTheme.colorScheme.onPrimaryContainer
            )
        }
        Text(
            "Cari pembaca lain",
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.SemiBold
        )
        Text(
            "Ketik minimal ${SocialSearchViewModel.MIN_QUERY_LENGTH} karakter untuk mencari berdasarkan nama tampilan atau username.",
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
        SearchTip("Pakai nama tampilan", "Contoh: \"Rani\" atau \"Budi Santoso\".")
        SearchTip("Atau username", "Tanpa tanda @, misalnya \"rani_books\".")
        SearchTip("Profil tersembunyi", "Pembaca yang memilih tidak muncul di pencarian tidak akan tampil.")
    }
}

@Composable
private fun SearchTip(title: String, body: String) {
    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
        Box(
            modifier = Modifier
                .padding(top = 6.dp)
                .size(6.dp)
                .clip(RoundedCornerShape(3.dp))
                .background(Primary)
        )
        Column {
            Text(title, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
            Text(
                body,
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}
