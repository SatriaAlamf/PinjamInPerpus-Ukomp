package com.pinjaminperpus.mobile_android.ui.screens.social

import android.app.Application
import android.util.Base64
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.data.remote.response.SocialPrivacyResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUpdatePrivacyRequest
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfAvatar
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfButton
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfButtonStyle
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfColors
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfField
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfFormat
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfGroup
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfGroupDesc
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfRow
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfSkeletonBox
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfText
import com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme.ProfUppercaseHeader
import com.pinjaminperpus.mobile_android.ui.viewmodel.PrivacySettingsViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialProfileViewModel
import kotlinx.coroutines.launch

private const val BIO_MAX = 300        // UpdateProfileRequest: bio max:300
private const val NAME_MAX = 60        // UpdateProfileRequest: display_name max:60
private const val USERNAME_MAX = 30    // config/social.php username.max

/**
 * "Edit Profil dan Privasi" — frame 06 prototipe.
 *
 * Sumber nyata:
 * - `PUT mobile/social/profile`            → display_name, bio
 * - `PUT mobile/social/profile/username`   → username (cooldown 30 hari)
 * - `POST mobile/social/profile/avatar`    → avatar_base64 (maks 2 MB)
 * - `GET/PUT mobile/social/privacy`        → 5 visibilitas + mentions + pencarian
 *
 * Catatan faktual: `profile_visibility` hanya bisa dibaca (tidak ada field pada
 * `PUT mobile/social/privacy`), jadi baris "Akun" ditampilkan tanpa pemilih.
 * Backend juga tidak punya preferensi "aktivitas membaca".
 */
@Composable
fun SocialEditProfileScreen(onBack: () -> Unit) {
    val context = LocalContext.current
    val application = context.applicationContext as Application
    val profileViewModel: SocialProfileViewModel = viewModel(factory = SocialProfileViewModel.factory(application))
    val privacyViewModel: PrivacySettingsViewModel = viewModel(factory = PrivacySettingsViewModel.factory(application))

    val profileState by profileViewModel.state.collectAsState()
    val privacyState by privacyViewModel.state.collectAsState()
    val profile = profileState.profile
    val privacy = privacyState.settings

    val scope = rememberCoroutineScope()
    var displayName by remember { mutableStateOf("") }
    var bio by remember { mutableStateOf("") }
    var username by remember { mutableStateOf("") }
    var initialized by remember { mutableStateOf(false) }
    var pickerFor by remember { mutableStateOf<String?>(null) }
    var usernameNote by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(Unit) {
        profileViewModel.load()
        privacyViewModel.load()
    }

    LaunchedEffect(profile?.userId) {
        val loaded = profile ?: return@LaunchedEffect
        if (!initialized) {
            displayName = loaded.displayName
            bio = loaded.bio.orEmpty()
            username = loaded.username
            initialized = true
        }
    }

    LaunchedEffect(profileState.message) {
        if (profileState.message != null) {
            profileViewModel.clearMessage()
            onBack()
        }
    }

    val picker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri == null) return@rememberLauncherForActivityResult
        val mime = context.contentResolver.getType(uri) ?: "image/jpeg"
        val bytes = runCatching {
            context.contentResolver.openInputStream(uri)?.use { it.readBytes() }
        }.getOrNull()
        when {
            bytes == null -> scope.launch { usernameNote = "Gagal membaca gambar" }
            bytes.size > 2 * 1024 * 1024 -> scope.launch { usernameNote = "Ukuran gambar maksimal 2 MB" }
            else -> {
                val dataUrl = "data:$mime;base64," + Base64.encodeToString(bytes, Base64.NO_WRAP)
                profileViewModel.uploadAvatar(dataUrl)
            }
        }
    }

    val dirty = profile != null && (
        displayName.trim() != profile.displayName ||
            bio.trim() != profile.bio.orEmpty().trim() ||
            username.trim() != profile.username
        )

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(ProfColors.Bg)
            .statusBarsPadding()
    ) {
        // ---- Bar: Batal / Edit Profil / Simpan ----
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .height(64.dp)
                .background(ProfColors.White)
                .padding(start = 8.dp, end = 16.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                modifier = Modifier
                    .height(44.dp)
                    .clickable(onClick = onBack)
                    .padding(horizontal = 12.dp),
                contentAlignment = Alignment.Center
            ) {
                Text("Batal", style = ProfText.RowTitle.copy(color = ProfColors.Body))
            }
            Text(
                "Edit Profil",
                style = ProfText.BarTitle,
                modifier = Modifier.weight(1f),
                textAlign = androidx.compose.ui.text.style.TextAlign.Center
            )
            Box(
                modifier = Modifier
                    .height(40.dp)
                    .borderRadiusClickable(enabled = dirty && !profileState.saving && !profileState.avatarUploading) {
                        val name = displayName.trim()
                        val bioText = bio.trim()
                        val user = username.trim()
                        if (profile != null && user != profile.username && user.isNotEmpty()) {
                            profileViewModel.changeUsername(user)
                        }
                        profileViewModel.updateProfile(name.ifEmpty { profile?.displayName ?: "" }, bioText.ifEmpty { null })
                    }
                    .background(
                        if (dirty && !profileState.saving) ProfColors.Green else ProfColors.Green.copy(alpha = 0.4f),
                        RoundedCornerShape(8.dp)
                    )
                    .padding(horizontal = 18.dp),
                contentAlignment = Alignment.Center
            ) {
                if (profileState.saving) {
                    CircularProgressIndicator(
                        color = ProfColors.White,
                        strokeWidth = 2.dp,
                        modifier = Modifier.size(16.dp)
                    )
                } else {
                    Text("Simpan", style = ProfText.ButtonSmallOnGreen)
                }
            }
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))

        Column(Modifier.weight(1f).verticalScroll(rememberScrollState())) {
            // ---- Identitas ----
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .background(ProfColors.White)
                    .padding(start = 16.dp, end = 16.dp, top = 24.dp, bottom = 24.dp),
                verticalArrangement = Arrangement.spacedBy(18.dp)
            ) {
                Column(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Box {
                        ProfAvatar(
                            displayName = profile?.displayName,
                            avatarUrl = profile?.avatarUrl,
                            size = 88.dp,
                            seed = profile?.username
                        )
                        if (profileState.avatarUploading) {
                            Box(
                                modifier = Modifier
                                    .size(88.dp)
                                    .background(ProfColors.Title.copy(alpha = 0.35f), androidx.compose.foundation.shape.CircleShape),
                                contentAlignment = Alignment.Center
                            ) {
                                CircularProgressIndicator(
                                    color = ProfColors.White,
                                    strokeWidth = 2.dp,
                                    modifier = Modifier.size(20.dp)
                                )
                            }
                        }
                    }
                    Spacer(Modifier.height(6.dp))
                    Box(
                        modifier = Modifier
                            .height(44.dp)
                            .clickable(enabled = !profileState.avatarUploading) { picker.launch("image/*") },
                        contentAlignment = Alignment.Center
                    ) {
                        Text("Ubah foto", style = ProfText.Link.copy(fontSize = 14.sp))
                    }
                }

                Column {
                    Text("Nama tampilan", style = ProfText.FieldLabel)
                    Spacer(Modifier.height(6.dp))
                    ProfField(
                        value = displayName,
                        onValueChange = { displayName = it },
                        singleLine = true,
                        maxLength = NAME_MAX,
                        imeAction = ImeAction.Next
                    )
                    Spacer(Modifier.height(6.dp))
                    Text("Nama ini yang paling terlihat di profilmu.", style = ProfText.Meta)
                }

                Column {
                    Text("Nama pengguna", style = ProfText.FieldLabel)
                    Spacer(Modifier.height(6.dp))
                    ProfField(
                        value = username,
                        onValueChange = { username = it.lowercase().filter { c -> c.isLetterOrDigit() || c == '.' || c == '_' } },
                        singleLine = true,
                        maxLength = USERNAME_MAX,
                        prefix = "@",
                        imeAction = ImeAction.Next
                    )
                    Spacer(Modifier.height(6.dp))
                    Text(
                        "3 sampai 30 karakter: huruf kecil, angka, titik, atau garis bawah. " +
                            "Bisa diubah sekali dalam 30 hari.",
                        style = ProfText.Meta
                    )
                    val note = profileState.usernameError ?: usernameNote
                    if (note != null) {
                        Spacer(Modifier.height(4.dp))
                        Text(note, style = ProfText.Meta.copy(color = ProfColors.Danger))
                    }
                }

                Column {
                    Text("Bio", style = ProfText.FieldLabel)
                    Spacer(Modifier.height(6.dp))
                    ProfField(
                        value = bio,
                        onValueChange = { bio = it },
                        singleLine = false,
                        minHeight = 96.dp,
                        maxLength = BIO_MAX,
                        imeAction = ImeAction.Default
                    )
                    Spacer(Modifier.height(6.dp))
                    Text(
                        "${bio.length}/$BIO_MAX",
                        style = ProfText.Meta,
                        modifier = Modifier.align(Alignment.End)
                    )
                }
            }
            Box(Modifier.fillMaxWidth().height(1.dp).background(ProfColors.Line))

            // ---- Privasi ----
            ProfUppercaseHeader("Privasi")
            ProfGroupDesc(
                "Jenis akun dan visibilitas tiap konten bekerja bersama. " +
                    "Privat berarti hanya kamu yang bisa melihat."
            )

            if (privacy == null) {
                Column(Modifier.padding(16.dp)) {
                    ProfSkeletonBox(height = 56.dp, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(1.dp))
                    ProfSkeletonBox(height = 56.dp, modifier = Modifier.fillMaxWidth())
                }
            } else {
                ProfGroup {
                    ProfRow(
                        title = "Akun",
                        value = ProfFormat.visibilityLabel(profile?.profileVisibility ?: privacy.profileVisibility),
                        valueTone = true,
                        showChevron = false,
                        divider = false
                    )
                    VisibilityRow(
                        title = "Buku Saya",
                        current = privacy.collectionVisibility,
                        onPick = { pickerFor = "collection" }
                    )
                    VisibilityRow(
                        title = "Rating",
                        current = privacy.ratingsVisibility,
                        onPick = { pickerFor = "ratings" }
                    )
                    VisibilityRow(
                        title = "Koleksi",
                        current = privacy.listsDefaultVisibility,
                        onPick = { pickerFor = "lists" }
                    )
                    VisibilityRow(
                        title = "Daftar Pengikut",
                        current = privacy.followersListVisibility,
                        onPick = { pickerFor = "followers" }
                    )
                    VisibilityRow(
                        title = "Daftar Mengikuti",
                        current = privacy.followingListVisibility,
                        onPick = { pickerFor = "following" }
                    )
                }

                ProfUppercaseHeader("Pencarian dan sebutan")
                ProfGroup {
                    ProfRow(
                        title = "Muncul di pencarian",
                        value = if (privacy.hideFromSearch) "Disembunyikan" else "Tampil",
                        valueTone = !privacy.hideFromSearch,
                        onClick = {
                            privacyViewModel.update(
                                SocialUpdatePrivacyRequest(hideFromSearch = !privacy.hideFromSearch)
                            )
                        },
                        divider = false
                    )
                    ProfRow(
                        title = "Izinkan sebutan @${profile?.username ?: ""}",
                        value = if (privacy.allowMentions) "Diizinkan" else "Ditolak",
                        valueTone = privacy.allowMentions,
                        onClick = {
                            privacyViewModel.update(
                                SocialUpdatePrivacyRequest(allowMentions = !privacy.allowMentions)
                            )
                        }
                    )
                }
            }

            ProfUppercaseHeader("Opsi visibilitas")
            ProfGroup {
                Row(modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 14.dp, bottom = 14.dp)) {
                    Text(
                        "Publik: semua pembaca. Pengikut: hanya pengikut yang disetujui. " +
                            "Privat: hanya kamu.\n\n" +
                            "Akun privat menyembunyikan semuanya sampai permintaan mengikuti disetujui. " +
                            "Pengaturan ini ditegakkan oleh server, bukan hanya di layar.",
                        style = ProfText.GroupDesc.copy(color = ProfColors.Body)
                    )
                }
            }

            ProfUppercaseHeader("Tidak pernah tampil di profil")
            ProfGroup {
                Row(
                    modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 14.dp, bottom = 14.dp),
                    verticalAlignment = Alignment.Top
                ) {
                    Icon(
                        Icons.Outlined.Lock,
                        contentDescription = null,
                        tint = ProfColors.Muted,
                        modifier = Modifier.size(20.dp)
                    )
                    Spacer(Modifier.width(12.dp))
                    Text(
                        "Nomor anggota, email, nomor telepon, riwayat dan tanggal peminjaman, " +
                            "jatuh tempo, serta denda tidak pernah ikut pada profil publik.",
                        style = ProfText.GroupDesc.copy(color = ProfColors.Body)
                    )
                }
            }

            Spacer(Modifier.height(32.dp))
        }
    }

    // ---- Pemilih visibilitas ----
    val activeField = pickerFor
    if (activeField != null && privacy != null) {
        val current = when (activeField) {
            "collection" -> privacy.collectionVisibility
            "ratings" -> privacy.ratingsVisibility
            "lists" -> privacy.listsDefaultVisibility
            "followers" -> privacy.followersListVisibility
            else -> privacy.followingListVisibility
        }
        val options = if (activeField == "lists") {
            ProfFormat.visibilityOptions + ("unlisted" to "Tidak terdaftar")
        } else {
            ProfFormat.visibilityOptions
        }

        ProfPickerSheet(
            title = "Siapa yang boleh melihat",
            options = options,
            selected = current,
            onDismiss = { pickerFor = null },
            onSelect = { value ->
                pickerFor = null
                val request = when (activeField) {
                    "collection" -> SocialUpdatePrivacyRequest(collectionVisibility = value)
                    "ratings" -> SocialUpdatePrivacyRequest(ratingsVisibility = value)
                    "lists" -> SocialUpdatePrivacyRequest(listsDefaultVisibility = value)
                    "followers" -> SocialUpdatePrivacyRequest(followersListVisibility = value)
                    else -> SocialUpdatePrivacyRequest(followingListVisibility = value)
                }
                privacyViewModel.update(request)
            }
        )
    }

    if (privacyState.error != null) {
        LaunchedEffect(privacyState.error) {
            usernameNote = privacyState.error
            privacyViewModel.clearMessage()
        }
    }
}

@Composable
private fun VisibilityRow(title: String, current: String, onPick: () -> Unit) {
    ProfRow(
        title = title,
        value = ProfFormat.visibilityLabel(current),
        valueTone = true,
        onClick = onPick
    )
}

/** Sheet pilihan tunggal, gaya sama dengan sheet di Detail Buku. */
@OptIn(androidx.compose.material3.ExperimentalMaterial3Api::class)
@Composable
internal fun ProfPickerSheet(
    title: String,
    options: List<Pair<String, String>>,
    selected: String,
    onDismiss: () -> Unit,
    onSelect: (String) -> Unit
) {
    androidx.compose.material3.ModalBottomSheet(
        onDismissRequest = onDismiss,
        containerColor = ProfColors.White,
        dragHandle = { androidx.compose.material3.BottomSheetDefaults.DragHandle(color = ProfColors.Line) }
    ) {
        Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 24.dp)) {
            Text(title, style = ProfText.SectionHeader)
            Spacer(Modifier.height(8.dp))
            options.forEach { (value, label) ->
                ProfRow(
                    title = label,
                    value = if (value == selected) "Dipilih" else null,
                    valueTone = true,
                    showChevron = false,
                    onClick = { onSelect(value) }
                )
            }
            Spacer(Modifier.height(8.dp))
            ProfButton(label = "Tutup", onClick = onDismiss, style = ProfButtonStyle.Outline)
        }
    }
}

private fun Modifier.borderRadiusClickable(enabled: Boolean, onClick: () -> Unit): Modifier =
    if (enabled) this.clickable(onClick = onClick) else this
