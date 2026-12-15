package com.pinjaminperpus.mobile_android.ui.components

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Star
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import coil.compose.SubcomposeAsyncImage
import com.pinjaminperpus.mobile_android.data.model.Book
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.ui.theme.*
import androidx.compose.ui.unit.sp

/**
 * Compact book card for horizontal lists (Popular Books)
 */
@Composable
fun BookCardCompact(
    book: Book,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Column(
        modifier = modifier
            .width(120.dp)
            .clickable(onClick = onClick),
        verticalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        // Book Cover
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .aspectRatio(2f / 3f)
                .shadow(4.dp, RoundedCornerShape(12.dp))
                .clip(RoundedCornerShape(12.dp))
                .background(MaterialTheme.colorScheme.surfaceVariant)
        ) {
            // Book Cover Image
            BookCoverImage(
                coverUrl = book.coverUrl,
                bookTitle = book.title,
                modifier = Modifier.fillMaxSize(),
                cornerRadius = 12.dp
            )
            
            // Rating badge
            Surface(
                modifier = Modifier
                    .align(Alignment.TopEnd)
                    .padding(8.dp),
                shape = RoundedCornerShape(50),
                color = MaterialTheme.colorScheme.surface.copy(alpha = 0.9f)
            ) {
                Row(
                    modifier = Modifier.padding(horizontal = 6.dp, vertical = 2.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(2.dp)
                ) {
                    Icon(
                        imageVector = Icons.Filled.Star,
                        contentDescription = null,
                        modifier = Modifier.size(12.dp),
                        tint = Warning
                    )
                    Text(
                        text = String.format("%.1f", book.rating),
                        style = MaterialTheme.typography.labelSmall,
                        fontWeight = FontWeight.Bold
                    )
                }
            }
        }
        
        // Book Info
        Column(
            verticalArrangement = Arrangement.spacedBy(2.dp)
        ) {
            Text(
                text = book.title,
                style = MaterialTheme.typography.titleSmall,
                fontWeight = FontWeight.Bold,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis,
                color = MaterialTheme.colorScheme.onSurface
            )
            Text(
                text = book.author,
                style = MaterialTheme.typography.bodySmall,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}

/**
 * List item book card for vertical lists (Recommendations)
 */
@Composable
fun BookCardListItem(
    book: Book,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Card(
        modifier = modifier
            .fillMaxWidth()
            .clickable(onClick = onClick),
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(
            containerColor = MaterialTheme.colorScheme.surface
        ),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(12.dp),
            horizontalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            // Book Cover
            BookCoverImage(
                coverUrl = book.coverUrl,
                bookTitle = book.title,
                modifier = Modifier
                    .width(70.dp)
                    .aspectRatio(2f / 3f),
                cornerRadius = 8.dp
            )
            
            // Book Info
            Column(
                modifier = Modifier.weight(1f),
                verticalArrangement = Arrangement.spacedBy(4.dp)
            ) {
                // Category & Availability
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(
                        text = book.category.uppercase(),
                        style = MaterialTheme.typography.labelSmall,
                        fontWeight = FontWeight.Bold,
                        color = Primary,
                        letterSpacing = 0.5.sp
                    )
                    
                    AvailabilityBadge(isAvailable = book.isAvailable)
                }
                
                // Title
                Text(
                    text = book.title,
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.Bold,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis,
                    color = MaterialTheme.colorScheme.onSurface
                )
                
                // Author
                Text(
                    text = book.author,
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
                
                Spacer(modifier = Modifier.height(4.dp))
                
                // Rating
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(4.dp)
                ) {
                    Icon(
                        imageVector = Icons.Filled.Star,
                        contentDescription = null,
                        modifier = Modifier.size(16.dp),
                        tint = Warning
                    )
                    Text(
                        text = String.format("%.1f", book.rating),
                        style = MaterialTheme.typography.labelMedium,
                        fontWeight = FontWeight.SemiBold,
                        color = MaterialTheme.colorScheme.onSurface
                    )
                    Text(
                        text = "• ${formatNumber(book.reviewCount)} peminjam",
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }
        }
    }
}

/**
 * Availability badge component — Blueprint Fase 8 (M-4): satu rumus.
 * Bila data eksemplar tersedia, selalu "X dari Y"; tanpa data eksemplar
 * tampil status sederhana (perilaku lama).
 */
@Composable
fun AvailabilityBadge(
    isAvailable: Boolean,
    modifier: Modifier = Modifier,
    copiesAvailable: Int? = null,
    copiesTotal: Int? = null
) {
    val label = if (copiesTotal != null && copiesTotal > 0 && copiesAvailable != null) {
        "$copiesAvailable dari $copiesTotal"
    } else null

    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(50),
        color = if (isAvailable) Primary.copy(alpha = 0.1f) else Color.Gray.copy(alpha = 0.1f)
    ) {
        Text(
            text = when {
                !isAvailable -> "Dipinjam"
                label != null -> "Tersedia • $label"
                else -> "Tersedia"
            },
            modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp),
            style = MaterialTheme.typography.labelSmall,
            fontWeight = FontWeight.Bold,
            color = if (isAvailable) Primary else Color.Gray
        )
    }
}

/**
 * Stock availability badge — Blueprint Fase 8 (M-4): rumus yang SAMA dengan
 * AvailabilityBadge ("X dari Y") bila data eksemplar ada.
 */
@Composable
fun StockBadge(
    availableStock: Int,
    isAvailable: Boolean,
    modifier: Modifier = Modifier,
    copiesAvailable: Int? = null,
    copiesTotal: Int? = null
) {
    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(6.dp),
        color = if (isAvailable) Primary.copy(alpha = 0.1f) else Secondary.copy(alpha = 0.15f),
        border = null
    ) {
        Row(
            modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            if (isAvailable) {
                Box(
                    modifier = Modifier
                        .size(6.dp)
                        .background(Primary, RoundedCornerShape(50))
                )
                Text(
                    // M-4: rumus tunggal — "X dari Y" bila data eksemplar ada.
                    text = if (copiesTotal != null && copiesTotal > 0 && copiesAvailable != null) {
                        "$copiesAvailable dari $copiesTotal"
                    } else {
                        "Tersedia: $availableStock"
                    },
                    style = MaterialTheme.typography.labelSmall,
                    fontWeight = FontWeight.Bold,
                    color = Primary
                )
            } else {
                Text(
                    text = "Dipinjam",
                    style = MaterialTheme.typography.labelSmall,
                    fontWeight = FontWeight.Bold,
                    color = Secondary
                )
            }
        }
    }
}

// Helper function
private fun formatNumber(number: Int): String {
    return when {
        number >= 1000 -> String.format("%.1fk", number / 1000f)
        else -> number.toString()
    }
}

// ==================== API RESPONSE-BASED COMPOSABLES ====================

/**
 * Compact book card for horizontal lists using API BookResponse
 * Used in HomeScreen for Popular Books and New Arrivals
 */
@Composable
fun ApiBookCardCompact(
    book: BookResponse,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    val baseUrl = remember { ApiConfig.getStorageBaseUrl() }
    val coverUrl = remember(book.cover) { book.getCoverUrl(baseUrl) }

    Column(
        modifier = modifier
            .width(120.dp)
            .clickable(onClick = onClick),
        verticalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        // Book Cover
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .aspectRatio(2f / 3f)
                .shadow(4.dp, RoundedCornerShape(12.dp))
                .clip(RoundedCornerShape(12.dp))
                .background(MaterialTheme.colorScheme.surfaceVariant)
        ) {
            BookCoverImage(
                coverUrl = coverUrl,
                bookTitle = book.title,
                modifier = Modifier.fillMaxSize(),
                cornerRadius = 12.dp
            )

            // Rating badge
            if (book.effectiveRating > 0f) {
                Surface(
                    modifier = Modifier
                        .align(Alignment.TopEnd)
                        .padding(8.dp),
                    shape = RoundedCornerShape(50),
                    color = MaterialTheme.colorScheme.surface.copy(alpha = 0.9f)
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 6.dp, vertical = 2.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(2.dp)
                    ) {
                        Icon(
                            imageVector = Icons.Filled.Star,
                            contentDescription = null,
                            modifier = Modifier.size(12.dp),
                            tint = Warning
                        )
                        Text(
                            text = String.format("%.1f", book.effectiveRating),
                            style = MaterialTheme.typography.labelSmall,
                            fontWeight = FontWeight.Bold
                        )
                    }
                }
            }
        }

        // Book Info
        Column(
            verticalArrangement = Arrangement.spacedBy(2.dp)
        ) {
            Text(
                text = book.title,
                style = MaterialTheme.typography.titleSmall,
                fontWeight = FontWeight.Bold,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis,
                color = MaterialTheme.colorScheme.onSurface
            )
            Text(
                text = book.author,
                style = MaterialTheme.typography.bodySmall,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}

/**
 * List item book card for vertical lists using API BookResponse
 * Used in HomeScreen for Recommendations
 */
@Composable
fun ApiBookCardListItem(
    book: BookResponse,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    val baseUrl = remember { ApiConfig.getStorageBaseUrl() }
    val coverUrl = remember(book.cover) { book.getCoverUrl(baseUrl) }
    val isAvailable = book.effectiveAvailable

    Card(
        modifier = modifier
            .fillMaxWidth()
            .clickable(onClick = onClick),
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(
            containerColor = MaterialTheme.colorScheme.surface
        ),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(12.dp),
            horizontalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            // Book Cover
            BookCoverImage(
                coverUrl = coverUrl,
                bookTitle = book.title,
                modifier = Modifier
                    .width(70.dp)
                    .aspectRatio(2f / 3f),
                cornerRadius = 8.dp
            )

            // Book Info
            Column(
                modifier = Modifier.weight(1f),
                verticalArrangement = Arrangement.spacedBy(4.dp)
            ) {
                // Category & Availability
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(
                        text = (book.category?.name ?: "").uppercase(),
                        style = MaterialTheme.typography.labelSmall,
                        fontWeight = FontWeight.Bold,
                        color = Primary,
                        letterSpacing = 0.5.sp
                    )

                    AvailabilityBadge(
                        isAvailable = isAvailable,
                        copiesAvailable = book.copiesAvailable,
                        copiesTotal = book.copiesTotal
                    )
                }

                // Title
                Text(
                    text = book.title,
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.Bold,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis,
                    color = MaterialTheme.colorScheme.onSurface
                )

                // Author
                Text(
                    text = book.author,
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )

                Spacer(modifier = Modifier.height(4.dp))

                // Rating
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(4.dp)
                ) {
                    Icon(
                        imageVector = Icons.Filled.Star,
                        contentDescription = null,
                        modifier = Modifier.size(16.dp),
                        tint = Warning
                    )
                    Text(
                        text = String.format("%.1f", book.effectiveRating),
                        style = MaterialTheme.typography.labelMedium,
                        fontWeight = FontWeight.SemiBold,
                        color = MaterialTheme.colorScheme.onSurface
                    )
                    Text(
                        text = "• ${formatNumber(book.effectiveReviewCount)} ulasan",
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }
        }
    }
}

