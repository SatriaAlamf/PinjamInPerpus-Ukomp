package com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme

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
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.DateRange
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage

// ====================================================================================
// TAG STATUS (.bg)
// ====================================================================================

enum class BadgeTone { Ok, Warn, Error, Info, Violet, Neutral }

@Composable
fun ActBadge(text: String, tone: BadgeTone, modifier: Modifier = Modifier) {
    val (bg, fg) = when (tone) {
        BadgeTone.Ok -> ActColors.GreenTint to ActColors.GreenDeep
        BadgeTone.Warn -> ActColors.AmberTint to ActColors.AmberText
        BadgeTone.Error -> ActColors.RedTint to ActColors.RedText
        BadgeTone.Info -> ActColors.BlueTint to ActColors.BlueText
        BadgeTone.Violet -> ActColors.VioletTint to ActColors.VioletText
        BadgeTone.Neutral -> ActColors.NeutralTint to ActColors.NeutralText
    }
    Box(
        modifier
            .clip(RoundedCornerShape(4.dp))
            .background(bg)
            .padding(horizontal = 7.dp, vertical = 2.dp)
    ) {
        Text(
            text = text,
            style = ActText.Badge.copy(color = fg),
            maxLines = 1
        )
    }
}

// ====================================================================================
// SAMPUL (.cv)
// ====================================================================================

/**
 * Sampul buku. Bila backend punya gambar, gambar dipakai apa adanya;
 * jika tidak, dipakai sampul generatif berwarna seperti prototype.
 * Satu bentuk untuk seluruh layar Aktivitas ("normal", konsisten).
 */
@Composable
fun ActCover(
    title: String,
    author: String?,
    coverUrl: String?,
    seed: Int,
    width: Dp = CoverWidth.Row,
    modifier: Modifier = Modifier
) {
    val style = CoverStyle.of(seed)
    val height = width * 1.5f
    val shape = RoundedCornerShape(5.dp)

    Box(
        modifier
            .size(width = width, height = height)
            .clip(shape)
            .background(style.bg)
    ) {
        if (!coverUrl.isNullOrBlank()) {
            AsyncImage(
                model = coverUrl,
                contentDescription = title,
                contentScale = ContentScale.Crop,
                modifier = Modifier.matchParentSize()
            )
        } else {
            Column(
                Modifier
                    .matchParentSize()
                    .padding(
                        start = width * 0.15f,
                        end = width * 0.09f,
                        top = width * 0.12f,
                        bottom = width * 0.12f
                    )
            ) {
                Text(
                    text = title,
                    fontSize = (width.value * 0.125f).sp,
                    lineHeight = (width.value * 0.135f).sp,
                    fontWeight = FontWeight.ExtraBold,
                    color = style.fg,
                    maxLines = 4,
                    overflow = TextOverflow.Ellipsis
                )
                if (width >= CoverWidth.Row && !author.isNullOrBlank()) {
                    Spacer(Modifier.weight(1f))
                    Text(
                        text = author.uppercase(),
                        fontSize = (width.value * 0.06f).sp,
                        lineHeight = (width.value * 0.075f).sp,
                        fontWeight = FontWeight.Bold,
                        letterSpacing = 0.08.em,
                        color = style.fg.copy(alpha = 0.88f),
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis
                    )
                }
            }
            // Efek punggung buku (::after)
            Canvas(Modifier.matchParentSize()) {
                val spine = size.width * 0.12f
                drawRect(
                    color = Color.Black.copy(alpha = 0.16f),
                    topLeft = Offset(size.width * 0.05f, 0f),
                    size = androidx.compose.ui.geometry.Size(width = size.width * 0.02f, height = size.height)
                )
                drawRect(
                    color = Color.White.copy(alpha = 0.24f),
                    topLeft = Offset(0f, 0f),
                    size = androidx.compose.ui.geometry.Size(width = spine * 0.25f, height = size.height)
                )
            }
        }
    }
}


// ====================================================================================
// PROGRESS MASA PINJAM (.bar / .pgd / .pgf)
// ====================================================================================

@Composable
fun ActProgressBar(fraction: Float, color: Color, modifier: Modifier = Modifier) {
    Box(
        modifier
            .fillMaxWidth()
            .height(8.dp)
            .clip(RoundedCornerShape(4.dp))
            .background(ActColors.Line)
    ) {
        Box(
            Modifier
                .fillMaxWidth(fraction.coerceIn(0f, 1f))
                .fillMaxHeight()
                .clip(RoundedCornerShape(4.dp))
                .background(color)
        )
    }
}

/** Pasangan label + nilai tanggal (.pgd). */
@Composable
fun ActDatePair(
    startLabel: String,
    startValue: String,
    endLabel: String,
    endValue: String,
    modifier: Modifier = Modifier
) {
    Row(modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        Column {
            Text(startLabel, style = ActText.Label)
            Spacer(Modifier.height(2.dp))
            Text(startValue, style = ActText.Small.copy(fontWeight = FontWeight.Bold, color = ActColors.Title))
        }
        Column(horizontalAlignment = Alignment.End) {
            Text(endLabel, style = ActText.Label, textAlign = TextAlign.End)
            Spacer(Modifier.height(2.dp))
            Text(
                endValue,
                style = ActText.Small.copy(fontWeight = FontWeight.Bold, color = ActColors.Title),
                textAlign = TextAlign.End
            )
        }
    }
}

// ====================================================================================
// TOMBOL (.btn)
// ====================================================================================

enum class ActButtonStyle { Primary, Secondary, Text, Disabled, Danger }

@Composable
fun ActButton(
    label: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    style: ActButtonStyle = ActButtonStyle.Primary,
    small: Boolean = false,
    enabled: Boolean = style != ActButtonStyle.Disabled,
    loading: Boolean = false
) {
    val height = if (small) 36.dp else 44.dp
    val shape = RoundedCornerShape(8.dp)
    val contentColor = when (style) {
        ActButtonStyle.Primary -> Color.White
        ActButtonStyle.Secondary -> ActColors.GreenDeep
        ActButtonStyle.Text -> ActColors.Green
        ActButtonStyle.Disabled -> ActColors.DisabledFg
        ActButtonStyle.Danger -> ActColors.RedText
    }
    val container = when (style) {
        ActButtonStyle.Primary -> ActColors.Green
        ActButtonStyle.Secondary -> ActColors.White
        ActButtonStyle.Text -> Color.Transparent
        ActButtonStyle.Disabled -> ActColors.DisabledBg
        ActButtonStyle.Danger -> ActColors.White
    }
    val border = when (style) {
        ActButtonStyle.Secondary -> ActColors.Line2
        ActButtonStyle.Danger -> Color(0xFFE7B8B0)
        else -> null
    }
    val textStyle = (if (small) ActText.ButtonSmall else ActText.Button).copy(color = contentColor)

    Row(
        modifier
            .height(height)
            .then(if (border != null) Modifier.border(1.dp, border, shape) else Modifier)
            .clip(shape)
            .background(container)
            .clickable(enabled = enabled && !loading, onClick = onClick)
            .padding(horizontal = if (style == ActButtonStyle.Text) 6.dp else 16.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.Center
    ) {
        if (loading) {
            ActSpinner(color = contentColor, size = 14.dp)
            Spacer(Modifier.width(8.dp))
        }
        Text(
            text = label,
            style = textStyle,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
    }
}

@Composable
fun ActSpinner(color: Color = Color.White, size: Dp = 16.dp) {
    val transition = rememberInfiniteTransition(label = "actSpin")
    val angle by transition.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(animation = tween(800), repeatMode = RepeatMode.Restart),
        label = "actSpinAngle"
    )
    Canvas(Modifier.size(size)) {
        val stroke = 2f * density
        drawArc(
            color = color.copy(alpha = 0.35f),
            startAngle = 0f,
            sweepAngle = 360f,
            useCenter = false,
            topLeft = Offset(stroke / 2, stroke / 2),
            size = androidx.compose.ui.geometry.Size(this.size.width - stroke, this.size.height - stroke),
            style = androidx.compose.ui.graphics.drawscope.Stroke(stroke)
        )
        drawArc(
            color = color,
            startAngle = -90f + angle,
            sweepAngle = 90f,
            useCenter = false,
            topLeft = Offset(stroke / 2, stroke / 2),
            size = androidx.compose.ui.geometry.Size(this.size.width - stroke, this.size.height - stroke),
            style = androidx.compose.ui.graphics.drawscope.Stroke(stroke)
        )
    }
}

// ====================================================================================
// BARIS KEY-VALUE (.kv)
// ====================================================================================

@Composable
fun ActKeyValueRow(
    label: String,
    value: String,
    modifier: Modifier = Modifier,
    big: Boolean = false,
    showDivider: Boolean = true
) {
    Column(modifier.fillMaxWidth()) {
        Row(
            Modifier.fillMaxWidth().padding(vertical = 10.dp),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.Top
        ) {
            Text(
                text = label,
                style = if (big) {
                    ActText.KeyValueStrong.copy(fontSize = 13.sp)
                } else ActText.KeyValue,
                modifier = Modifier.weight(1f)
            )
            Spacer(Modifier.width(16.dp))
            Text(
                text = value,
                style = if (big) ActText.KeyValueStrong.copy(fontSize = 16.sp)
                else ActText.KeyValueStrong,
                textAlign = TextAlign.End,
                modifier = Modifier.weight(1.2f)
            )
        }
        if (showDivider) {
            Box(Modifier.fillMaxWidth().height(1.dp).background(ActColors.Line))
        }
    }
}

// ====================================================================================
// KOTAK INFORMASI (.al)
// ====================================================================================

@Composable
fun ActAlert(
    text: String,
    tone: BadgeTone,
    modifier: Modifier = Modifier,
    icon: ImageVector = Icons.Outlined.ErrorOutline
) {
    val (bg, fg) = when (tone) {
        BadgeTone.Ok -> ActColors.GreenTint to ActColors.GreenDeep
        BadgeTone.Warn -> ActColors.AmberTint to ActColors.AmberText
        BadgeTone.Error -> ActColors.RedTint to ActColors.RedText
        BadgeTone.Info -> ActColors.BlueTint to ActColors.BlueText
        BadgeTone.Violet -> ActColors.VioletTint to ActColors.VioletText
        BadgeTone.Neutral -> ActColors.NeutralTint to ActColors.NeutralText
    }
    Row(
        modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(6.dp))
            .background(bg)
            .padding(horizontal = 10.dp, vertical = 9.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        Icon(icon, contentDescription = null, tint = fg, modifier = Modifier.size(16.dp))
        Text(
            text = text,
            fontSize = 12.5.sp,
            lineHeight = 17.sp,
            fontWeight = FontWeight.Medium,
            color = fg
        )
    }
}

// ====================================================================================
// JUDUL BAGIAN
// ====================================================================================

@Composable
fun ActSectionRow(
    title: String,
    trailing: String? = null,
    modifier: Modifier = Modifier
) {
    Row(
        modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 12.dp),
        horizontalArrangement = Arrangement.SpaceBetween,
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(title, style = ActText.SectionTitle)
        if (trailing != null) {
            Text(trailing, style = ActText.Extra.copy(fontWeight = FontWeight.Bold))
        }
    }
}

/** Label grup bulan pada tab Riwayat (.gh .lb). */
@Composable
fun ActMonthHeader(label: String) {
    Box(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 14.dp, bottom = 8.dp)) {
        Text(label.uppercase(), style = ActText.Label)
    }
}

// ====================================================================================
// CHIP FILTER & KOLOM PENCARIAN
// ====================================================================================

@Composable
fun ActChip(
    label: String,
    active: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    leadingIcon: ImageVector? = null
) {
    Row(
        modifier
            .height(36.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(if (active) ActColors.GreenTint else ActColors.White)
            .border(1.dp, if (active) ActColors.Green else ActColors.Line2, RoundedCornerShape(8.dp))
            .clickable(onClick = onClick)
            .padding(horizontal = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp)
    ) {
        if (leadingIcon != null) {
            Icon(
                leadingIcon,
                contentDescription = null,
                tint = if (active) ActColors.GreenDeep else ActColors.Text,
                modifier = Modifier.size(16.dp)
            )
        }
        Text(
            text = label,
            fontSize = 13.sp,
            fontWeight = if (active) FontWeight.Bold else FontWeight.SemiBold,
            color = if (active) ActColors.GreenDeep else ActColors.Text,
            maxLines = 1
        )
    }
}

@Composable
fun ActSearchField(
    value: String,
    onValueChange: (String) -> Unit,
    placeholder: String,
    modifier: Modifier = Modifier
) {
    Row(
        modifier
            .fillMaxWidth()
            .height(48.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(ActColors.Bg)
            .border(1.dp, ActColors.Line, RoundedCornerShape(12.dp))
            .padding(horizontal = 14.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Icon(
            Icons.Outlined.Search,
            contentDescription = null,
            tint = ActColors.Muted,
            modifier = Modifier.size(20.dp)
        )
        Spacer(Modifier.width(10.dp))
        Box(Modifier.weight(1f)) {
            if (value.isEmpty()) {
                Text(placeholder, fontSize = 14.sp, color = ActColors.Muted)
            }
            BasicTextField(
                value = value,
                onValueChange = onValueChange,
                singleLine = true,
                textStyle = ActText.Small.copy(color = ActColors.Text, fontSize = 14.sp),
                cursorBrush = SolidColor(ActColors.Green),
                modifier = Modifier.fillMaxWidth()
            )
        }
    }
}

// ====================================================================================
// STATE KOSONG & SKELETON
// ====================================================================================

@Composable
fun ActEmptyState(
    icon: ImageVector,
    title: String,
    message: String,
    modifier: Modifier = Modifier,
    action: (@Composable () -> Unit)? = null
) {
    Column(
        modifier
            .fillMaxWidth()
            .padding(horizontal = 32.dp, vertical = 48.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            Modifier
                .size(72.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(ActColors.GreenTint),
            contentAlignment = Alignment.Center
        ) {
            Icon(icon, contentDescription = null, tint = ActColors.Green, modifier = Modifier.size(32.dp))
        }
        Spacer(Modifier.height(16.dp))
        Text(title, style = ActText.SubSection.copy(fontSize = 18.sp, lineHeight = 24.sp), textAlign = TextAlign.Center)
        Spacer(Modifier.height(8.dp))
        Text(
            text = message,
            style = ActText.Small.copy(color = ActColors.Muted),
            textAlign = TextAlign.Center
        )
        if (action != null) {
            Spacer(Modifier.height(16.dp))
            action()
        }
    }
}

@Composable
fun ActSkeletonBox(modifier: Modifier = Modifier, alpha: Float) {
    Box(modifier.clip(RoundedCornerShape(4.dp)).background(ActColors.Skeleton.copy(alpha = alpha)))
}

@Composable
fun actPulseAlpha(): Float {
    val transition = rememberInfiniteTransition(label = "actPulse")
    val alpha by transition.animateFloat(
        initialValue = 1f,
        targetValue = 0.45f,
        animationSpec = infiniteRepeatable(animation = tween(700), repeatMode = RepeatMode.Reverse),
        label = "actPulseAlpha"
    )
    return alpha
}
