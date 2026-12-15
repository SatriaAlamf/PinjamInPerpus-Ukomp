package com.pinjaminperpus.mobile_android.ui.screens.social

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.*
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUserSummaryResponse
import com.pinjaminperpus.mobile_android.ui.components.social.*
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialListKind
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialListUiState
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialListViewModel
import kotlinx.coroutines.delay

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SocialUserListScreen(
    kind: SocialListKind,
    username: String,
    title: String,
    showRemoveFollower: Boolean,
    onBack: () -> Unit,
    onOpenProfile: (String) -> Unit
) {
    val context = LocalContext.current
    val viewModel: SocialListViewModel = viewModel(
        factory = SocialListViewModel.factory(
            kind = kind,
            username = username,
            application = context.applicationContext as android.app.Application
        )
    )
    val state by viewModel.state.collectAsState()
    val snackbarHostState = remember { SnackbarHostState() }
    var searchText by remember { mutableStateOf("") }
    val supportsSearch = kind == SocialListKind.FOLLOWERS || kind == SocialListKind.FOLLOWING

    LaunchedEffect(Unit) { viewModel.load() }

    LaunchedEffect(searchText) {
        if (!supportsSearch) return@LaunchedEffect
        delay(400)
        if (searchText != state.query) viewModel.setQuery(searchText.trim())
    }

    LaunchedEffect(state.message) {
        state.message?.let {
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
                    title,
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.Bold
                )
            }
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
        ) {
            if (supportsSearch) {
                OutlinedTextField(
                    value = searchText,
                    onValueChange = { searchText = it },
                    placeholder = { Text("Cari nama atau username") },
                    leadingIcon = { Icon(Icons.Default.Search, contentDescription = null) },
                    singleLine = true,
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 20.dp, vertical = 8.dp)
                )
            }

            if (kind == SocialListKind.FOLLOWING) {
                Row(
                    modifier = Modifier.padding(horizontal = 20.dp, vertical = 4.dp),
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    FilterChip(
                        selected = state.mutualOnly,
                        onClick = { viewModel.setMutualOnly(!state.mutualOnly) },
                        label = { Text("Saling mengikuti") }
                    )
                    FilterChip(
                        selected = state.notFollowingBack,
                        onClick = { viewModel.setNotFollowingBack(!state.notFollowingBack) },
                        label = { Text("Belum mengikuti balik") }
                    )
                }
            }

            when {
                state.loading && state.items.isEmpty() -> {
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(24.dp),
                        contentAlignment = Alignment.Center
                    ) { CircularProgressIndicator(color = Primary) }
                }

                state.accessRevoked -> {
                    Column(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(32.dp),
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.Center
                    ) {
                        Icon(
                            Icons.Default.Lock,
                            contentDescription = null,
                            tint = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                        Spacer(modifier = Modifier.height(8.dp))
                        Text(
                            "Daftar ini tidak dapat diakses",
                            style = MaterialTheme.typography.titleSmall,
                            fontWeight = FontWeight.SemiBold
                        )
                        Text(
                            "Pemilik akun membatasi siapa yang boleh melihat daftar ini.",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant,
                            textAlign = TextAlign.Center
                        )
                    }
                }

                state.error != null && state.items.isEmpty() -> {
                    SocialErrorState(
                        message = state.error!!,
                        onRetry = { viewModel.load() }
                    )
                }

                state.items.isEmpty() -> {
                    SocialEmptyState(
                        title = "Belum ada pengguna",
                        description = emptyDescription(kind)
                    )
                }

                else -> {
                    PullToRefreshBox(
                        isRefreshing = state.refreshing,
                        onRefresh = { viewModel.load(refresh = true) },
                        modifier = Modifier.fillMaxSize()
                    ) {
                        LazyColumn(modifier = Modifier.fillMaxSize()) {
                            items(state.items, key = { item -> "${kind.name}-${item.userId}" }) { item ->
                                SocialUserRow(
                                    item = item,
                                    busy = state.busyUserId == item.userId ||
                                        state.busyRequestId == item.requestId,
                                    onOpen = {
                                        if (!item.isSelf && !item.username.isNullOrBlank()) {
                                            onOpenProfile(item.username)
                                        }
                                    },
                                    trailing = {
                                        RowTrailingAction(
                                            kind = kind,
                                            item = item,
                                            showRemoveFollower = showRemoveFollower,
                                            onFollow = { viewModel.toggleFollow(item) },
                                            onRemove = { viewModel.removeFollower(item) },
                                            onAccept = { viewModel.acceptRequest(item) },
                                            onReject = { viewModel.rejectRequest(item) },
                                            onUnblock = { viewModel.unblock(item) },
                                            onUnmute = { viewModel.unmute(item) }
                                        )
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
}

@Composable
private fun RowTrailingAction(
    kind: SocialListKind,
    item: SocialUserSummaryResponse,
    showRemoveFollower: Boolean,
    onFollow: () -> Unit,
    onRemove: () -> Unit,
    onAccept: () -> Unit,
    onReject: () -> Unit,
    onUnblock: () -> Unit,
    onUnmute: () -> Unit
) {
    when (kind) {
        SocialListKind.FOLLOWERS -> {
            if (showRemoveFollower) {
                TextButton(onClick = onRemove) { Text("Hapus") }
            } else {
                Text(
                    "@${item.username ?: ""}",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }

        SocialListKind.FOLLOWING -> {
            if (item.isSelf) {
                Text(
                    "Anda",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            } else {
                SocialFollowButton(
                    status = if (item.following) "following" else "none",
                    busy = false,
                    onClick = onFollow
                )
            }
        }

        SocialListKind.REQUESTS -> {
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Button(
                    onClick = onAccept,
                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 4.dp)
                ) {
                    Text("Terima", style = MaterialTheme.typography.labelSmall)
                }
                OutlinedButton(
                    onClick = onReject,
                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 4.dp)
                ) {
                    Text("Tolak", style = MaterialTheme.typography.labelSmall)
                }
            }
        }

        SocialListKind.BLOCKS -> {
            OutlinedButton(onClick = onUnblock) { Text("Buka") }
        }

        SocialListKind.MUTES -> {
            OutlinedButton(onClick = onUnmute) { Text("Batal") }
        }
    }
}

private fun emptyDescription(kind: SocialListKind): String = when (kind) {
    SocialListKind.FOLLOWERS -> "Belum ada pengguna yang mengikuti akun ini."
    SocialListKind.FOLLOWING -> "Akun ini belum mengikuti siapa pun."
    SocialListKind.REQUESTS -> "Tidak ada permintaan mengikuti yang menunggu."
    SocialListKind.BLOCKS -> "Anda belum memblokir pengguna mana pun."
    SocialListKind.MUTES -> "Anda belum me-mute pengguna mana pun."
}
