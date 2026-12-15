package com.pinjaminperpus.mobile_android.ui.screens.home.hometheme

import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
// Keluarga font yang sama dengan halaman Detail Buku (Manrope + DM Serif Display)
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.ManropeFamily as HomeManrope
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.SerifDisplayFamily as HomeSerif

/**
 * Token Beranda, diambil dari stylesheet prototipe
 * "PinjamIn Perpus — Home" (kelas `.search`, `.eb`, `.hd`, `.sb`, `.cta2`,
 * `.sh2`, `.ssub`, `.lnk`, `.tile`, `.tl`, `.cv`, `.ct`, `.ca`, `.bt`, `.ba`,
 * `.tag`, `.rk`).
 */
object HomeColors {
    val Bg = Color(0xFFF7F8F7)
    val White = Color(0xFFFFFFFF)
    val Line = Color(0xFFE5E7E5)
    val Title = Color(0xFF171A18)
    val Body = Color(0xFF262A27)
    val Muted = Color(0xFF6A706B)
    val Rank = Color(0xFF7C827D)
    val Green = Color(0xFF477A56)
    val GreenDeep = Color(0xFF264B35)
    val GreenTint = Color(0xFFE8F0E9)
    val TagBg = Color(0xFFE8F0E9)
    val TagInk = Color(0xFF264B35)
    val CoverInk = Color(0xFFF7F8F7)
}

val HomeManropeFamily = HomeManrope

val HomeSerifFamily = HomeSerif

object HomeText {
    val SearchPlaceholder = TextStyle(fontFamily = HomeManrope, fontSize = 14.sp, lineHeight = 19.sp, fontWeight = FontWeight.Medium, color = HomeColors.Muted)
    /** Judul bagian memakai DM Serif Display, sama seperti `.SectionTitle` di Detail Buku. */
    val SectionTitle = TextStyle(fontFamily = HomeSerif, fontSize = 21.sp, lineHeight = 27.sp, color = HomeColors.Title)
    val SectionSub = TextStyle(fontFamily = HomeManrope, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.Medium, color = HomeColors.Muted)
    val Link = TextStyle(fontFamily = HomeManrope, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.Bold, color = HomeColors.Green)
    val Kicker = TextStyle(fontFamily = HomeManrope, fontSize = 10.5.sp, lineHeight = 14.sp, fontWeight = FontWeight.Bold, color = Color.White)
    val BannerTitle = TextStyle(fontFamily = HomeSerif, fontSize = 26.sp, lineHeight = 28.sp, color = Color.White)
    val BannerSub = TextStyle(fontFamily = HomeManrope, fontSize = 12.sp, lineHeight = 16.sp, fontWeight = FontWeight.Medium, color = Color.White)
    val Cta = TextStyle(fontFamily = HomeManrope, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.Bold, color = HomeColors.GreenDeep)
    val TileLabel = TextStyle(fontFamily = HomeManrope, fontSize = 11.5.sp, lineHeight = 14.sp, fontWeight = FontWeight.Bold, color = Color.White)
    val TileLabelBig = TextStyle(fontFamily = HomeManrope, fontSize = 15.sp, lineHeight = 19.sp, fontWeight = FontWeight.Bold, color = Color.White)
    val BookTitle = TextStyle(fontFamily = HomeSerif, fontSize = 15.sp, lineHeight = 19.sp, color = HomeColors.Title)
    val BookAuthor = TextStyle(fontFamily = HomeManrope, fontSize = 12.5.sp, lineHeight = 17.sp, fontWeight = FontWeight.Medium, color = HomeColors.Muted)
    val Tag = TextStyle(fontFamily = HomeManrope, fontSize = 11.sp, lineHeight = 16.sp, fontWeight = FontWeight.Bold, color = HomeColors.TagInk)
    val Rank = TextStyle(fontFamily = HomeSerif, fontSize = 32.sp, lineHeight = 36.sp, color = HomeColors.Rank)
    val RowTitle = TextStyle(fontFamily = HomeSerif, fontSize = 16.sp, lineHeight = 20.sp, color = HomeColors.Title)
    val RowAuthor = TextStyle(fontFamily = HomeManrope, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.Medium, color = HomeColors.Muted)
    val RowCount = TextStyle(fontFamily = HomeManrope, fontSize = 12.5.sp, lineHeight = 16.sp, fontWeight = FontWeight.Bold, color = HomeColors.Green)
    val Loading = TextStyle(fontFamily = HomeManrope, fontSize = 12.5.sp, lineHeight = 17.sp, fontWeight = FontWeight.SemiBold, color = HomeColors.Muted)
    val CoverTitle = TextStyle(fontFamily = HomeManrope, fontSize = 12.sp, lineHeight = 13.sp, fontWeight = FontWeight.ExtraBold, color = HomeColors.CoverInk)
    val CoverAuthor = TextStyle(fontFamily = HomeManrope, fontSize = 7.sp, lineHeight = 9.sp, fontWeight = FontWeight.Bold, color = HomeColors.CoverInk)
    val SheetTitle = TextStyle(fontFamily = HomeSerif, fontSize = 17.sp, lineHeight = 21.sp, color = HomeColors.Title)
    val SheetAction = TextStyle(fontFamily = HomeManrope, fontSize = 15.sp, lineHeight = 20.sp, fontWeight = FontWeight.SemiBold, color = HomeColors.Body)
    val Empty = TextStyle(fontFamily = HomeManrope, fontSize = 13.sp, lineHeight = 19.sp, fontWeight = FontWeight.Medium, color = HomeColors.Muted)
}
