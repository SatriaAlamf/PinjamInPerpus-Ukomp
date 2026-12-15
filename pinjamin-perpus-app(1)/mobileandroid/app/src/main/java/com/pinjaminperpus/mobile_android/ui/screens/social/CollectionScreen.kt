package com.pinjaminperpus.mobile_android.ui.screens.social

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.filled.FavoriteBorder
import androidx.compose.material3.*
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import coil.compose.AsyncImage
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionEntryResponse
import com.pinjaminperpus.mobile_android.ui.components.social.SocialEmptyState
import com.pinjaminperpus.mobile_android.ui.components.social.SocialErrorState
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import com.pinjaminperpus.mobile_android.ui.viewmodel.CollectionViewModel

private data class StatusOption(val value: String, val label: String)

private val statusOptions = listOf(
    StatusOption("currently_reading", "Sedang dibaca"),
    StatusOption("want_to_read", "Ingin dibaca"),
    StatusOption("read", "Selesai"),
    StatusOption("paused", "Dijeda"),
    StatusOption("did_not_finish", "Tidak selesai")
)

private fun statusLabel(status: String): String =
    statusOptions.firstOrNull { it.value == status }?.label ?: status

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CollectionScreen(
    onBack: () -> Unit,
    onOpenBook: (Int) -> Unit
) {
    val context = LocalContext.current
    val viewModel: CollectionViewModel = viewModel(
        factory = CollectionViewModel.factory(context.applicationContext as android.app.Application)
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
                    "Koleksi Buku",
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
            StatsBar(state.stats)

            LazyRow(
                contentPadding = PaddingValues(horizontal = 16.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                item {
                    FilterChip(
                        selected = state.statusFilter == null && !state.favoritesOnly,
                        onClick = {
                            if (state.favoritesOnly) viewModel.toggleFavoritesOnly()
                            viewModel.setStatusFilter(null)
                        },
                        label = { Text("Semua") }
                    )
                }
                items(statusOptions) { option ->
                    FilterChip(
                        selected = state.statusFilter == option.value,
                        onClick = { viewModel.setStatusFilter(option.value) },
                        label = { Text(option.label) }
                    )
                }
                item {
                    FilterChip(
                        selected = state.favoritesOnly,
                        onClick = { viewModel.toggleFavoritesOnly() },
                        label = { Text("Favorit") },
                        leadingIcon = {
                            Icon(
                                Icons.Default.Favorite,
                                contentDescription = null,
                                modifier = Modifier.size(16.dp)
                            )
                        }
                    )
                }
            }

            Spacer(modifier = Modifier.height(4.dp))

            when {
                state.loading && state.items.isEmpty() -> {
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(24.dp),
                        contentAlignment = Alignment.Center
                    ) { CircularProgressIndicator(color = Primary) }
                }

                state.error != null && state.items.isEmpty() -> {
                    SocialErrorState(message = state.error!!, onRetry = { viewModel.load() })
                }

                state.items.isEmpty() -> {
                    SocialEmptyState(
                        title = "Koleksi masih kosong",
                        description = "Tambahkan buku dari halaman detail buku untuk mulai mencatat bacaan."
                    )
                }

                else -> {
                    PullToRefreshBox(
                        isRefreshing = state.refreshing,
                        onRefresh = { viewModel.load(refresh = true) },
                        modifier = Modifier.fillMaxSize()
                    ) {
                        LazyColumn(modifier = Modifier.fillMaxSize()) {
                            items(state.items, key = { it.book?.id ?: it.hashCode() }) { entry ->
                                CollectionRow(
                                    entry = entry,
                                    busy = state.busyBookId == entry.book?.id,
                                    onOpen = { entry.book?.id?.let(onOpenBook) },
                                    onStatusChange = { status ->
                                        entry.book?.id?.let { viewModel.setBookStatus(it, status) }
                                    },
                                    onToggleFavorite = {
                                        entry.book?.id?.let {
                                            viewModel.toggleFavorite(it, entry.isFavorite)
                                        }
                                    },
                                    onRemove = { entry.book?.id?.let(viewModel::remove) }
                                )
                                HorizontalDivider(modifier = Modifier.padding(start = 88.dp))
                            }

                            if (state.page < state.lastPage) {
                                item {
                                    Box(
                                        modifier = Modifier
                                            .fillMaxWidth()
                                            .padding(16.dp),
                                        contentAlignment = Alignment.Center
                                    ) {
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

@Composable
private fun StatsBar(stats: com.pinjaminperpus.mobile_android.data.remote.response.CollectionStatsResponse) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 8.dp),
        horizontalArrangement = Arrangement.SpaceEvenly
    ) {
        StatCell(stats.currentlyReading.toString(), "Dibaca")
        StatCell(stats.wantToRead.toString(), "Ingin")
        StatCell(stats.read.toString(), "Selesai")
        StatCell(stats.favorites.toString(), "Favorit")
        StatCell(stats.total.toString(), "Total")
    }
}

@Composable
private fun StatCell(value: String, label: String) {
    Column(horizontalAlignment = Alignment.CenterHorizontally) {
        Text(value, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
        Text(
            label,
            style = MaterialTheme.typography.labelSmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
    }
}

@Composable
private fun CollectionRow(
    entry: CollectionEntryResponse,
    busy: Boolean,
    onOpen: () -> Unit,
    onStatusChange: (String) -> Unit,
    onToggleFavorite: () -> Unit,
    onRemove: () -> Unit
) {
    var menuOpen by remember { mutableStateOf(false) }

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clickable(onClick = onOpen)
            .padding(horizontal = 16.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Box(
            modifier = Modifier
                .size(56.dp, 76.dp)
                .clip(RoundedCornerShape(6.dp))
                .background(MaterialTheme.colorScheme.surfaceVariant)
        ) {
            AsyncImage(
                model = entry.book?.coverUrl ?: entry.book?.cover,
                contentDescription = entry.book?.title,
                modifier = Modifier.fillMaxSize(),
                contentScale = ContentScale.Crop
            )
        }

        Column(modifier = Modifier.weight(1f)) {
            Text(
                entry.book?.title ?: "-",
                style = MaterialTheme.typography.titleSmall,
                fontWeight = FontWeight.SemiBold,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis
            )
            Text(
                entry.book?.author ?: "",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                maxLines = 1
            )

            Spacer(modifier = Modifier.height(4.dp))

            Box {
                AssistChip(
                    onClick = { menuOpen = true },
                    enabled = !busy,
                    label = { Text(statusLabel(entry.status)) }
                )
                DropdownMenu(expanded = menuOpen, onDismissRequest = { menuOpen = false }) {
                    statusOptions.forEach { option ->
                        DropdownMenuItem(
                            text = { Text(option.label) },
                            onClick = {
                                menuOpen = false
                                if (option.value != entry.status) onStatusChange(option.value)
                            }
                        )
                    }
                }
            }
        }

        if (busy) {
            CircularProgressIndicator(modifier = Modifier.size(20.dp), strokeWidth = 2.dp)
        } else {
            IconButton(onClick = onToggleFavorite) {
                Icon(
                    imageVector = if (entry.isFavorite) Icons.Default.Favorite else Icons.Default.FavoriteBorder,
                    contentDescription = "Favorit",
                    tint = if (entry.isFavorite) Primary else MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
            IconButton(onClick = onRemove) {
                Icon(
                    Icons.Default.Delete,
                    contentDescription = "Hapus",
                    tint = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }
    }
}
