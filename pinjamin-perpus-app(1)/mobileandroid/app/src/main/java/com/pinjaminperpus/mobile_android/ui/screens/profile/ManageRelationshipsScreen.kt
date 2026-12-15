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
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUserSummaryResponse
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfAvatar
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfColors
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfEmptyState
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfFormat
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfSmallButton
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfText
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialListKind
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialListViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialProfileViewModel

/**
 * "Kelola Hubungan" — frame 10 prototipe.
 *
 * Sumber nyata:
 * - `GET mobile/social/follow-requests` + accept/reject → permintaan masuk
 * - `GET mobile/social/blocks` + DELETE blocks/{user}     → akun diblokir
 * - `GET mobile/social/profiles/me/followers` + DELETE followers/{user} → pengikut
 *
 * Prototipe juga menampilkan grup "Permintaan terkirim". Backend hanya menyediakan
 * pembatalan (`DELETE follow-requests/{id}`) tanpa endpoint daftar permintaan keluar,
 * jadi grup itu tidak dibuat agar tidak menampilkan data karangan.
 */
@Composable
fun ManageRelationshipsScreen(
    onBack: () -> Unit,
    onOpenFollowers: () -> Unit
) {
    val application = LocalContext.current.applicationContext as Application
    val profileViewModel: SocialProfileViewModel = viewModel(factory = SocialProfileViewModel.factory(application))
    val profileState by profileViewModel.state.collectAsState()
    val profile = profileState.profile

    val requests: SocialListViewModel = viewModel(
        key = "requests",
        factory = SocialListViewModel.factory(SocialListKind.REQUESTS, "", application)
    )
    val blocks: SocialListViewModel = viewModel(
        key = "blocks",
        factory = SocialListViewModel.factory(SocialListKind.BLOCKS, "", application)
    )
    val followers: SocialListViewModel = viewModel(
        key = "followers",
        factory = SocialListViewModel.factory(SocialListKind.FOLLOWERS, profile?.username ?: "me", application)
    )

    val requestsState by requests.state.collectAsState()
    val blocksState by blocks.state.collectAsState()
    val followersState by followers.state.collectAsState()

    LaunchedEffect(Unit) {
        profileViewModel.load()
        requests.load()
        blocks.load()
    }
    LaunchedEffect(profile?.username) {
        if (profile?.username != null) followers.load()
    }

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
            IconButton(onClick = onBack) {
                Icon(
                    Icons.AutoMirrored.Filled.ArrowBack,
                    contentDescription = "Kembali",
                    tint = ProfColors.Body,
                    modifier = Modifier.size(22.dp)
                )
            }
            Text("Kelola Hubungan", style = ProfText.BarTitleLg, modifier = Modifier.weight(1f))
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))

        Column(Modifier.weight(1f).verticalScroll(rememberScrollState())) {
            // ---- Permintaan masuk ----
            UserSectionHeader(
                title = "Permintaan masuk",
                count = requestsState.items.size.takeIf { it > 0 } ?: profile?.pendingFollowRequests
            )
            SectionBody(
                loading = requestsState.loading,
                empty = requestsState.items.isEmpty(),
                emptyTitle = "Tidak ada permintaan",
                emptyBody = "Permintaan mengikuti dari pembaca lain akan muncul di sini."
            ) {
                requestsState.items.forEach { item ->
                    UserRow(
                        item = item,
                        subtitle = buildString {
                            append("@${item.username ?: "-"}")
                            val whenText = ProfFormat.relativeTime(item.requestedAt)
                            if (whenText.isNotBlank()) append(" · $whenText")
                        },
                        busy = requestsState.busyRequestId == item.requestId
                    ) {
                        ProfSmallButton("Terima", primary = true, onClick = { requests.acceptRequest(item) })
                        Spacer(Modifier.width(8.dp))
                        ProfSmallButton("Tolak", onClick = { requests.rejectRequest(item) })
                    }
                }
            }

            // ---- Akun diblokir ----
            UserSectionHeader(title = "Akun diblokir", count = blocksState.items.size.takeIf { it > 0 })
            SectionBody(
                loading = blocksState.loading,
                empty = blocksState.items.isEmpty(),
                emptyTitle = "Tidak ada akun diblokir",
                emptyBody = "Blokir akun dari profilnya bila kamu tidak ingin berinteraksi."
            ) {
                blocksState.items.forEach { item ->
                    UserRow(
                        item = item,
                        subtitle = "@${item.username ?: "-"} · Tidak dapat melihat atau berinteraksi denganmu",
                        busy = blocksState.busyUserId == item.userId
                    ) {
                        ProfSmallButton("Buka blokir", onClick = { blocks.unblock(item) })
                    }
                }
            }

            // ---- Pengikut ----
            UserSectionHeader(
                title = "Pengikut",
                count = followersState.items.size.takeIf { it > 0 } ?: profile?.stats?.followers
            )
            SectionBody(
                loading = followersState.loading,
                empty = followersState.items.isEmpty(),
                emptyTitle = "Belum ada pengikut",
                emptyBody = "Pengikut akan muncul setelah orang lain mengikuti akunmu."
            ) {
                followersState.items.take(5).forEach { item ->
                    UserRow(
                        item = item,
                        subtitle = "@${item.username ?: "-"} · " + when {
                            item.mutual -> "Saling mengikuti"
                            item.followedBy -> "Mengikutimu"
                            else -> "Pengikut"
                        },
                        busy = followersState.busyUserId == item.userId
                    ) {
                        ProfSmallButton("Hapus", onClick = { followers.removeFollower(item) })
                    }
                }
                Box(
                    Modifier
                        .fillMaxWidth()
                        .background(ProfColors.White)
                        .clickable(onClick = onOpenFollowers)
                        .padding(vertical = 16.dp),
                    contentAlignment = Alignment.Center
                ) {
                    Text("Lihat semua pengikut", style = ProfText.Link.copy(fontSize = 14.sp))
                }
            }

            if (!profileState.loading && profile == null) {
                ProfEmptyState(
                    title = "Profil tidak dapat dimuat",
                    body = profileState.error ?: "Periksa koneksi lalu coba lagi.",
                    actionLabel = "Coba Lagi",
                    onAction = { profileViewModel.load() }
                )
            }

            Spacer(Modifier.height(24.dp))
        }
    }
}

@Composable
private fun UserSectionHeader(title: String, count: Int?) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 16.dp, end = 16.dp, top = 24.dp, bottom = 8.dp),
        verticalAlignment = Alignment.Bottom
    ) {
        Text(title, style = ProfText.SectionHeader)
        if (count != null) {
            Spacer(Modifier.width(8.dp))
            Text(ProfFormat.compactCount(count), style = ProfText.Meta)
        }
    }
}

@Composable
private fun SectionBody(
    loading: Boolean,
    empty: Boolean,
    emptyTitle: String,
    emptyBody: String,
    content: @Composable () -> Unit
) {
    when {
        loading && empty -> Row(
            modifier = Modifier
                .fillMaxWidth()
                .background(ProfColors.White)
                .padding(24.dp),
            horizontalArrangement = Arrangement.Center
        ) {
            CircularProgressIndicator(color = ProfColors.Green, modifier = Modifier.size(20.dp))
        }

        empty -> Column(Modifier.background(ProfColors.White)) {
            ProfEmptyState(title = emptyTitle, body = emptyBody)
        }

        else -> Column(Modifier.background(ProfColors.White)) { content() }
    }
}

@Composable
private fun UserRow(
    item: SocialUserSummaryResponse,
    subtitle: String,
    busy: Boolean,
    actions: @Composable () -> Unit
) {
    Column {
        Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 10.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            ProfAvatar(
                displayName = item.displayName,
                avatarUrl = item.avatarUrl,
                size = 44.dp,
                seed = item.username ?: item.userId.toString()
            )
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    item.displayName,
                    style = ProfText.UserName,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    subtitle,
                    style = ProfText.Meta,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
            }
            if (busy) {
                CircularProgressIndicator(color = ProfColors.Green, modifier = Modifier.size(18.dp))
            } else {
                Row(verticalAlignment = Alignment.CenterVertically) { actions() }
            }
        }
    }
}
