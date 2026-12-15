package com.pinjaminperpus.mobile_android.ui.screens.social

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.ArrowDownward
import androidx.compose.material.icons.filled.ArrowUpward
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Public
import androidx.compose.material.icons.filled.Sort
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.viewmodel.compose.viewModel
import coil.compose.AsyncImage
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListItemResponse
import com.pinjaminperpus.mobile_android.ui.components.social.SocialErrorState
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import com.pinjaminperpus.mobile_android.ui.viewmodel.ReadingListDetailViewModel

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ReadingListDetailScreen(
    listKey: String,
    onBack: () -> Unit,
    onOpenBook: (Int) -> Unit,
    onAddBooks: () -> Unit
) {
    val context = LocalContext.current
    val viewModel: ReadingListDetailViewModel = viewModel(
        factory = ReadingListDetailViewModel.factory(
            listKey,
            context.applicationContext as android.app.Application
        )
    )
    val state by viewModel.state.collectAsState()
    val snackbarHostState = remember { SnackbarHostState() }
    var reorderMode by remember { mutableStateOf(false) }
    var draftItems by remember { mutableStateOf<List<ReadingListItemResponse>>(emptyList()) }

    LaunchedEffect(Unit) { viewModel.load() }

    val lifecycleOwner = LocalLifecycleOwner.current
    var firstResume by remember { mutableStateOf(true) }
    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) {
                if (firstResume) {
                    firstResume = false
                } else {
                    viewModel.load()
                }
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    LaunchedEffect(state.list?.items) {
        if (!reorderMode) {
            draftItems = state.list?.items ?: emptyList()
        }
    }

    LaunchedEffect(state.deleted) {
        if (state.deleted) onBack()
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
                    state.list?.title ?: "Daftar Bacaan",
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.Bold,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f)
                )
                if (state.list?.isOwner == true) {
                    IconButton(onClick = viewModel::delete) {
                        Icon(
                            Icons.Default.Delete,
                            contentDescription = "Hapus daftar",
                            tint = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                }
            }
        }
    ) { padding ->
        when {
            state.loading && state.list == null -> {
                Box(
                    modifier = Modifier
                        .fillMaxSize()
                        .padding(padding),
                    contentAlignment = Alignment.Center
                ) { CircularProgressIndicator(color = Primary) }
            }

            state.list == null -> {
                Box(modifier = Modifier.padding(padding)) {
                    SocialErrorState(
                        message = state.error ?: "Daftar tidak ditemukan",
                        onRetry = { viewModel.load() }
                    )
                }
            }

            else -> {
                val list = state.list!!
                LazyColumn(
                    modifier = Modifier
                        .fillMaxSize()
                        .padding(padding)
                ) {
                    item {
                        Column(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(horizontal = 16.dp, vertical = 12.dp)
                        ) {
                            Text(
                                list.title,
                                style = MaterialTheme.typography.titleLarge,
                                fontWeight = FontWeight.Bold
                            )
                            Text(
                                text = buildString {
                                    append(list.owner?.displayName ?: "Anda")
                                    append(" · ")
                                    append(list.itemsCount)
                                    append(" buku")
                                },
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                            if (!list.description.isNullOrBlank()) {
                                Spacer(modifier = Modifier.height(6.dp))
                                Text(list.description, style = MaterialTheme.typography.bodyMedium)
                            }

                            Spacer(modifier = Modifier.height(10.dp))

                            Row(
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                Icon(
                                    Icons.Default.Public,
                                    contentDescription = null,
                                    modifier = Modifier.size(14.dp),
                                    tint = MaterialTheme.colorScheme.onSurfaceVariant
                                )
                                Text(
                                    list.visibility.replaceFirstChar { it.uppercase() },
                                    style = MaterialTheme.typography.labelSmall,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant
                                )
                            }

                            if (!list.isOwner) {
                                Spacer(modifier = Modifier.height(10.dp))
                                Text(
                                    "Gunakan daftar ini sebagai referensi bacaan.",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant
                                )
                            } else {
                                Spacer(modifier = Modifier.height(10.dp))
                                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    Button(
                                        onClick = onAddBooks,
                                        colors = ButtonDefaults.buttonColors(containerColor = Primary)
                                    ) {
                                        Icon(
                                            Icons.Default.Add,
                                            contentDescription = null,
                                            modifier = Modifier.size(16.dp)
                                        )
                                        Spacer(modifier = Modifier.width(6.dp))
                                        Text("Tambah Buku")
                                    }

                                    if (list.items.size > 1) {
                                        OutlinedButton(
                                            onClick = {
                                                if (reorderMode) {
                                                    viewModel.reorder(draftItems)
                                                    reorderMode = false
                                                } else {
                                                    draftItems = list.items
                                                    reorderMode = true
                                                }
                                            },
                                            enabled = !state.busy
                                        ) {
                                            Icon(
                                                Icons.Default.Sort,
                                                contentDescription = null,
                                                modifier = Modifier.size(16.dp)
                                            )
                                            Spacer(modifier = Modifier.width(6.dp))
                                            Text(if (reorderMode) "Simpan Urutan" else "Atur Urutan")
                                        }
                                    }
                                }
                            }

                            Spacer(modifier = Modifier.height(8.dp))
                            HorizontalDivider()
                        }
                    }

                    if (list.items.isEmpty()) {
                        item {
                            Text(
                                "Daftar ini belum berisi buku.",
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant,
                                modifier = Modifier.padding(24.dp)
                            )
                        }
                    } else {
                        val visibleItems = if (reorderMode) draftItems else list.items

                        items(visibleItems, key = { it.book?.id ?: it.position }) { item ->
                            val index = visibleItems.indexOfFirst { it.book?.id == item.book?.id }

                            ListItemRow(
                                item = item,
                                canRemove = list.isOwner && !reorderMode,
                                onOpen = { item.book?.id?.let(onOpenBook) },
                                onRemove = { item.book?.id?.let(viewModel::removeBook) },
                                reorder = if (reorderMode) {
                                    {
                                        val mutable = draftItems.toMutableList()
                                        if (index > 0) {
                                            val moved = mutable.removeAt(index)
                                            mutable.add(index - 1, moved)
                                            draftItems = mutable
                                        }
                                    } to {
                                        val mutable = draftItems.toMutableList()
                                        if (index < mutable.size - 1) {
                                            val moved = mutable.removeAt(index)
                                            mutable.add(index + 1, moved)
                                            draftItems = mutable
                                        }
                                    }
                                } else {
                                    null
                                }
                            )
                            HorizontalDivider(modifier = Modifier.padding(start = 56.dp))
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun ListItemRow(
    item: ReadingListItemResponse,
    canRemove: Boolean,
    onOpen: () -> Unit,
    onRemove: () -> Unit,
    reorder: Pair<() -> Unit, () -> Unit>? = null
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clickable(onClick = onOpen)
            .padding(horizontal = 16.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Text(
            "${item.position + 1}",
            style = MaterialTheme.typography.labelMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )

        Box(
            modifier = Modifier
                .size(44.dp, 60.dp)
                .clip(RoundedCornerShape(6.dp))
                .background(MaterialTheme.colorScheme.surfaceVariant)
        ) {
            AsyncImage(
                model = item.book?.coverUrl ?: item.book?.cover,
                contentDescription = item.book?.title,
                modifier = Modifier.fillMaxSize(),
                contentScale = ContentScale.Crop
            )
        }

        Column(modifier = Modifier.weight(1f)) {
            Text(
                item.book?.title ?: "-",
                style = MaterialTheme.typography.titleSmall,
                fontWeight = FontWeight.SemiBold,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis
            )
            Text(
                item.book?.author ?: "",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
            if (!item.note.isNullOrBlank()) {
                Text(
                    item.note,
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }

        if (reorder != null) {
            Column {
                IconButton(onClick = reorder.first) {
                    Icon(Icons.Default.ArrowUpward, contentDescription = "Naikkan")
                }
                IconButton(onClick = reorder.second) {
                    Icon(Icons.Default.ArrowDownward, contentDescription = "Turunkan")
                }
            }
        } else if (canRemove) {
            IconButton(onClick = onRemove) {
                Icon(
                    Icons.Default.Delete,
                    contentDescription = "Hapus buku",
                    tint = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }
    }
}
