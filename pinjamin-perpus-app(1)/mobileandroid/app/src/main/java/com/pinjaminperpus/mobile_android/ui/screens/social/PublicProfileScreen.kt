package com.pinjaminperpus.mobile_android.ui.screens.social

import android.app.Application
import android.content.Intent
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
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
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.horizontalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.outlined.IosShare
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.MoreHoriz
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfAvatar
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfBookTile
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfButton
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfButtonStyle
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfChip
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfColors
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfCoverFan
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfEmptyState
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfFormat
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfRow
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfSkeletonBox
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfStatStrip
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfTabStrip
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfText
import com.pinjaminperpus.mobile_android.ui.viewmodel.ProfileTabsViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.PublicProfileViewModel

/**
 * Profil pembaca lain — frame 07–09 prototipe.
 *
 * Sumber nyata:
 * - `GET mobile/social/profiles/{username}` → SocialProfileResponse (termasuk
 *   relationship: following/requested/followedBy, tabs, capabilities.canFollow)
 * - `POST/DELETE mobile/social/profiles/{username}/follow`
 * - `POST/DELETE mobile/social/mutes`, `POST/DELETE mobile/social/blocks`
 * - tab Buku Saya / Rating / Koleksi memakai endpoint yang sama dengan profil sendiri
 */
@OptIn(ExperimentalFoundationApi::class, androidx.compose.material3.ExperimentalMaterial3Api::class)
@Composable
fun PublicProfileScreen(
    username: String,
    onBack: () -> Unit,
    onEditProfile: () -> Unit,
    onFollowers: (String) -> Unit,
    onFollowing: (String) -> Unit,
    onBlocked: () -> Unit,
    onOpenBook: (Int) -> Unit = {}
) {
    val context = LocalContext.current
    val application = context.applicationContext as Application
    val viewModel: PublicProfileViewModel = viewModel(factory = PublicProfileViewModel.factory(username, application))
    val tabsViewModel: ProfileTabsViewModel = viewModel(
        key = "public-tabs-$username",
        factory = ProfileTabsViewModel.factory(username, application)
    )

    val state by viewModel.state.collectAsState()
    val tabsState by tabsViewModel.state.collectAsState()
    val profile = state.profile
    val relationship = profile?.relationship

    var selectedTab by remember { mutableIntStateOf(0) }
    var selectedChip by remember { mutableStateOf(ProfFormat.STATUS_ALL) }
    var showMore by remember { mutableStateOf(false) }

    LaunchedEffect(username) {
        viewModel.load()
        tabsViewModel.load()
    }

    fun share() {
        val text = "${profile?.displayName ?: username} (@${profile?.username ?: username}) di PinjamIn Perpus"
        val intent = Intent(Intent.ACTION_SEND).apply {
            type = "text/plain"
            putExtra(Intent.EXTRA_TEXT, text)
        }
        context.startActivity(Intent.createChooser(intent, "Bagikan profil"))
    }

    val lockedByPrivacy = profile != null &&
        profile.profileVisibility == "private" &&
        relationship?.following != true

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(ProfColors.Bg)
            .statusBarsPadding()
    ) {
        // ---- Bar: kembali / @username / bagikan / lainnya ----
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
            Text(
                "@${profile?.username ?: username}",
                style = ProfText.BarTitle,
                modifier = Modifier.weight(1f),
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
            IconButton(onClick = { share() }) {
                Icon(Icons.Outlined.IosShare, contentDescription = "Bagikan profil", tint = ProfColors.Body, modifier = Modifier.size(22.dp))
            }
            IconButton(onClick = { showMore = true }, enabled = profile != null) {
                Icon(Icons.Outlined.MoreHoriz, contentDescription = "Opsi lainnya", tint = ProfColors.Body, modifier = Modifier.size(22.dp))
            }
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))

        when {
            state.loading && profile == null -> Column(Modifier.padding(16.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    ProfSkeletonBox(height = 76.dp, modifier = Modifier.size(76.dp), corner = 38.dp)
                    Spacer(Modifier.width(16.dp))
                    Column {
                        ProfSkeletonBox(height = 22.dp, modifier = Modifier.width(170.dp))
                        Spacer(Modifier.height(8.dp))
                        ProfSkeletonBox(height = 14.dp, modifier = Modifier.width(100.dp))
                    }
                }
            }

            profile == null -> ProfEmptyState(
                title = "Profil tidak ditemukan",
                body = state.error ?: "Pengguna ini mungkin sudah tidak aktif atau memblokir akunmu.",
                actionLabel = "Coba Lagi",
                onAction = { viewModel.load() }
            )

            else -> LazyColumn(Modifier.fillMaxSize()) {
                item(key = "header") {
                    Column(Modifier.padding(start = 16.dp, end = 16.dp, top = 20.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            ProfAvatar(
                                displayName = profile.displayName,
                                avatarUrl = profile.avatarUrl,
                                size = 76.dp,
                                seed = profile.username
                            )
                            Spacer(Modifier.width(16.dp))
                            Column(Modifier.weight(1f)) {
                                Text(
                                    profile.displayName,
                                    style = ProfText.DisplayName,
                                    maxLines = 2,
                                    overflow = TextOverflow.Ellipsis
                                )
                                Text("@${profile.username}", style = ProfText.Handle, maxLines = 1)
                            }
                        }

                        if (!profile.bio.isNullOrBlank()) {
                            Spacer(Modifier.height(14.dp))
                            Text(profile.bio, style = ProfText.Bio, maxLines = 3, overflow = TextOverflow.Ellipsis)
                        }

                        Spacer(Modifier.height(18.dp))
                        ProfStatStrip(
                            books = profile.stats.booksRead,
                            followers = profile.stats.followers,
                            following = profile.stats.following,
                            onBooks = { selectedTab = 0 },
                            onFollowers = { onFollowers(profile.username) },
                            onFollowing = { onFollowing(profile.username) }
                        )
                        Spacer(Modifier.height(18.dp))

                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            FollowActionButton(
                                profile = profile,
                                busy = state.actionBusy,
                                modifier = Modifier.weight(1f),
                                onFollow = { viewModel.toggleFollow() }
                            )
                            ProfButton(
                                label = "Bagikan Profil",
                                onClick = { share() },
                                modifier = Modifier.weight(1f),
                                style = ProfButtonStyle.Outline
                            )
                        }
                        Spacer(Modifier.height(24.dp))
                    }
                }

                stickyHeader(key = "tabs") {
                    Column(Modifier.background(ProfColors.Bg)) {
                        val labels = listOf("Buku Saya", "Rating", "Koleksi")
                        val allowed = listOf(
                            profile.tabs.books,
                            profile.tabs.ratings,
                            profile.tabs.lists
                        )
                        ProfTabStrip(
                            labels = labels.mapIndexed { index, label -> if (allowed[index]) label else "—" },
                            selected = selectedTab,
                            onSelect = { if (allowed[it]) selectedTab = it }
                        )
                        Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))
                    }
                }

                if (lockedByPrivacy) {
                    item(key = "private") {
                        ProfEmptyState(
                            title = "Akun ini privat",
                            body = "Buku, rating, dan koleksi ${profile.displayName} hanya terlihat oleh " +
                                "pengikut yang disetujui. Kirim permintaan untuk melihatnya.",
                            icon = Icons.Outlined.Lock
                        )
                    }
                } else {
                    when (selectedTab) {
                        1 -> {
                            item(key = "rating-info") {
                                Text(
                                    if (tabsState.ratingsItems.isEmpty()) "Belum ada buku yang diberi rating"
                                    else "${tabsState.ratingsItems.size} buku diberi rating · urut dari tertinggi",
                                    style = ProfText.Meta,
                                    modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 14.dp)
                                )
                            }
                            if (tabsState.ratingsLocked) {
                                item(key = "rating-locked") {
                                    ProfEmptyState(
                                        title = "Rating tidak ditampilkan",
                                        body = "${profile.displayName} hanya membagikan rating kepada pengikutnya. " +
                                            "Ikuti akun ini untuk melihatnya, jika ia mengizinkan.",
                                        icon = Icons.Outlined.Lock
                                    )
                                }
                            } else if (tabsState.ratingsItems.isEmpty()) {
                                item(key = "rating-empty") {
                                    ProfEmptyState(
                                        title = "Belum ada rating",
                                        body = "Rating yang dibagikan pemilik akun akan muncul di sini."
                                    )
                                }
                            } else {
                                items(tabsState.ratingsItems.chunked(3)) { row ->
                                    Row(
                                        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp),
                                        horizontalArrangement = Arrangement.spacedBy(12.dp)
                                    ) {
                                        row.forEach { item ->
                                            Box(Modifier.weight(1f)) {
                                                ProfBookTile(
                                                    title = item.book?.title,
                                                    author = item.book?.author,
                                                    coverUrl = item.book?.coverUrl ?: item.book?.cover,
                                                    rating = item.rating,
                                                    onClick = { item.book?.id?.let(onOpenBook) }
                                                )
                                            }
                                        }
                                        repeat(3 - row.size) { Spacer(Modifier.weight(1f)) }
                                    }
                                }
                            }
                        }

                        2 -> {
                            item(key = "lists-info") {
                                Text(
                                    if (profile.stats.lists > 0) "${profile.stats.lists} koleksi tematik"
                                    else "Belum ada koleksi tematik",
                                    style = ProfText.Meta,
                                    modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 16.dp)
                                )
                            }
                            if (tabsState.listsItems.isEmpty()) {
                                item(key = "lists-empty") {
                                    ProfEmptyState(
                                        title = "Koleksi tidak ditampilkan",
                                        body = "Koleksi tematik pemilik akun hanya terlihat oleh pengikut yang disetujui."
                                    )
                                }
                            } else {
                                items(tabsState.listsItems.chunked(2)) { row ->
                                    Row(
                                        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp),
                                        horizontalArrangement = Arrangement.spacedBy(12.dp)
                                    ) {
                                        row.forEach { list ->
                                            Column(Modifier.weight(1f)) {
                                                ProfCoverFan(coverUrls = list.coverUrls, seed = list.slug)
                                                Spacer(Modifier.height(10.dp))
                                                Text(list.title, style = ProfText.ListTitle, maxLines = 2, overflow = TextOverflow.Ellipsis)
                                                Text("${list.itemsCount} buku", style = ProfText.Meta)
                                            }
                                        }
                                        if (row.size == 1) Spacer(Modifier.weight(1f))
                                    }
                                }
                            }
                        }

                        else -> {
                            item(key = "chips") {
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .horizontalScroll(rememberScrollState())
                                        .padding(horizontal = 16.dp, vertical = 14.dp),
                                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                                ) {
                                    ProfFormat.collectionChips.forEach { (key, label) ->
                                        ProfChip(label = label, active = key == selectedChip, onClick = { selectedChip = key })
                                    }
                                }
                            }
                            val filtered = tabsState.collectionItems.filter { entry ->
                                when (selectedChip) {
                                    ProfFormat.STATUS_ALL -> true
                                    ProfFormat.STATUS_FAVORITE -> entry.isFavorite
                                    else -> entry.status == selectedChip
                                }
                            }
                            if (tabsState.collectionLocked) {
                                item(key = "books-locked") {
                                    ProfEmptyState(
                                        title = "Buku Saya tidak ditampilkan",
                                        body = "Pemilik akun membatasi Buku Saya untuk pengikut yang disetujui.",
                                        icon = Icons.Outlined.Lock
                                    )
                                }
                            } else if (filtered.isEmpty()) {
                                item(key = "books-empty") {
                                    ProfEmptyState(
                                        title = "Belum ada buku",
                                        body = "Buku yang disimpan pemilik akun akan muncul di sini."
                                    )
                                }
                            } else {
                                items(filtered.chunked(3)) { row ->
                                    Row(
                                        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp),
                                        horizontalArrangement = Arrangement.spacedBy(12.dp)
                                    ) {
                                        row.forEach { entry ->
                                            Box(Modifier.weight(1f)) {
                                                ProfBookTile(
                                                    title = entry.book?.title,
                                                    author = entry.book?.author,
                                                    coverUrl = entry.book?.coverUrl ?: entry.book?.cover,
                                                    status = entry.status,
                                                    favorite = entry.isFavorite,
                                                    onClick = { entry.book?.id?.let(onOpenBook) }
                                                )
                                            }
                                        }
                                        repeat(3 - row.size) { Spacer(Modifier.weight(1f)) }
                                    }
                                }
                            }
                        }
                    }
                }

                item(key = "space") { Spacer(Modifier.height(24.dp)) }
            }
        }
    }

    if (showMore && profile != null) {
        ModalBottomSheet(
            onDismissRequest = { showMore = false },
            containerColor = ProfColors.White
        ) {
            Column(Modifier.padding(bottom = 24.dp)) {
                ProfRow(
                    title = if (relationship?.muted == true) "Aktifkan notifikasi akun ini" else "Senyapkan akun ini",
                    showChevron = false,
                    divider = false,
                    onClick = {
                        showMore = false
                        viewModel.toggleMute()
                    }
                )
                ProfRow(
                    title = if (relationship?.blocked == true) "Buka blokir" else "Blokir akun ini",
                    danger = true,
                    showChevron = false,
                    onClick = {
                        showMore = false
                        if (relationship?.blocked == true) onBlocked() else viewModel.block()
                    }
                )
            }
        }
    }

    if (state.blocked) {
        LaunchedEffect(state.blocked) { onBack() }
    }
    if (profile?.isSelf == true) {
        LaunchedEffect(profile.isSelf) { onEditProfile() }
    }
}

@Composable
private fun FollowActionButton(
    profile: com.pinjaminperpus.mobile_android.data.remote.response.SocialProfileResponse,
    busy: Boolean,
    modifier: Modifier = Modifier,
    onFollow: () -> Unit
) {
    val relationship = profile.relationship
    when {
        relationship?.following == true -> ProfButton(
            label = "Mengikuti",
            onClick = onFollow,
            modifier = modifier,
            style = ProfButtonStyle.Outline,
            enabled = !busy,
            icon = Icons.Filled.Check
        )

        relationship?.requested == true -> ProfButton(
            label = "Diminta",
            onClick = {},
            modifier = modifier,
            style = ProfButtonStyle.PrimaryTint,
            enabled = false
        )

        else -> ProfButton(
            label = if (profile.profileVisibility == "private") "Minta Mengikuti" else "+ Ikuti",
            onClick = onFollow,
            modifier = modifier,
            style = ProfButtonStyle.SolidGreen,
            enabled = !busy && profile.capabilities.canFollow
        )
    }
}
