package com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme

import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.clipRect
import androidx.compose.ui.graphics.drawscope.translate
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse

// ====================================================================================
// BINTANG (bentuk mengikuti path prototipe, mendukung 0.5 bintang)
// ====================================================================================

private val STAR_POINTS = listOf(
    12f to 2.5f, 14.9f to 8.5f, 21.5f to 9.4f, 16.7f to 14f, 17.9f to 20.5f,
    12f to 17.4f, 6.1f to 20.5f, 7.3f to 14f, 2.5f to 9.4f, 9.1f to 8.5f
)

private fun starPath(sizePx: Float): Path {
    val scale = sizePx / 24f
    val path = Path()
    STAR_POINTS.forEachIndexed { index, (x, y) ->
        val px = x * scale
        val py = y * scale
        if (index == 0) path.moveTo(px, py) else path.lineTo(px, py)
    }
    path.close()
    return path
}

/** Satu bintang: `fraction` 0f / .5f / 1f dari kiri terisi warna emas. */
@Composable
fun DetailStar(
    fraction: Float,
    size: Dp,
    modifier: Modifier = Modifier,
    emptyColor: Color = DetailColors.StarEmpty,
    fillColor: Color = DetailColors.Star,
    strokeColor: Color? = null
) {
    Canvas(modifier = modifier.size(size)) {
        val path = starPath(this.size.minDimension)
        drawPath(path, color = emptyColor)
        if (fraction > 0f) {
            clipRect(right = this.size.width * fraction.coerceIn(0f, 1f)) {
                drawPath(path, color = fillColor)
            }
        }
        if (strokeColor != null) {
            drawPath(path, color = strokeColor, style = androidx.compose.ui.graphics.drawscope.Stroke(width = 1.7f * density))
        }
    }
}

/** Baris 5 bintang pecahan — hero & ringkasan. */
@Composable
fun DetailStarRow(
    value: Float,
    size: Dp,
    gap: Dp = 1.dp,
    modifier: Modifier = Modifier
) {
    Row(modifier = modifier, horizontalArrangement = Arrangement.spacedBy(gap)) {
        for (i in 0 until 5) {
            val fraction = when {
                value >= i + 1 -> 1f
                value >= i + 0.5f -> 0.5f
                else -> 0f
            }
            DetailStar(fraction = fraction, size = size)
        }
    }
}

/** Bintang kecil satu warna (meta rating). */
@Composable
fun DetailStarSolid(size: Dp, color: Color = DetailColors.Star) {
    DetailStar(fraction = 1f, size = size, emptyColor = color)
}

// ====================================================================================
// SKELETON (animasi dcPulse 1.4s)
// ====================================================================================

@Composable
fun rememberPulseAlpha(): Float {
    val transition = rememberInfiniteTransition(label = "pulse")
    val alpha by transition.animateFloat(
        initialValue = 1f,
        targetValue = 0.45f,
        animationSpec = infiniteRepeatable(
            animation = tween(700),
            repeatMode = RepeatMode.Reverse
        ),
        label = "pulseAlpha"
    )
    return alpha
}

@Composable
fun SkeletonBox(
    modifier: Modifier = Modifier,
    radius: Dp = 4.dp,
    alpha: Float = rememberPulseAlpha()
) {
    Box(
        modifier
            .clip(RoundedCornerShape(radius))
            .background(DetailColors.Skeleton.copy(alpha = alpha))
    )
}

// ====================================================================================
// SAMPUL BUKU
// ====================================================================================

private val COVER_PALETTES = listOf(
    Triple(Color(0xFF24384A), Color(0xFF3F5C73), Color(0xFFF2E6CF)),
    Triple(Color(0xFF7A3B2E), Color(0xFFC9694F), Color(0xFFF6E7DC)),
    Triple(Color(0xFFE2BE6A), Color(0xFFC28F2C), Color(0xFF2B2410)),
    Triple(Color(0xFF2F5A4A), Color(0xFF4F8068), Color(0xFFE8F0E9)),
    Triple(Color(0xFF5B4636), Color(0xFFA9825F), Color(0xFFF2E6D6)),
    Triple(Color(0xFFD8CBB4), Color(0xFFB49A6E), Color(0xFF2B261C)),
    Triple(Color(0xFF33524A), Color(0xFF6E9A8C), Color(0xFFE6F0EC)),
    Triple(Color(0xFF8A5A44), Color(0xFFD49A7B), Color(0xFFFAECE2))
)

private fun paletteFor(seed: Int): Triple<Color, Color, Color> =
    COVER_PALETTES[((seed % COVER_PALETTES.size) + COVER_PALETTES.size) % COVER_PALETTES.size]

/**
 * Sampul buku pada hero: memakai gambar asli dari backend bila ada,
 * jika tidak memakai sampul generatif seperti prototipe.
 */
@Composable
fun DetailCover(
    book: BookResponse?,
    coverUrl: String?,
    modifier: Modifier = Modifier,
    width: Dp = 148.dp,
    height: Dp = 222.dp,
    titleSize: androidx.compose.ui.unit.TextUnit = 17.sp,
    showAuthor: Boolean = true
) {
    val palette = paletteFor(book?.id ?: 0)
    val shape = RoundedCornerShape(6.dp)

    Box(
        modifier = modifier
            .size(width = width, height = height)
            .clip(shape)
            .background(palette.first)
    ) {
        // Lingkaran aksen di kanan bawah (dekorasi prototipe)
        Canvas(Modifier.matchParentSize()) {
            drawCircle(
                color = palette.second,
                radius = size.minDimension * 0.45f,
                center = Offset(size.width + size.minDimension * 0.15f, size.height + size.minDimension * 0.15f)
            )
        }
        Column(
            Modifier
                .fillMaxSize()
                .padding(if (width < 120.dp) 10.dp else 14.dp),
            verticalArrangement = Arrangement.SpaceBetween
        ) {
            if (showAuthor && width >= 120.dp) {
                Text(
                    text = book?.author.orEmpty().uppercase(),
                    fontSize = 7.5.sp,
                    fontWeight = FontWeight.Bold,
                    letterSpacing = 0.2.em,
                    color = palette.third.copy(alpha = 0.85f),
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
            }
            Text(
                text = book?.title.orEmpty(),
                style = DetailText.CoverTitle.copy(fontSize = titleSize),
                color = palette.third,
                maxLines = if (width < 120.dp) 4 else 5,
                overflow = TextOverflow.Ellipsis
            )
        }
        if (!coverUrl.isNullOrBlank()) {
            AsyncImage(
                model = coverUrl,
                contentDescription = book?.title,
                contentScale = ContentScale.Crop,
                modifier = Modifier.matchParentSize()
            )
        }
    }
}

/** Sampul untuk kartu carousel 104×156. */
@Composable
fun MiniCover(book: BookResponse, coverUrl: String?, modifier: Modifier = Modifier) {
    val palette = paletteFor(book.id)
    val shape = RoundedCornerShape(4.dp)
    Box(
        modifier
            .size(width = 104.dp, height = 156.dp)
            .shadow(2.dp, shape)
            .clip(shape)
            .background(palette.first)
    ) {
        Canvas(Modifier.matchParentSize()) {
            drawCircle(
                color = palette.second,
                radius = size.minDimension * 0.43f,
                center = Offset(size.width + size.minDimension * 0.1f, size.height + size.minDimension * 0.1f)
            )
        }
        Text(
            text = book.title,
            style = DetailText.CoverTitle.copy(fontSize = 13.sp, lineHeight = 14.5.sp),
            color = palette.third,
            maxLines = 4,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier.padding(10.dp)
        )
        if (!coverUrl.isNullOrBlank()) {
            AsyncImage(
                model = coverUrl,
                contentDescription = book.title,
                contentScale = ContentScale.Crop,
                modifier = Modifier.matchParentSize()
            )
        }
    }
}

// ====================================================================================
// LAIN-LAIN
// ====================================================================================

/** Judul seksi serif + subteks opsional. */
@Composable
fun SectionHeading(
    title: String,
    subtitle: String? = null,
    modifier: Modifier = Modifier
) {
    Column(modifier) {
        Text(title, style = DetailText.SectionTitle)
        if (subtitle != null) {
            Spacer(Modifier.height(4.dp))
            Text(subtitle, style = DetailText.LabelSmall)
        }
    }
}

/** Titik radio untuk status bacaan / alasan laporan. */
@Composable
fun RadioDot(selected: Boolean) {
    Box(
        Modifier
            .size(20.dp)
            .border(2.dp, if (selected) DetailColors.Green else DetailColors.RadioOff, CircleShape),
        contentAlignment = Alignment.Center
    ) {
        if (selected) {
            Box(Modifier.size(10.dp).background(DetailColors.Green, CircleShape))
        }
    }
}

/** Avatar inisial bulat. */
@Composable
fun InitialAvatar(
    initials: String,
    size: Dp,
    background: Color = DetailColors.GreenSoft,
    fontSize: androidx.compose.ui.unit.TextUnit = 12.sp
) {
    Box(
        Modifier.size(size).background(background, CircleShape),
        contentAlignment = Alignment.Center
    ) {
        Text(
            text = initials,
            fontFamily = ManropeFamily,
            fontWeight = FontWeight.ExtraBold,
            fontSize = fontSize,
            color = DetailColors.InkBody
        )
    }
}

/**
 * Avatar pembaca: memakai foto profil asli bila ada, dan jatuh ke inisial
 * saat foto belum diunggah atau gagal dimuat.
 */
@Composable
fun DetailAvatar(
    imageUrl: String?,
    initials: String,
    size: Dp,
    modifier: Modifier = Modifier,
    background: Color = DetailColors.GreenSoft,
    fontSize: androidx.compose.ui.unit.TextUnit = 12.sp
) {
    Box(
        modifier
            .size(size)
            .clip(CircleShape)
            .background(background),
        contentAlignment = Alignment.Center
    ) {
        if (!imageUrl.isNullOrBlank()) {
            AsyncImage(
                model = imageUrl,
                contentDescription = "Foto profil $initials",
                contentScale = ContentScale.Crop,
                modifier = Modifier.matchParentSize()
            )
        } else {
            Text(
                text = initials,
                fontFamily = ManropeFamily,
                fontWeight = FontWeight.ExtraBold,
                fontSize = fontSize,
                color = DetailColors.InkBody
            )
        }
    }
}

/** Spinner kecil putih di dalam tombol. */
@Composable
fun ButtonSpinner(
    color: Color = Color.White,
    track: Color = Color.White.copy(alpha = 0.4f),
    size: Dp = 16.dp
) {
    val transition = rememberInfiniteTransition(label = "spin")
    val angle by transition.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(animation = tween(800), repeatMode = RepeatMode.Restart),
        label = "spinAngle"
    )
    Canvas(Modifier.size(size)) {
        val stroke = 2f * density
        drawArc(
            color = track,
            startAngle = 0f,
            sweepAngle = 360f,
            useCenter = false,
            topLeft = Offset(stroke / 2, stroke / 2),
            size = Size(this.size.width - stroke, this.size.height - stroke),
            style = androidx.compose.ui.graphics.drawscope.Stroke(stroke)
        )
        drawArc(
            color = color,
            startAngle = -90f + angle,
            sweepAngle = 90f,
            useCenter = false,
            topLeft = Offset(stroke / 2, stroke / 2),
            size = Size(this.size.width - stroke, this.size.height - stroke),
            style = androidx.compose.ui.graphics.drawscope.Stroke(stroke)
        )
    }
}

/** Toast mengambang di atas bottom bar (bg #1F2622 / #A33B2E). */
@Composable
fun DetailToast(
    message: String?,
    isError: Boolean,
    modifier: Modifier = Modifier
) {
    if (message.isNullOrBlank()) return
    Box(modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
        Box(
            Modifier
                .clip(RoundedCornerShape(10.dp))
                .background(if (isError) DetailColors.Danger else DetailColors.ToastDark)
                .padding(horizontal = 16.dp, vertical = 11.dp)
        ) {
            Text(
                text = message,
                color = Color.White,
                fontSize = 13.sp,
                fontWeight = FontWeight.SemiBold,
                lineHeight = 18.sp,
                textAlign = TextAlign.Center,
                fontFamily = ManropeFamily
            )
        }
    }
}

/**
 * Spinner / util lain selesai di atas.
 */
