package com.pinjaminperpus.mobile_android.ui.components

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import coil.compose.SubcomposeAsyncImage
import com.pinjaminperpus.mobile_android.ui.theme.Primary

/**
 * Reusable Book Cover Image component that loads images from URL
 * Falls back to a placeholder with book initials if no URL is provided or loading fails
 */
@Composable
fun BookCoverImage(
    coverUrl: String?,
    bookTitle: String,
    modifier: Modifier = Modifier,
    cornerRadius: Dp = 12.dp
) {
    Box(
        modifier = modifier
            .clip(RoundedCornerShape(cornerRadius)),
        contentAlignment = Alignment.Center
    ) {
        if (coverUrl != null) {
            SubcomposeAsyncImage(
                model = coverUrl,
                contentDescription = "Cover of $bookTitle",
                modifier = Modifier.fillMaxSize(),
                contentScale = ContentScale.Crop,
                loading = {
                    // Loading state with placeholder
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .background(
                                Brush.verticalGradient(
                                    colors = listOf(
                                        Primary.copy(alpha = 0.3f),
                                        Primary.copy(alpha = 0.1f)
                                    )
                                )
                            ),
                        contentAlignment = Alignment.Center
                    ) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(24.dp),
                            color = Primary,
                            strokeWidth = 2.dp
                        )
                    }
                },
                error = {
                    // Error state - show placeholder
                    BookCoverPlaceholder(bookTitle = bookTitle)
                }
            )
        } else {
            // No URL - show placeholder
            BookCoverPlaceholder(bookTitle = bookTitle)
        }
    }
}

/**
 * Placeholder for book cover when no image is available
 */
@Composable
private fun BookCoverPlaceholder(
    bookTitle: String,
    modifier: Modifier = Modifier
) {
    Box(
        modifier = modifier
            .fillMaxSize()
            .background(
                Brush.verticalGradient(
                    colors = listOf(
                        Primary.copy(alpha = 0.3f),
                        Primary.copy(alpha = 0.1f)
                    )
                )
            ),
        contentAlignment = Alignment.Center
    ) {
        Text(
            text = bookTitle.take(2).uppercase(),
            style = MaterialTheme.typography.headlineMedium,
            color = Primary,
            fontWeight = FontWeight.Bold
        )
    }
}

/**
 * Banner Image component that loads images from URL
 */
@Composable
fun BannerImage(
    imageUrl: String?,
    title: String,
    modifier: Modifier = Modifier,
    overlayColor: Color = Color.Black.copy(alpha = 0.4f)
) {
    Box(
        modifier = modifier,
        contentAlignment = Alignment.Center
    ) {
        if (imageUrl != null) {
            SubcomposeAsyncImage(
                model = imageUrl,
                contentDescription = title,
                modifier = Modifier.fillMaxSize(),
                contentScale = ContentScale.Crop,
                loading = {
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .background(Primary.copy(alpha = 0.3f)),
                        contentAlignment = Alignment.Center
                    ) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(24.dp),
                            color = Color.White,
                            strokeWidth = 2.dp
                        )
                    }
                },
                error = {
                    // Error state - gradient background
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .background(
                                Brush.verticalGradient(
                                    colors = listOf(
                                        Primary.copy(alpha = 0.5f),
                                        Primary.copy(alpha = 0.8f)
                                    )
                                )
                            )
                    )
                }
            )
            // Overlay for better text readability
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .background(overlayColor)
            )
        } else {
            // No URL - gradient background
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .background(
                        Brush.verticalGradient(
                            colors = listOf(
                                Primary.copy(alpha = 0.5f),
                                Primary.copy(alpha = 0.8f)
                            )
                        )
                    )
            )
        }
    }
}
