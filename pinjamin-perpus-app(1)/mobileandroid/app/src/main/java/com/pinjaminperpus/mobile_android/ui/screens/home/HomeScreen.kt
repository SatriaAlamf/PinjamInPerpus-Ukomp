package com.pinjaminperpus.mobile_android.ui.screens.home

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material3.*
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import com.pinjaminperpus.mobile_android.data.remote.response.BannerResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse
import com.pinjaminperpus.mobile_android.ui.components.*
import com.pinjaminperpus.mobile_android.ui.theme.*
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.HomeViewModel

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun HomeScreen(
    authViewModel: AuthViewModel,
    homeViewModel: HomeViewModel,
    onBookClick: (String) -> Unit,
    onNotificationClick: () -> Unit,
    onProfileClick: () -> Unit,
    onQrScanClick: () -> Unit,
    onSeeAllClick: () -> Unit
) {
    // Init home data
    LaunchedEffect(Unit) {
        homeViewModel.initIfNeeded()
    }

    val memberName by authViewModel.memberName.collectAsState()
    val memberPhoto by authViewModel.memberPhoto.collectAsState()

    // Observe HomeViewModel states
    val banners by homeViewModel.banners.collectAsState()
    val categories by homeViewModel.categories.collectAsState()
    val popularBooks by homeViewModel.popularBooks.collectAsState()
    val newArrivals by homeViewModel.newArrivals.collectAsState()
    val recommendations by homeViewModel.recommendations.collectAsState()
    val memberStats by homeViewModel.memberStats.collectAsState()
    val isLoading by homeViewModel.isLoading.collectAsState()
    val error by homeViewModel.error.collectAsState()

    var searchQuery by remember { mutableStateOf("") }
    var selectedCategory by remember { mutableStateOf("Semua") }

    val unreadCount = memberStats?.unreadNotifications ?: 0

    var isRefreshing by remember { mutableStateOf(false) }
    LaunchedEffect(isLoading) {
        if (!isLoading) isRefreshing = false
    }

    Box(modifier = Modifier.fillMaxSize()) {
        PullToRefreshBox(
            isRefreshing = isRefreshing,
            onRefresh = {
                isRefreshing = true
                homeViewModel.refresh()
            }
        ) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .background(MaterialTheme.colorScheme.background)
                .verticalScroll(rememberScrollState())
        ) {
            // Top App Bar
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .statusBarsPadding()
                    .padding(horizontal = 20.dp, vertical = 16.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                // Logo and Title
                Row(
                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Surface(
                        modifier = Modifier.size(36.dp),
                        shape = RoundedCornerShape(12.dp),
                        color = Primary.copy(alpha = 0.1f)
                    ) {
                        Box(contentAlignment = Alignment.Center) {
                            Text(
                                text = "\uD83D\uDCDA",
                                style = MaterialTheme.typography.titleMedium
                            )
                        }
                    }

                    Column {
                        Text(
                            text = "PinjamIn",
                            style = MaterialTheme.typography.titleLarge,
                            fontWeight = FontWeight.ExtraBold,
                            color = MaterialTheme.colorScheme.onBackground
                        )
                        Text(
                            text = "Perpus",
                            style = MaterialTheme.typography.labelSmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                }

                // Actions
                Row(
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    // Notification Button with Badge
                    Box {
                        IconButton(onClick = onNotificationClick) {
                            Icon(
                                imageVector = Icons.Default.Notifications,
                                contentDescription = "Notifications",
                                tint = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        }
                        if (unreadCount > 0) {
                            Box(
                                modifier = Modifier
                                    .align(Alignment.TopEnd)
                                    .offset(x = (-4).dp, y = 4.dp)
                                    .defaultMinSize(minWidth = 20.dp, minHeight = 20.dp)
                                    .background(Error, RoundedCornerShape(10.dp))
                                    .padding(horizontal = 4.dp, vertical = 2.dp),
                                contentAlignment = Alignment.Center
                            ) {
                                Text(
                                    text = if (unreadCount > 99) "99+" else "$unreadCount",
                                    style = MaterialTheme.typography.labelSmall,
                                    fontWeight = FontWeight.Bold,
                                    color = Color.White
                                )
                            }
                        }
                    }

                    // Profile Button
                    Surface(
                        modifier = Modifier
                            .size(36.dp)
                            .clickable(onClick = onProfileClick),
                        shape = CircleShape,
                        color = Primary.copy(alpha = 0.2f)
                    ) {
                        Box(contentAlignment = Alignment.Center) {
                            if (!memberPhoto.isNullOrEmpty()) {
                                AsyncImage(
                                    model = memberPhoto,
                                    contentDescription = "Profile",
                                    modifier = Modifier
                                        .fillMaxSize()
                                        .clip(CircleShape),
                                    contentScale = androidx.compose.ui.layout.ContentScale.Crop
                                )
                            } else {
                                Text(
                                    text = (memberName ?: "?").take(1),
                                    style = MaterialTheme.typography.titleSmall,
                                    fontWeight = FontWeight.Bold,
                                    color = Primary
                                )
                            }
                        }
                    }
                }
            }

            // Search Bar
            Box(modifier = Modifier.padding(horizontal = 20.dp)) {
                SearchBar(
                    query = searchQuery,
                    onQueryChange = { searchQuery = it },
                    placeholder = "Cari judul, penulis, ISBN..."
                )
            }

            Spacer(modifier = Modifier.height(24.dp))

            // Loading State
            if (isLoading && banners.isEmpty() && popularBooks.isEmpty()) {
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(160.dp),
                    contentAlignment = Alignment.Center
                ) {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        CircularProgressIndicator(color = Primary)
                        Text(
                            "Memuat data...",
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                }
            }

            // Error state with retry
            if (error != null && banners.isEmpty() && popularBooks.isEmpty()) {
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(32.dp),
                    contentAlignment = Alignment.Center
                ) {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        Icon(
                            Icons.Default.CloudOff, null,
                            modifier = Modifier.size(48.dp),
                            tint = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                        Text(
                            error ?: "Gagal memuat data",
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                        Button(
                            onClick = { homeViewModel.refresh() },
                            colors = ButtonDefaults.buttonColors(containerColor = Primary),
                            shape = RoundedCornerShape(12.dp)
                        ) {
                            Icon(Icons.Default.Refresh, null, modifier = Modifier.size(18.dp))
                            Spacer(Modifier.width(8.dp))
                            Text("Coba Lagi")
                        }
                    }
                }
            }

            // Banner Carousel
            if (banners.isNotEmpty()) {
                LazyRow(
                    contentPadding = PaddingValues(horizontal = 20.dp),
                    horizontalArrangement = Arrangement.spacedBy(16.dp)
                ) {
                    items(banners) { banner ->
                        ApiBannerCard(banner = banner)
                    }
                }

                Spacer(modifier = Modifier.height(32.dp))
            }



            // Popular Books Section
            if (popularBooks.isNotEmpty()) {
                SectionHeader(
                    title = "Buku Populer",
                    subtitle = "Sedang banyak dipinjam minggu ini",
                    modifier = Modifier.padding(horizontal = 20.dp)
                )

                Spacer(modifier = Modifier.height(16.dp))

                LazyRow(
                    contentPadding = PaddingValues(horizontal = 20.dp),
                    horizontalArrangement = Arrangement.spacedBy(20.dp)
                ) {
                    items(
                        items = popularBooks,
                        key = { it.id }
                    ) { book ->
                        ApiBookCardCompact(
                            book = book,
                            onClick = { onBookClick(book.id.toString()) }
                        )
                    }
                }

                Spacer(modifier = Modifier.height(32.dp))
            }

            // New Arrivals Section
            if (newArrivals.isNotEmpty()) {
                SectionHeader(
                    title = "Buku Terbaru",
                    subtitle = "Baru ditambahkan ke koleksi",
                    modifier = Modifier.padding(horizontal = 20.dp)
                )

                Spacer(modifier = Modifier.height(16.dp))

                LazyRow(
                    contentPadding = PaddingValues(horizontal = 20.dp),
                    horizontalArrangement = Arrangement.spacedBy(20.dp)
                ) {
                    items(
                        items = newArrivals,
                        key = { it.id }
                    ) { book ->
                        ApiBookCardCompact(
                            book = book,
                            onClick = { onBookClick(book.id.toString()) }
                        )
                    }
                }

                Spacer(modifier = Modifier.height(32.dp))
            }

            // Recommendations Section
            if (recommendations.isNotEmpty()) {
                SectionHeader(
                    title = "Rekomendasi Untuk Anda",
                    modifier = Modifier.padding(horizontal = 20.dp)
                )

                Spacer(modifier = Modifier.height(16.dp))

                Column(
                    modifier = Modifier.padding(horizontal = 20.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp)
                ) {
                    recommendations.forEach { book ->
                        ApiBookCardListItem(
                            book = book,
                            onClick = { onBookClick(book.id.toString()) }
                        )
                    }
                }

                Spacer(modifier = Modifier.height(32.dp))
            }

            Spacer(modifier = Modifier.height(100.dp)) // Space for FAB and bottom nav
        }
        } // PullToRefreshBox end

        // Floating Action Button
        FloatingActionButton(
            onClick = onQrScanClick,
            containerColor = Primary,
            contentColor = Color.White,
            shape = RoundedCornerShape(16.dp),
            modifier = Modifier
                .size(68.dp)
                .align(Alignment.BottomEnd)
                .padding(end = 16.dp, bottom = 16.dp)
        ) {
            Icon(
                imageVector = Icons.Default.QrCodeScanner,
                contentDescription = "Scan QR",
                modifier = Modifier.size(32.dp)
            )
        }
    }
}

// ==================== API-COMPATIBLE COMPONENTS ====================

/**
 * Banner card for API BannerResponse
 */
@Composable
private fun ApiBannerCard(
    banner: BannerResponse,
    modifier: Modifier = Modifier
) {
    BannerCard(
        title = banner.title,
        tag = banner.tag ?: "INFO",
        tagColor = when (banner.tagColor) {
            "secondary" -> Secondary
            "tertiary" -> Tertiary
            else -> Primary
        },
        imageUrl = banner.image
    )
}

/**
 * Category chip for API CategoryResponse
 */
@Composable
private fun ApiCategoryChip(
    category: CategoryResponse,
    isSelected: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Surface(
        modifier = modifier.clickable(onClick = onClick),
        shape = RoundedCornerShape(12.dp),
        color = if (isSelected) Primary else MaterialTheme.colorScheme.surface,
        shadowElevation = if (isSelected) 4.dp else 0.dp,
        border = if (!isSelected) ButtonDefaults.outlinedButtonBorder else null
    ) {
        Row(
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 10.dp),
            horizontalArrangement = Arrangement.spacedBy(6.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                text = category.name,
                style = MaterialTheme.typography.labelLarge,
                fontWeight = if (isSelected) FontWeight.SemiBold else FontWeight.Medium,
                color = if (isSelected) Color.White else MaterialTheme.colorScheme.onSurface
            )
            if (category.booksCount > 0) {
                Text(
                    text = "(${category.booksCount})",
                    style = MaterialTheme.typography.labelSmall,
                    color = if (isSelected) Color.White.copy(alpha = 0.8f)
                    else MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }
    }
}
