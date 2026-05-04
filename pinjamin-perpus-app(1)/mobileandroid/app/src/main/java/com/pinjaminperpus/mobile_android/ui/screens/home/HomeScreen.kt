package com.pinjaminperpus.mobile_android.ui.screens.home

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.animateDpAsState
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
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
import kotlinx.coroutines.delay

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
    val scrollState = rememberScrollState()
    val headerOpaqueThreshold = if (banners.isNotEmpty()) 230 else 0
    val isHeaderOpaque = scrollState.value > headerOpaqueThreshold
    val headerContainerColor by animateColorAsState(
        targetValue = if (isHeaderOpaque) Color.White.copy(alpha = 0.98f) else Color.Transparent,
        label = "home_header_color"
    )
    val headerContainerElevation by animateDpAsState(
        targetValue = if (isHeaderOpaque) 6.dp else 0.dp,
        label = "home_header_elevation"
    )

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
                    .verticalScroll(scrollState)
            ) {
                Spacer(modifier = Modifier.height(94.dp))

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
                val pagerState = rememberPagerState(pageCount = { banners.size })

                LaunchedEffect(banners.size, pagerState.currentPage) {
                    if (banners.size > 1) {
                        delay(3500)
                        pagerState.animateScrollToPage((pagerState.currentPage + 1) % banners.size)
                    }
                }

                HorizontalPager(
                    state = pagerState,
                    modifier = Modifier.fillMaxWidth(),
                    beyondViewportPageCount = 1
                ) { page ->
                    ApiBannerCard(
                        banner = banners[page],
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 14.dp)
                    )
                }

                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(top = 10.dp),
                    horizontalArrangement = Arrangement.Center
                ) {
                    repeat(banners.size) { index ->
                        Box(
                            modifier = Modifier
                                .padding(horizontal = 4.dp)
                                .size(
                                    width = if (pagerState.currentPage == index) 18.dp else 8.dp,
                                    height = 8.dp
                                )
                                .clip(RoundedCornerShape(50))
                                .background(
                                    if (pagerState.currentPage == index) Primary
                                    else MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.35f)
                                )
                        )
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

        Surface(
            modifier = Modifier
                .align(Alignment.TopCenter)
                .fillMaxWidth(),
            color = headerContainerColor,
            shadowElevation = headerContainerElevation
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .statusBarsPadding()
                    .padding(horizontal = 14.dp, vertical = 8.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Surface(
                    modifier = Modifier.weight(1f),
                    shape = RoundedCornerShape(12.dp),
                    color = Color.White,
                    shadowElevation = 3.dp
                ) {
                    OutlinedTextField(
                        value = searchQuery,
                        onValueChange = { searchQuery = it },
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(44.dp),
                        placeholder = {
                            Text(
                                text = "Cari ebook, koran, majalah, dll",
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        },
                        leadingIcon = {
                            Icon(
                                imageVector = Icons.Default.Search,
                                contentDescription = "Search",
                                tint = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        },
                        singleLine = true,
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = Color.Transparent,
                            unfocusedBorderColor = Color.Transparent,
                            focusedContainerColor = Color.White,
                            unfocusedContainerColor = Color.White
                        ),
                        shape = RoundedCornerShape(12.dp)
                    )
                }

                Box {
                    Surface(
                        modifier = Modifier
                            .size(38.dp)
                            .clickable(onClick = onNotificationClick),
                        shape = RoundedCornerShape(18.dp),
                        color = Color.White,
                        shadowElevation = 3.dp
                    ) {
                        Box(contentAlignment = Alignment.Center) {
                            Icon(
                                imageVector = Icons.Default.Notifications,
                                contentDescription = "Notifications",
                                tint = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        }
                    }

                    if (unreadCount > 0) {
                        Box(
                            modifier = Modifier
                                .align(Alignment.TopEnd)
                                .offset(x = 4.dp, y = (-4).dp)
                                .defaultMinSize(minWidth = 16.dp, minHeight = 16.dp)
                                .background(Error, RoundedCornerShape(10.dp))
                                .padding(horizontal = 4.dp, vertical = 1.dp),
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

                Surface(
                    modifier = Modifier
                        .size(38.dp)
                        .clickable(onClick = onProfileClick),
                    shape = CircleShape,
                    color = Primary.copy(alpha = 0.2f),
                    shadowElevation = 3.dp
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
        modifier = modifier,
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
