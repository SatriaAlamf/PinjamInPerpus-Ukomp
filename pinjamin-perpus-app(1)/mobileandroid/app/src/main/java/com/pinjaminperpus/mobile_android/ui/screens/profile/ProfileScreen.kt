package com.pinjaminperpus.mobile_android.ui.screens.profile

import androidx.compose.ui.window.DialogProperties
import androidx.compose.ui.platform.LocalContext
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import com.google.android.gms.auth.api.signin.GoogleSignIn
import com.google.android.gms.auth.api.signin.GoogleSignInOptions
import com.pinjaminperpus.mobile_android.R
import com.pinjaminperpus.mobile_android.ui.components.LogoutConfirmationDialog
import com.pinjaminperpus.mobile_android.ui.components.QrCodeDisplay
import com.pinjaminperpus.mobile_android.ui.theme.*
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ProfileScreen(
    authViewModel: AuthViewModel,
    onNotificationClick: () -> Unit,
    onLogoutClick: () -> Unit,
    onEditProfileClick: () -> Unit,
    onSettingsClick: () -> Unit,
    onAboutClick: () -> Unit,
    onHelpClick: () -> Unit,
    onFinePaymentClick: () -> Unit
) {
    var showLogoutDialog by remember { mutableStateOf(false) }
    val scrollState = rememberScrollState()
    val context = LocalContext.current
    val webClientId = remember { context.getString(R.string.google_web_client_id).trim() }
    val googleSignInClient = remember {
        val gsoBuilder = GoogleSignInOptions.Builder(GoogleSignInOptions.DEFAULT_SIGN_IN)
            .requestEmail()

        if (webClientId.isNotEmpty()) {
            gsoBuilder.requestIdToken(webClientId)
        }

        GoogleSignIn.getClient(context, gsoBuilder.build())
    }

    // Observe member data from AuthViewModel - matches web-staff authStore.staff
    val memberName by authViewModel.memberName.collectAsState()
    val memberEmail by authViewModel.memberEmail.collectAsState()
    val memberCode by authViewModel.memberCode.collectAsState()
    val memberPhoto by authViewModel.memberPhoto.collectAsState()
    val memberPhone by authViewModel.memberPhone.collectAsState()
    val memberAddress by authViewModel.memberAddress.collectAsState()
    val memberType by authViewModel.memberType.collectAsState()
    val memberStatus by authViewModel.memberStatus.collectAsState()
    val accountType by authViewModel.accountType.collectAsState()
    val canUseMemberFeatures by authViewModel.canUseMemberFeatures.collectAsState()
    val profile by authViewModel.profile.collectAsState()
    val loading by authViewModel.loading.collectAsState()

    var showRequestMemberDialog by remember { mutableStateOf(false) }
    var requestPhone by remember { mutableStateOf("") }
    var requestAddress by remember { mutableStateOf("") }
    var requestType by remember { mutableStateOf("Umum") }
    var requestIdentityCard by remember { mutableStateOf("") }

    // Fetch profile on first load
    LaunchedEffect(Unit) {
        authViewModel.fetchProfile()
    }

    val displayName = memberName ?: "Member"
    val displayEmail = memberEmail ?: ""
    val displayMemberCode = memberCode ?: "-"
    val statistics = profile?.statistics
    val isPendingMembership = accountType == "member" && memberStatus == "pending"

    var isRefreshing by remember { mutableStateOf(false) }
    LaunchedEffect(loading) {
        if (!loading) isRefreshing = false
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
    ) {
        // Top App Bar
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .statusBarsPadding()
                .padding(horizontal = 16.dp, vertical = 8.dp),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                text = "Profil",
                style = MaterialTheme.typography.headlineSmall,
                fontWeight = FontWeight.ExtraBold
            )
            IconButton(onClick = onNotificationClick) {
                Icon(
                    imageVector = Icons.Default.Notifications,
                    contentDescription = "Notifications"
                )
            }
        }

        PullToRefreshBox(
            isRefreshing = isRefreshing,
            onRefresh = {
                isRefreshing = true
                authViewModel.fetchProfile()
            },
            modifier = Modifier.fillMaxSize()
        ) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .verticalScroll(scrollState)
        ) {
            // Profile Header - Enhanced with gradient and better layout
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .background(
                        Brush.verticalGradient(
                            colors = listOf(
                                Primary,
                                PrimaryDark
                            )
                        ),
                        shape = RoundedCornerShape(bottomStart = 32.dp, bottomEnd = 32.dp)
                    )
                    .padding(24.dp),
                contentAlignment = Alignment.Center
            ) {
                Column(
                    horizontalAlignment = Alignment.CenterHorizontally,
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    // Avatar with photo support
                    Box(
                        modifier = Modifier
                            .size(110.dp)
                            .shadow(8.dp, CircleShape)
                            .clip(CircleShape)
                            .background(Color.White)
                            .border(3.dp, Color.White.copy(alpha = 0.5f), CircleShape),
                        contentAlignment = Alignment.Center
                    ) {
                        if (!memberPhoto.isNullOrEmpty()) {
                            AsyncImage(
                                model = memberPhoto,
                                contentDescription = "Profile Photo",
                                modifier = Modifier
                                    .fillMaxSize()
                                    .clip(CircleShape),
                                contentScale = ContentScale.Crop
                            )
                        } else {
                            Text(
                                text = displayName.take(2).uppercase(),
                                style = MaterialTheme.typography.headlineLarge,
                                fontWeight = FontWeight.Bold,
                                color = Primary
                            )
                        }
                    }

                    Spacer(modifier = Modifier.height(4.dp))

                    Text(
                        text = displayName,
                        style = MaterialTheme.typography.titleLarge,
                        fontWeight = FontWeight.Bold,
                        color = Color.White
                    )

                    Text(
                        text = displayEmail,
                        style = MaterialTheme.typography.bodyMedium,
                        color = Color.White.copy(alpha = 0.9f)
                    )

                    // Member Badge - shows status and type
                    Row(
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        // Status Badge
                        Surface(
                            shape = RoundedCornerShape(50),
                            color = when (memberStatus) {
                                "active" -> Color.White.copy(alpha = 0.2f)
                                "pending" -> Secondary.copy(alpha = 0.3f)
                                "blocked" -> Error.copy(alpha = 0.3f)
                                else -> Color.White.copy(alpha = 0.2f)
                            },
                            modifier = Modifier.padding(top = 4.dp)
                        ) {
                            Row(
                                modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp),
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(6.dp)
                            ) {
                                Icon(
                                    imageVector = when (memberStatus) {
                                        "active" -> if (canUseMemberFeatures) Icons.Default.Verified else Icons.Default.Person
                                        "pending" -> Icons.Default.Schedule
                                        "blocked" -> Icons.Default.Block
                                        else -> Icons.Default.Verified
                                    },
                                    contentDescription = null,
                                    modifier = Modifier.size(16.dp),
                                    tint = Color.White
                                )
                                Text(
                                    text = when (memberStatus) {
                                        "active" -> if (canUseMemberFeatures) "Member Aktif" else "Pengguna Umum"
                                        "pending" -> if (isPendingMembership) "Pengajuan Member" else "Menunggu Persetujuan"
                                        "blocked" -> "Diblokir"
                                        else -> "Member"
                                    },
                                    style = MaterialTheme.typography.labelMedium,
                                    fontWeight = FontWeight.Bold,
                                    color = Color.White
                                )
                            }
                        }

                        // Type Badge
                        if (!memberType.isNullOrEmpty() && (canUseMemberFeatures || isPendingMembership)) {
                            Surface(
                                shape = RoundedCornerShape(50),
                                color = Color.White.copy(alpha = 0.15f),
                                modifier = Modifier.padding(top = 4.dp)
                            ) {
                                Row(
                                    modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(6.dp)
                                ) {
                                    Icon(
                                        imageVector = Icons.Default.School,
                                        contentDescription = null,
                                        modifier = Modifier.size(16.dp),
                                        tint = Color.White
                                    )
                                    Text(
                                        text = memberType ?: "",
                                        style = MaterialTheme.typography.labelMedium,
                                        fontWeight = FontWeight.Bold,
                                        color = Color.White
                                    )
                                }
                            }
                        }
                    }
                }
            }

            // Stats Card - Using real data from profile statistics
            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 20.dp)
                    .offset(y = (-20).dp),
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(
                    containerColor = MaterialTheme.colorScheme.surface
                ),
                elevation = CardDefaults.cardElevation(defaultElevation = 8.dp)
            ) {
                if (loading && statistics == null) {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(vertical = 20.dp),
                        contentAlignment = Alignment.Center
                    ) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(24.dp),
                            color = Primary
                        )
                    }
                } else {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(vertical = 20.dp),
                        horizontalArrangement = Arrangement.SpaceEvenly
                    ) {
                        StatItem(
                            value = "${statistics?.currentBorrowing ?: 0}",
                            label = "Dipinjam",
                            icon = Icons.Default.Book,
                            color = Primary
                        )

                        VerticalDivider(
                            modifier = Modifier.height(50.dp),
                            color = MaterialTheme.colorScheme.outlineVariant
                        )

                        StatItem(
                            value = "${statistics?.totalBorrowed ?: 0}",
                            label = "Total",
                            icon = Icons.Default.LibraryBooks,
                            color = Secondary
                        )

                        VerticalDivider(
                            modifier = Modifier.height(50.dp),
                            color = MaterialTheme.colorScheme.outlineVariant
                        )

                        StatItem(
                            value = "${statistics?.maxBooksAllowed ?: 2}",
                            label = "Maks Buku",
                            icon = Icons.Default.Bookmark,
                            color = Success
                        )
                    }
                }
            }

            // Outstanding Fines Card
            if ((profile?.fines ?: 0) > 0) {
                Card(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 20.dp)
                        .clickable { onFinePaymentClick() },
                    shape = RoundedCornerShape(20.dp),
                    colors = CardDefaults.cardColors(
                        containerColor = Error.copy(alpha = 0.08f)
                    ),
                    elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
                ) {
                    Column(
                        modifier = Modifier.padding(20.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Row(
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                Icon(
                                    imageVector = Icons.Default.Warning,
                                    contentDescription = null,
                                    tint = Error,
                                    modifier = Modifier.size(24.dp)
                                )
                                Text(
                                    text = "Denda Tertunggak",
                                    style = MaterialTheme.typography.titleMedium,
                                    fontWeight = FontWeight.Bold,
                                    color = Error
                                )
                            }
                        }

                        Text(
                            text = "Rp ${String.format("%,d", profile?.fines ?: 0)}",
                            style = MaterialTheme.typography.headlineMedium,
                            fontWeight = FontWeight.ExtraBold,
                            color = Error
                        )

                        Surface(
                            modifier = Modifier.fillMaxWidth(),
                            shape = RoundedCornerShape(8.dp),
                            color = Error.copy(alpha = 0.1f)
                        ) {
                            Text(
                                text = "Buka halaman pembayaran denda untuk melunasi tagihan secara online.",
                                style = MaterialTheme.typography.bodySmall,
                                color = Error.copy(alpha = 0.8f),
                                modifier = Modifier.padding(12.dp)
                            )
                        }

                        Button(
                            onClick = onFinePaymentClick,
                            modifier = Modifier.fillMaxWidth(),
                            colors = ButtonDefaults.buttonColors(containerColor = Primary)
                        ) {
                            Icon(Icons.Default.Payments, contentDescription = null, tint = Color.White)
                            Spacer(modifier = Modifier.width(8.dp))
                            Text("Bayar Denda Sekarang", color = Color.White, fontWeight = FontWeight.Bold)
                        }

                        if (statistics != null) {
                            HorizontalDivider(color = Error.copy(alpha = 0.2f))

                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween
                            ) {
                                Text(
                                    text = "Total Denda Dibayar",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant
                                )
                                Text(
                                    text = "Rp ${String.format("%,d", statistics.totalFinesPaid)}",
                                    style = MaterialTheme.typography.bodySmall,
                                    fontWeight = FontWeight.SemiBold,
                                    color = Success
                                )
                            }
                        }
                    }
                }

                Spacer(modifier = Modifier.height(12.dp))
            }

            if (canUseMemberFeatures) {
                Card(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 20.dp),
                    shape = RoundedCornerShape(20.dp),
                    colors = CardDefaults.cardColors(
                        containerColor = MaterialTheme.colorScheme.surface
                    ),
                    elevation = CardDefaults.cardElevation(defaultElevation = 4.dp)
                ) {
                    Column(
                        modifier = Modifier.padding(20.dp),
                        verticalArrangement = Arrangement.spacedBy(16.dp)
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text(
                                text = "Kartu Anggota Digital",
                                style = MaterialTheme.typography.titleMedium,
                                fontWeight = FontWeight.Bold
                            )

                            Icon(
                                imageVector = Icons.Default.CreditCard,
                                contentDescription = null,
                                tint = Primary
                            )
                        }

                        Box(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clip(RoundedCornerShape(12.dp))
                                .background(Color.White)
                                .padding(20.dp),
                            contentAlignment = Alignment.Center
                        ) {
                            Column(
                                horizontalAlignment = Alignment.CenterHorizontally,
                                verticalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                val qrContent = remember(displayMemberCode, displayName, displayEmail) {
                                    org.json.JSONObject().apply {
                                        put("type", "member")
                                        put("member_id", displayMemberCode)
                                        put("name", displayName)
                                        put("email", displayEmail)
                                    }.toString()
                                }

                                QrCodeDisplay(
                                    content = qrContent,
                                    size = 180.dp
                                )

                                Text(
                                    text = displayMemberCode,
                                    style = MaterialTheme.typography.titleMedium,
                                    fontWeight = FontWeight.Bold,
                                    color = Primary,
                                    letterSpacing = 2.sp
                                )
                            }
                        }

                        if (statistics != null) {
                            HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)

                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween
                            ) {
                                Text(
                                    text = "Durasi Pinjam",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant
                                )
                                Text(
                                    text = "${statistics.borrowDuration} hari",
                                    style = MaterialTheme.typography.bodySmall,
                                    fontWeight = FontWeight.SemiBold
                                )
                            }

                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween
                            ) {
                                Text(
                                    text = "Total Denda Dibayar",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant
                                )
                                Text(
                                    text = "Rp ${statistics.totalFinesPaid}",
                                    style = MaterialTheme.typography.bodySmall,
                                    fontWeight = FontWeight.SemiBold,
                                    color = if (statistics.totalFinesPaid > 0) Error else Success
                                )
                            }
                        }

                        Text(
                            text = "Tunjukkan QR Code ini untuk peminjaman buku di perpustakaan",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant,
                            textAlign = TextAlign.Center,
                            modifier = Modifier.fillMaxWidth()
                        )
                    }
                }
            } else {
                Card(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 20.dp),
                    shape = RoundedCornerShape(20.dp),
                    colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                    elevation = CardDefaults.cardElevation(defaultElevation = 4.dp)
                ) {
                    Column(
                        modifier = Modifier.padding(20.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        Text(
                            text = if (isPendingMembership) "Pengajuan Member Sedang Diproses" else "Jadi Member untuk Akses Fitur Peminjaman",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold
                        )
                        Text(
                            text = if (isPendingMembership) {
                                "Permintaan Anda sedang ditinjau admin. Anda tetap bisa melihat katalog sementara menunggu persetujuan."
                            } else {
                                "Akun Anda saat ini mode lihat-lihat. Ajukan member untuk mulai pinjam buku, ulas, dan favorit."
                            },
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )

                        if (!profile?.membershipRejectionReason.isNullOrBlank()) {
                            Surface(
                                shape = RoundedCornerShape(10.dp),
                                color = Error.copy(alpha = 0.1f)
                            ) {
                                Text(
                                    text = "Alasan penolakan terakhir: ${profile?.membershipRejectionReason}",
                                    modifier = Modifier.padding(10.dp),
                                    color = Error,
                                    style = MaterialTheme.typography.bodySmall
                                )
                            }
                        }

                        Button(
                            onClick = {
                                requestPhone = memberPhone ?: ""
                                requestAddress = memberAddress ?: ""
                                requestType = memberType ?: "Umum"
                                requestIdentityCard = ""
                                showRequestMemberDialog = true
                            },
                            enabled = !isPendingMembership,
                            shape = RoundedCornerShape(10.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = Primary)
                        ) {
                            Text(if (isPendingMembership) "Menunggu Persetujuan" else "Ajukan Menjadi Member")
                        }
                    }
                }
            }
 
            Spacer(modifier = Modifier.height(20.dp))

            // Menu Section Title
            Text(
                text = "PENGATURAN AKUN",
                style = MaterialTheme.typography.labelMedium,
                fontWeight = FontWeight.Bold,
                color = Primary,
                modifier = Modifier.padding(horizontal = 24.dp, vertical = 8.dp),
                letterSpacing = 1.sp
            )

            // Menu Items Card
            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 20.dp),
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(
                    containerColor = MaterialTheme.colorScheme.surface
                ),
                elevation = CardDefaults.cardElevation(defaultElevation = 4.dp)
            ) {
                Column {
                    ProfileMenuItem(
                        icon = Icons.Default.Person,
                        title = "Edit Profil",
                        subtitle = "Ubah nama, telepon, dan alamat",
                        onClick = onEditProfileClick
                    )

                    HorizontalDivider(
                        modifier = Modifier.padding(horizontal = 20.dp),
                        color = MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f)
                    )

                    ProfileMenuItem(
                        icon = Icons.Default.Settings,
                        title = "Pengaturan",
                        subtitle = "Notifikasi, tema, dan keamanan",
                        onClick = onSettingsClick
                    )

                    HorizontalDivider(
                        modifier = Modifier.padding(horizontal = 20.dp),
                        color = MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f)
                    )

                    ProfileMenuItem(
                        icon = Icons.Default.Help,
                        title = "Bantuan & FAQ",
                        subtitle = "Pertanyaan umum dan panduan",
                        onClick = onHelpClick
                    )

                    HorizontalDivider(
                        modifier = Modifier.padding(horizontal = 20.dp),
                        color = MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f)
                    )

                    ProfileMenuItem(
                        icon = Icons.Default.Info,
                        title = "Tentang Aplikasi",
                        subtitle = "Versi dan informasi pengembang",
                        onClick = onAboutClick
                    )
                }
            }

            Spacer(modifier = Modifier.height(16.dp))

            // Logout Button
            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 20.dp),
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(
                    containerColor = Error.copy(alpha = 0.1f)
                ),
                elevation = CardDefaults.cardElevation(defaultElevation = 0.dp)
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clickable { showLogoutDialog = true }
                        .padding(20.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.Center
                ) {
                    Icon(
                        imageVector = Icons.AutoMirrored.Filled.Logout,
                        contentDescription = null,
                        tint = Error,
                        modifier = Modifier.size(24.dp)
                    )

                    Spacer(modifier = Modifier.width(12.dp))

                    Text(
                        text = "Keluar dari Akun",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.SemiBold,
                        color = Error
                    )
                }
            }

            Spacer(modifier = Modifier.height(24.dp))

            // App Version
            Text(
                text = "PinjamIn Perpus v1.0.0",
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(bottom = 24.dp),
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                textAlign = TextAlign.Center
            )
        }
        } // PullToRefreshBox end
    }

    if (showRequestMemberDialog) {
        var selectedTypeState by remember { mutableStateOf(requestType.ifBlank { "Umum" }) }
        var typeExpandedState by remember { mutableStateOf(false) }
        val memberTypesList = listOf("Siswa", "Mahasiswa", "Dosen", "Umum")
        val isDialogFormValid = requestPhone.isNotBlank() && requestAddress.isNotBlank() &&
            (requestIdentityCard.isNotBlank() || selectedTypeState == "Umum") &&
            (requestPhone.startsWith("08") || requestPhone.startsWith("+62")) &&
            requestAddress.length >= 10

        AlertDialog(
            onDismissRequest = { showRequestMemberDialog = false },
            properties = DialogProperties(
                usePlatformDefaultWidth = false,
                dismissOnBackPress = true,
                dismissOnClickOutside = true
            ),
            icon = {
                Surface(
                    modifier = Modifier.size(48.dp),
                    shape = CircleShape,
                    color = Primary.copy(alpha = 0.1f)
                ) {
                    Box(contentAlignment = Alignment.Center) {
                        Icon(
                            imageVector = Icons.Default.CardMembership,
                            contentDescription = null,
                            tint = Primary,
                            modifier = Modifier.size(26.dp)
                        )
                    }
                }
            },
            title = {
                Text(
                    text = "Ajukan Menjadi Member",
                    fontWeight = FontWeight.Bold,
                    style = MaterialTheme.typography.titleLarge,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.fillMaxWidth()
                )
            },
            text = {
                val dialogScrollState = rememberScrollState()
                Column(
                    verticalArrangement = Arrangement.spacedBy(14.dp),
                    modifier = Modifier
                        .fillMaxWidth()
                        .heightIn(max = 400.dp)
                        .verticalScroll(dialogScrollState)
                ) {
                    Text(
                        text = "Lengkapi data berikut agar dapat mengakses fitur peminjaman buku, ulasan, dan favorit.",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        textAlign = TextAlign.Center,
                        modifier = Modifier.fillMaxWidth()
                    )

                    // Phone input
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Text(
                            text = "Nomor Telepon / WhatsApp *",
                            style = MaterialTheme.typography.labelMedium,
                            fontWeight = FontWeight.SemiBold,
                            color = MaterialTheme.colorScheme.onSurface
                        )
                        OutlinedTextField(
                            value = requestPhone,
                            onValueChange = { requestPhone = it },
                            modifier = Modifier.fillMaxWidth(),
                            placeholder = { Text("Contoh: 081234567890") },
                            leadingIcon = {
                                Icon(Icons.Default.Phone, contentDescription = null, tint = Primary)
                            },
                            singleLine = true,
                            shape = RoundedCornerShape(12.dp),
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = Primary,
                                unfocusedBorderColor = MaterialTheme.colorScheme.outline
                            )
                        )
                    }

                    // Address input
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Text(
                            text = "Alamat Domisili *",
                            style = MaterialTheme.typography.labelMedium,
                            fontWeight = FontWeight.SemiBold,
                            color = MaterialTheme.colorScheme.onSurface
                        )
                        OutlinedTextField(
                            value = requestAddress,
                            onValueChange = { requestAddress = it },
                            modifier = Modifier.fillMaxWidth(),
                            placeholder = { Text("Alamat lengkap domisili saat ini") },
                            leadingIcon = {
                                Icon(Icons.Default.Home, contentDescription = null, tint = Primary)
                            },
                            singleLine = true,
                            shape = RoundedCornerShape(12.dp),
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = Primary,
                                unfocusedBorderColor = MaterialTheme.colorScheme.outline
                            )
                        )
                    }

                    // Dropdown Type Member
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Text(
                            text = "Kategori Member *",
                            style = MaterialTheme.typography.labelMedium,
                            fontWeight = FontWeight.SemiBold,
                            color = MaterialTheme.colorScheme.onSurface
                        )

                        ExposedDropdownMenuBox(
                            expanded = typeExpandedState,
                            onExpandedChange = { typeExpandedState = !typeExpandedState }
                        ) {
                            OutlinedTextField(
                                value = selectedTypeState,
                                onValueChange = {},
                                readOnly = true,
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .menuAnchor(),
                                leadingIcon = {
                                    Icon(Icons.Default.School, contentDescription = null, tint = Primary)
                                },
                                trailingIcon = {
                                    ExposedDropdownMenuDefaults.TrailingIcon(expanded = typeExpandedState)
                                },
                                shape = RoundedCornerShape(12.dp),
                                colors = OutlinedTextFieldDefaults.colors(
                                    focusedBorderColor = Primary,
                                    unfocusedBorderColor = MaterialTheme.colorScheme.outline
                                )
                            )

                            ExposedDropdownMenu(
                                expanded = typeExpandedState,
                                onDismissRequest = { typeExpandedState = false }
                            ) {
                                memberTypesList.forEach { typeOption ->
                                    DropdownMenuItem(
                                        text = { Text(typeOption, fontWeight = if (selectedTypeState == typeOption) FontWeight.Bold else FontWeight.Normal) },
                                        onClick = {
                                            selectedTypeState = typeOption
                                            requestType = typeOption
                                            typeExpandedState = false
                                        }
                                    )
                                }
                            }
                        }
                    }

                    // Identity Card input for non-Umum
                    if (selectedTypeState != "Umum") {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Text(
                                text = "Nomor Kartu Identitas / NIS / NIM / NIDN *",
                                style = MaterialTheme.typography.labelMedium,
                                fontWeight = FontWeight.SemiBold,
                                color = MaterialTheme.colorScheme.onSurface
                            )
                            OutlinedTextField(
                                value = requestIdentityCard,
                                onValueChange = { requestIdentityCard = it },
                                modifier = Modifier.fillMaxWidth(),
                                placeholder = { Text("Masukkan nomor identitas/KTP/NIM") },
                                leadingIcon = {
                                    Icon(Icons.Default.Badge, contentDescription = null, tint = Primary)
                                },
                                singleLine = true,
                                shape = RoundedCornerShape(12.dp),
                                colors = OutlinedTextFieldDefaults.colors(
                                    focusedBorderColor = Primary,
                                    unfocusedBorderColor = MaterialTheme.colorScheme.outline
                                )
                            )
                        }
                    }

                    Surface(
                        shape = RoundedCornerShape(8.dp),
                        color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.5f)
                    ) {
                        Row(
                            modifier = Modifier.padding(10.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Icon(
                                imageVector = Icons.Default.Info,
                                contentDescription = null,
                                tint = MaterialTheme.colorScheme.onSurfaceVariant,
                                modifier = Modifier.size(16.dp)
                            )
                            Text(
                                text = "Email kontak menggunakan email akun aktif.",
                                style = MaterialTheme.typography.labelSmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        }
                    }
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        authViewModel.requestMembership(
                            phone = requestPhone.trim(),
                            address = requestAddress.trim(),
                            type = selectedTypeState,
                            identityCard = requestIdentityCard.ifBlank { null }
                        )
                        showRequestMemberDialog = false
                    },
                    enabled = isDialogFormValid,
                    shape = RoundedCornerShape(10.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = Primary),
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Text("Kirim Pengajuan Member", fontWeight = FontWeight.Bold)
                }
            },
            dismissButton = {
                TextButton(
                    onClick = { showRequestMemberDialog = false },
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Text("Batal", color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        )
    }

    if (showLogoutDialog) {
        LogoutConfirmationDialog(
            onConfirm = {
                showLogoutDialog = false
                googleSignInClient.signOut().addOnCompleteListener {
                    authViewModel.logout()
                    onLogoutClick()
                }
            },
            onDismiss = { showLogoutDialog = false }
        )
    }
}

@Composable
private fun StatItem(
    value: String,
    label: String,
    icon: ImageVector,
    color: Color
) {
    Column(
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(4.dp)
    ) {
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = color,
                modifier = Modifier.size(20.dp)
            )
            Text(
                text = value,
                style = MaterialTheme.typography.headlineSmall,
                fontWeight = FontWeight.Bold,
                color = color
            )
        }
        Text(
            text = label,
            style = MaterialTheme.typography.labelSmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
    }
}

@Composable
private fun ProfileMenuItem(
    icon: ImageVector,
    title: String,
    subtitle: String,
    onClick: () -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clickable(onClick = onClick)
            .padding(20.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(16.dp)
    ) {
        Box(
            modifier = Modifier
                .size(44.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(Primary.copy(alpha = 0.1f)),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = Primary,
                modifier = Modifier.size(24.dp)
            )
        }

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
