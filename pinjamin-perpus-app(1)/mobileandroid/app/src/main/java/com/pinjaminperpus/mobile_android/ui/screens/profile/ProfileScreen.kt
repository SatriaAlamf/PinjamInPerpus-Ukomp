package com.pinjaminperpus.mobile_android.ui.screens.profile

import android.content.Intent
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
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
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Explore
import androidx.compose.material.icons.outlined.IosShare
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.PhotoCamera
import androidx.compose.material.icons.outlined.PersonSearch
import androidx.compose.material.icons.outlined.Public
import androidx.compose.material.icons.outlined.Settings
import androidx.compose.material.icons.outlined.Tune
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionEntryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ProfileRatingResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialProfileResponse
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfButton
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfButtonStyle
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfChip
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfColors
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfCover
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfCoverFan
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfEmptyState
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfFormat
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfSkeletonBox
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfText
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfAvatar
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfBookTile
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfStatStrip
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfTabStrip
import com.pinjaminperpus.mobile_android.ui.viewmodel.PrivacySettingsViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.ProfileTabsViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialProfileViewModel

private const val TAB_BOOKS = 0
private const val TAB_RATINGS = 1
private const val TAB_LISTS = 2

/**
 * Profil sendiri — desain "Profil Saya" (frame 02–05 prototipe).
 *
 * Sumber data nyata:
 * - `GET mobile/social/profile/me`  → SocialProfileResponse (nama, @username, bio, avatar,
 *   statistik Buku/Pengikut/Mengikuti, tab yang boleh dilihat)
 * - `GET mobile/social/profiles/me/collection` → CollectionEntryResponse (tab Buku Saya)
 * - `GET mobile/social/profiles/me/ratings`    → ProfileRatingResponse (tab Rating)
 * - `GET mobile/social/lists`                  → ReadingListResponse (tab Koleksi)
 * - `GET mobile/social/privacy`                → label "Terlihat: …" pada tab Rating
 */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun ProfileScreen(
    onOpenSettings: () -> Unit,
    onEditProfile: () -> Unit,
    onOpenFollowers: (String) -> Unit,
    onOpenFollowing: (String) -> Unit,
    onOpenBook: (Int) -> Unit,
    onOpenLists: () -> Unit,
    onOpenList: (String) -> Unit,
    onOpenExplore: () -> Unit,
    onOpenModeration: () -> Unit = {},
    onOpenSearch: () -> Unit = {},
    profileViewModel: SocialProfileViewModel = viewModel(factory = SocialProfileViewModel.factory(androidx.compose.ui.platform.LocalContext.current.applicationContext as android.app.Application)),
    tabsViewModel: ProfileTabsViewModel = viewModel(factory = ProfileTabsViewModel.factory(null, androidx.compose.ui.platform.LocalContext.current.applicationContext as android.app.Application)),
    privacyViewModel: PrivacySettingsViewModel = viewModel(factory = PrivacySettingsViewModel.factory(androidx.compose.ui.platform.LocalContext.current.applicationContext as android.app.Application))
) {
    val context = LocalContext.current
    val profileState by profileViewModel.state.collectAsState()
    val tabsState by tabsViewModel.state.collectAsState()
    val privacyState by privacyViewModel.state.collectAsState()

    var selectedTab by remember { mutableIntStateOf(TAB_BOOKS) }
    var bioExpanded by remember { mutableStateOf(false) }
    var selectedChip by remember { mutableStateOf(ProfFormat.STATUS_ALL) }

    LaunchedEffect(Unit) {
        profileViewModel.load()
        tabsViewModel.load()
        privacyViewModel.load()
    }

    val profile = profileState.profile
    val username = profile?.username.orEmpty()

    fun shareProfile() {
        val text = buildString {
            append(profile?.displayName ?: "Profil")
            if (username.isNotBlank()) append(" (@$username)")
            append(" di PinjamIn Perpus")
        }
        val intent = Intent(Intent.ACTION_SEND).apply {
            type = "text/plain"
            putExtra(Intent.EXTRA_TEXT, text)
        }
        context.startActivity(Intent.createChooser(intent, "Bagikan profil"))
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(ProfColors.Bg)
            .statusBarsPadding()
    ) {
        // ---- Bar judul 64dp ----
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .height(64.dp)
                .background(ProfColors.Bg)
                .padding(start = 16.dp, end = 4.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text("Profil", style = ProfText.HeaderTitle, modifier = Modifier.weight(1f))
            IconButton(onClick = onOpenSearch) {
                Icon(
                    Icons.Outlined.PersonSearch,
                    contentDescription = "Cari pembaca",
                    tint = ProfColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
            IconButton(onClick = { shareProfile() }, enabled = profile != null) {
                Icon(
                    Icons.Outlined.IosShare,
                    contentDescription = "Bagikan profil",
                    tint = ProfColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
            IconButton(onClick = onOpenSettings) {
                Icon(
                    Icons.Outlined.Tune,
                    contentDescription = "Pengaturan",
                    tint = ProfColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))

        when {
            profileState.loading && profile == null -> ProfileSkeleton()

            profileState.error != null && profile == null -> {
                Column(
                    Modifier.fillMaxSize(),
                    horizontalAlignment = Alignment.CenterHorizontally,
                    verticalArrangement = Arrangement.Center
                ) {
                    ProfEmptyState(
                        title = "Profil tidak dapat dimuat",
                        body = profileState.error ?: "Periksa koneksi lalu coba lagi.",
                        actionLabel = "Coba Lagi",
                        onAction = { profileViewModel.load() }
                    )
                }
            }

            profile == null -> ProfileSkeleton()

            else -> {
                LazyColumn(
                    state = rememberLazyListState(),
                    modifier = Modifier.fillMaxSize(),
                    contentPadding = androidx.compose.foundation.layout.PaddingValues(bottom = 88.dp)
                ) {
                    item(key = "header") {
                        ProfileHeaderBlock(
                            profile = profile,
                            bioExpanded = bioExpanded,
                            onToggleBio = { bioExpanded = !bioExpanded },
                            onEditProfile = onEditProfile,
                            onShare = { shareProfile() },
                            onFollowers = { onOpenFollowers(username) },
                            onFollowing = { onOpenFollowing(username) },
                            onModeration = onOpenModeration
                        )
                    }

                    stickyHeader(key = "tabs") {
                        Column(Modifier.background(ProfColors.Bg)) {
                            ProfTabStrip(
                                labels = listOf("Buku Saya", "Rating", "Koleksi"),
                                selected = selectedTab,
                                onSelect = { selectedTab = it }
                            )
                            Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))
                        }
                    }

                    when (selectedTab) {
                        TAB_RATINGS -> ratingsSection(
                            state = tabsState,
                            visibility = privacyState.settings?.ratingsVisibility,
                            isSelf = profile.isSelf,
                            onOpenBook = onOpenBook,
                            onLoadMore = { tabsViewModel.loadMoreRatings() }
                        )

                        TAB_LISTS -> listsSection(
                            state = tabsState,
                            total = profile.stats.lists,
                            isSelf = profile.isSelf,
                            onOpenLists = onOpenLists,
                            onOpenList = onOpenList,
                            onLoadMore = { tabsViewModel.loadMoreLists() }
                        )

                        else -> booksSection(
                            state = tabsState,
                            selectedChip = selectedChip,
                            onSelectChip = { selectedChip = it },
                            onOpenBook = onOpenBook,
                            onOpenExplore = onOpenExplore,
                            onLoadMore = { tabsViewModel.loadMoreCollection() }
                        )
                    }

                    item(key = "bottom-space") { Spacer(Modifier.height(24.dp)) }
                }
            }
        }
    }
}

@Composable
private fun ProfileHeaderBlock(
    profile: SocialProfileResponse,
    bioExpanded: Boolean,
    onToggleBio: () -> Unit,
    onEditProfile: () -> Unit,
    onShare: () -> Unit,
    onFollowers: () -> Unit,
    onFollowing: () -> Unit,
    onModeration: () -> Unit
) {
    Column(Modifier.padding(start = 16.dp, end = 16.dp, top = 20.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box {
                ProfAvatar(
                    displayName = profile.displayName,
                    avatarUrl = profile.avatarUrl,
                    size = 76.dp,
                    seed = profile.username
                )
                // Tombol kamera pada avatar (klik → Edit Profil → Ubah foto)
                Box(
                    modifier = Modifier
                        .align(Alignment.BottomEnd)
                        .size(28.dp)
                        .clip(CircleShape)
                        .background(ProfColors.Green)
                        .border(2.dp, ProfColors.Bg, CircleShape)
                        .clickableNoRipple(onEditProfile),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        Icons.Outlined.PhotoCamera,
                        contentDescription = "Ubah foto profil",
                        tint = ProfColors.White,
                        modifier = Modifier.size(14.dp)
                    )
                }
            }
            Spacer(Modifier.width(16.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    profile.displayName,
                    style = ProfText.DisplayName,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                Spacer(Modifier.height(2.dp))
                Text("@${profile.username}", style = ProfText.Handle, maxLines = 1)
            }
        }

        if (!profile.bio.isNullOrBlank()) {
            Spacer(Modifier.height(14.dp))
            Text(
                profile.bio,
                style = ProfText.Bio,
                maxLines = if (bioExpanded) Int.MAX_VALUE else 2,
                overflow = TextOverflow.Ellipsis
            )
            if (profile.bio.length > 90) {
                Text(
                    if (bioExpanded) "Sembunyikan" else "Lihat selengkapnya",
                    style = ProfText.Link,
                    modifier = Modifier
                        .padding(top = 4.dp, bottom = 2.dp)
                        .clickableNoRipple(onToggleBio)
                )
            }
        }

        if (profile.profileVisibility == "private") {
            Spacer(Modifier.height(6.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(
                    Icons.Outlined.Lock,
                    contentDescription = null,
                    tint = ProfColors.Muted,
                    modifier = Modifier.size(13.dp)
                )
                Spacer(Modifier.width(4.dp))
                Text("Akun privat", style = ProfText.Meta)
            }
        }

        Spacer(Modifier.height(18.dp))
        ProfStatStrip(
            books = profile.stats.booksRead,
            followers = profile.stats.followers,
            following = profile.stats.following,
            onBooks = {},
            onFollowers = onFollowers,
            onFollowing = onFollowing
        )
        Spacer(Modifier.height(18.dp))

        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            ProfButton(
                label = "Edit Profil",
                onClick = onEditProfile,
                modifier = Modifier.weight(1f),
                style = ProfButtonStyle.PrimaryTint
            )
            ProfButton(
                label = "Bagikan Profil",
                onClick = onShare,
                modifier = Modifier.weight(1f),
                style = ProfButtonStyle.Outline
            )
        }

        if (profile.capabilities.canModerate) {
            Spacer(Modifier.height(8.dp))
            ProfButton(
                label = "Status Moderasi",
                onClick = onModeration,
                modifier = Modifier.fillMaxWidth(),
                style = ProfButtonStyle.Outline
            )
        }

        Spacer(Modifier.height(24.dp))
    }
}

// ==================== TAB BUKU SAYA ====================

private fun androidx.compose.foundation.lazy.LazyListScope.booksSection(
    state: com.pinjaminperpus.mobile_android.ui.viewmodel.ProfileTabsUiState,
    selectedChip: String,
    onSelectChip: (String) -> Unit,
    onOpenBook: (Int) -> Unit,
    onOpenExplore: () -> Unit,
    onLoadMore: () -> Unit
) {
    item(key = "chips") {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .horizontalScroll(rememberScrollState())
                .padding(horizontal = 16.dp, vertical = 14.dp),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            ProfFormat.collectionChips.forEach { (key, label) ->
                ProfChip(label = label, active = key == selectedChip, onClick = { onSelectChip(key) })
            }
        }
    }

    if (state.collectionLoading && state.collectionItems.isEmpty()) {
        items(2) { SkeletonGrid() }
        return
    }

    if (state.collectionLocked) {
        item(key = "locked") {
            ProfEmptyState(
                title = "Buku Saya tidak ditampilkan",
                body = "Pemilik akun membatasi Buku Saya untuk pengikut yang disetujui.",
                icon = Icons.Outlined.Lock
            )
        }
        return
    }

    val filtered = state.collectionItems.filter { entry ->
        when (selectedChip) {
            ProfFormat.STATUS_ALL -> true
            ProfFormat.STATUS_FAVORITE -> entry.isFavorite
            else -> entry.status == selectedChip
        }
    }

    if (filtered.isEmpty()) {
        item(key = "empty") {
            if (state.collectionItems.isEmpty()) {
                ProfEmptyState(
                    title = "Buku Saya masih kosong",
                    body = "Simpan buku yang ingin, sedang, atau sudah kamu baca. Status ini terpisah dari peminjaman di perpustakaan.",
                    actionLabel = "Cari Buku di Jelajah",
                    onAction = onOpenExplore
                )
            } else {
                ProfEmptyState(
                    title = "Belum ada buku di filter ini",
                    body = "Coba pilih status lain atau simpan buku baru ke Buku Saya.",
                    actionLabel = "Lihat Semua",
                    onAction = { onSelectChip(ProfFormat.STATUS_ALL) }
                )
            }
        }
        return
    }

    addGrid(of = filtered, columns = 3) { entry ->
        ProfBookTile(
            title = entry.book?.title,
            author = entry.book?.author,
            coverUrl = entry.book?.coverUrl ?: entry.book?.cover,
            status = entry.status,
            favorite = entry.isFavorite,
            onClick = { entry.book?.id?.let(onOpenBook) }
        )
    }

    if (state.collectionPage < state.collectionLastPage) {
        item(key = "more") {
            Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
                ProfButton(label = "Muat lebih banyak", onClick = onLoadMore, style = ProfButtonStyle.Outline)
            }
        }
    }
}

// ==================== TAB RATING ====================

private fun androidx.compose.foundation.lazy.LazyListScope.ratingsSection(
    state: com.pinjaminperpus.mobile_android.ui.viewmodel.ProfileTabsUiState,
    visibility: String?,
    isSelf: Boolean,
    onOpenBook: (Int) -> Unit,
    onLoadMore: () -> Unit
) {
    item(key = "rating-info") {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 14.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                if (state.ratingsItems.isEmpty()) "Belum ada buku yang diberi rating"
                else "${state.ratingsItems.size} buku diberi rating · urut dari tertinggi",
                style = ProfText.Meta,
                modifier = Modifier.weight(1f)
            )
            if (isSelf && visibility != null) {
                Icon(
                    if (visibility == "public") Icons.Outlined.Public else Icons.Outlined.Lock,
                    contentDescription = null,
                    tint = ProfColors.GreenText,
                    modifier = Modifier.size(12.dp)
                )
                Spacer(Modifier.width(5.dp))
                Text(
                    "Terlihat: ${ProfFormat.visibilityLabel(visibility)}",
                    style = ProfText.Meta.copy(
                        fontWeight = androidx.compose.ui.text.font.FontWeight.Bold,
                        color = ProfColors.GreenText
                    )
                )
            }
        }
    }

    if (state.ratingsLoading && state.ratingsItems.isEmpty()) {
        items(2) { SkeletonGrid() }
        return
    }

    if (state.ratingsLocked) {
        item(key = "locked") {
            ProfEmptyState(
                title = "Rating tidak ditampilkan",
                body = "Rating hanya dibagikan kepada pengikut. Ikuti akun ini untuk melihatnya, jika ia mengizinkan.",
                icon = Icons.Outlined.Lock
            )
        }
        return
    }

    if (state.ratingsItems.isEmpty()) {
        item(key = "empty") {
            ProfEmptyState(
                title = "Belum ada rating",
                body = "Beri rating buku yang sudah kamu baca — rating muncul di sini dan bisa dilihat pengikutmu.",
                icon = Icons.Outlined.Explore
            )
        }
        return
    }

    addGrid(of = state.ratingsItems, columns = 3) { item ->
        ProfBookTile(
            title = item.book?.title,
            author = item.book?.author,
            coverUrl = item.book?.coverUrl ?: item.book?.cover,
            rating = item.rating,
            onClick = { item.book?.id?.let(onOpenBook) }
        )
    }

    if (state.ratingsPage < state.ratingsLastPage) {
        item(key = "more-ratings") {
            Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
                ProfButton(label = "Muat lebih banyak", onClick = onLoadMore, style = ProfButtonStyle.Outline)
            }
        }
    }
}

// ==================== TAB KOLEKSI ====================

private fun androidx.compose.foundation.lazy.LazyListScope.listsSection(
    state: com.pinjaminperpus.mobile_android.ui.viewmodel.ProfileTabsUiState,
    total: Int,
    isSelf: Boolean,
    onOpenLists: () -> Unit,
    onOpenList: (String) -> Unit,
    onLoadMore: () -> Unit
) {
    item(key = "lists-info") {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 16.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                if (total > 0) "$total koleksi tematik" else "Belum ada koleksi tematik",
                style = ProfText.Meta,
                modifier = Modifier.weight(1f)
            )
            if (isSelf) {
                ProfButton(
                    label = "Buat Koleksi",
                    onClick = onOpenLists,
                    style = ProfButtonStyle.Outline,
                    icon = Icons.Outlined.Add
                )
            }
        }
    }

    if (state.listsLoading && state.listsItems.isEmpty()) {
        items(2) { SkeletonListCards() }
        return
    }

    if (state.listsLocked) {
        item(key = "locked") {
            ProfEmptyState(
                title = "Koleksi tidak ditampilkan",
                body = "Koleksi tematik pemilik akun hanya terlihat oleh pengikut yang disetujui.",
                icon = Icons.Outlined.Lock
            )
        }
        return
    }

    if (state.listsItems.isEmpty()) {
        item(key = "empty") {
            ProfEmptyState(
                title = "Belum ada koleksi",
                body = "Koleksi tematik mengelompokkan buku, misalnya “Buku yang Mengubah Perspektif”. Buat koleksi pertamamu.",
                actionLabel = if (isSelf) "Buat Koleksi" else null,
                onAction = if (isSelf) onOpenLists else null
            )
        }
        return
    }

    items(state.listsItems.chunked(2), key = { row -> "lrow-${row.first().id}" }) { row ->
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 12.dp),
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            row.forEach { list ->
                ListCard(
                    list = list,
                    modifier = Modifier.weight(1f),
                    onClick = { onOpenList(list.slug) }
                )
            }
            if (row.size == 1) Spacer(Modifier.weight(1f))
        }
    }

    if (state.listsPage < state.listsLastPage) {
        item(key = "more-lists") {
            Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
                ProfButton(label = "Muat lebih banyak", onClick = onLoadMore, style = ProfButtonStyle.Outline)
            }
        }
    }
}

@Composable
private fun ListCard(list: ReadingListResponse, modifier: Modifier = Modifier, onClick: () -> Unit) {
    Column(modifier = modifier.clickableNoRipple(onClick)) {
        ProfCoverFan(coverUrls = list.coverUrls, seed = list.slug)
        Spacer(Modifier.height(10.dp))
        Text(
            list.title,
            style = ProfText.ListTitle,
            maxLines = 2,
            overflow = TextOverflow.Ellipsis
        )
        Spacer(Modifier.height(3.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(
                if (list.visibility == "public") Icons.Outlined.Public else Icons.Outlined.Lock,
                contentDescription = null,
                tint = ProfColors.Muted,
                modifier = Modifier.size(12.dp)
            )
            Spacer(Modifier.width(4.dp))
            Text("${list.itemsCount} buku", style = ProfText.Meta)
        }
    }
}

// ==================== pembantu grid & skeleton ====================

private fun <T> androidx.compose.foundation.lazy.LazyListScope.addGrid(
    of: List<T>,
    columns: Int,
    itemContent: @Composable (T) -> Unit
) {
    items(of.chunked(columns), key = { row -> row.joinToString("-") { it.hashCode().toString() } }) { row ->
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 10.dp),
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            row.forEach { item ->
                Box(Modifier.weight(1f)) { itemContent(item) }
            }
            repeat(columns - row.size) { Spacer(Modifier.weight(1f)) }
        }
    }
}

@Composable
private fun SkeletonGrid() {
    Row(
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        repeat(3) {
            Column(Modifier.weight(1f)) {
                ProfSkeletonBox(height = 150.dp, modifier = Modifier.fillMaxWidth())
                Spacer(Modifier.height(8.dp))
                ProfSkeletonBox(height = 12.dp, modifier = Modifier.fillMaxWidth())
            }
        }
    }
}

@Composable
private fun SkeletonListCards() {
    Row(
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        repeat(2) {
            Column(Modifier.weight(1f)) {
                ProfSkeletonBox(height = 150.dp, modifier = Modifier.fillMaxWidth())
                Spacer(Modifier.height(10.dp))
                ProfSkeletonBox(height = 16.dp, modifier = Modifier.fillMaxWidth())
            }
        }
    }
}

@Composable
private fun ProfileSkeleton() {
    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            ProfSkeletonBox(height = 76.dp, modifier = Modifier.size(76.dp), corner = 38.dp)
            Spacer(Modifier.width(16.dp))
            Column {
                ProfSkeletonBox(height = 24.dp, modifier = Modifier.width(180.dp))
                Spacer(Modifier.height(8.dp))
                ProfSkeletonBox(height = 14.dp, modifier = Modifier.width(110.dp))
            }
        }
        Spacer(Modifier.height(20.dp))
        ProfSkeletonBox(height = 14.dp, modifier = Modifier.fillMaxWidth())
        Spacer(Modifier.height(8.dp))
        ProfSkeletonBox(height = 14.dp, modifier = Modifier.fillMaxWidth(0.7f))
        Spacer(Modifier.height(20.dp))
        ProfSkeletonBox(height = 64.dp, modifier = Modifier.fillMaxWidth())
        Spacer(Modifier.height(18.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            ProfSkeletonBox(height = 44.dp, modifier = Modifier.weight(1f))
            ProfSkeletonBox(height = 44.dp, modifier = Modifier.weight(1f))
        }
        Spacer(Modifier.height(24.dp))
        SkeletonGrid()
        Spacer(Modifier.height(20.dp))
        CircularProgressIndicator(
            color = ProfColors.Green,
            modifier = Modifier.size(20.dp).align(Alignment.CenterHorizontally)
        )
    }
}

/** Klik tanpa ripple agar tinggi baris tetap seperti prototipe. */
private fun Modifier.clickableNoRipple(onClick: () -> Unit): Modifier =
    this.clickable(
        interactionSource = MutableInteractionSource(),
        indication = null,
        onClick = onClick
    )
