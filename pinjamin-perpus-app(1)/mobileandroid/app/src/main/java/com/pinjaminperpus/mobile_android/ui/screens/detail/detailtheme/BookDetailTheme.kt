package com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme

import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.R

/**
 * Token desain "Detail Buku" — hasil konversi 1:1 dari prototipe HTML
 * (Detail Buku PinjamInPerpus, frame 393×852).
 *
 * Semua nilai warna / ukuran huruf di file ini diambil langsung dari inline
 * style prototipe supaya hasil Compose sedekat mungkin dengan desain.
 */
object DetailColors {
    // ---- Permukaan ----
    val Paper = Color(0xFFFAF9F5)          // background halaman & header
    val Surface = Color(0xFFFFFFFF)         // input / kartu putih
    val Skeleton = Color(0xFFEDEAE0)        // placeholder loading
    val ChipBg = Color(0xFFEFEDE4)          // kotak info abu

    // ---- Tinta ----
    val Ink = Color(0xFF1F2622)             // judul & teks utama
    val InkBody = Color(0xFF2D3430)         // paragraf
    val InkSoft = Color(0xFF4A514C)         // teks sekunder terang
    val Muted = Color(0xFF6B716C)           // label / meta
    val MutedDeep = Color(0xFF7A7F7A)       // angka stok habis

    // ---- Garis ----
    val Line = Color(0xFFE7E4DC)            // divider utama
    val LineSoft = Color(0xFFEFECE4)        // divider antar komentar
    val Control = Color(0xFFD5D1C6)         // border tombol / input
    val CoverPlaceholderBorder = Color(0xFFE0DCD0)
    val CoverPlaceholderIcon = Color(0xFF8A8F89)

    // ---- Hijau (aksi utama) ----
    val Green = Color(0xFF477A56)
    val GreenDeep = Color(0xFF2F5A3D)
    val GreenSoft = Color(0xFFE8F0E9)
    val GreenBorder = Color(0xFFBFD5C5)

    // ---- Bintang ----
    val Star = Color(0xFFD69A2D)
    val StarEmpty = Color(0xFFD9D5CB)
    val StarText = Color(0xFF7A5410)

    // ---- Status ----
    val Danger = Color(0xFFA33B2E)
    val DangerSoft = Color(0xFFF8E9E6)
    val Warn = Color(0xFFB7791B)
    val WarnText = Color(0xFF7A4510)

    // ---- Nonaktif ----
    val DisabledBg = Color(0xFFE7E4DC)
    val DisabledFg = Color(0xFF9A9F99)
    val RadioOff = Color(0xFFB8B4A8)

    // ---- Toast ----
    val ToastDark = Color(0xFF1F2622)
    val Scrim = Color(0x73141816)           // rgba(20,24,22,.45)
}

/** Manrope — teks UI. */
val ManropeFamily = FontFamily(
    Font(R.font.manrope_400, FontWeight.Normal),
    Font(R.font.manrope_500, FontWeight.Medium),
    Font(R.font.manrope_600, FontWeight.SemiBold),
    Font(R.font.manrope_700, FontWeight.Bold),
    Font(R.font.manrope_800, FontWeight.ExtraBold)
)

/** DM Serif Display — judul serif. */
val SerifDisplayFamily = FontFamily(
    Font(R.font.dm_serif_display_400, FontWeight.Normal)
)

/**
 * Gaya teks yang dipakai berulang di layar detail.
 * Catatan: lineHeight mengikuti nilai `line-height` CSS prototipe (px ≈ sp).
 */
object DetailText {
    /** h1 hero: DM Serif 27 / 1.12 */
    val HeroTitle = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 27.sp,
        lineHeight = 30.sp,
        letterSpacing = (-0.005).em,
        color = DetailColors.Ink
    )

    /** h2 seksi: DM Serif 20 / 1.2 */
    val SectionTitle = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 20.sp,
        lineHeight = 24.sp,
        color = DetailColors.Ink
    )

    /** h2 sheet: DM Serif 22 */
    val SheetTitle = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 22.sp,
        lineHeight = 26.sp,
        color = DetailColors.Ink
    )

    /** Judul kosong / state: DM Serif 19–22 */
    val EmptyStateTitle = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 19.sp,
        lineHeight = 23.sp,
        color = DetailColors.Ink
    )

    /** Kicker genre: 11 / 700 / letter-spacing .09em / uppercase */
    val Kicker = TextStyle(
        fontFamily = ManropeFamily,
        fontWeight = FontWeight.Bold,
        fontSize = 11.sp,
        lineHeight = 14.sp,
        letterSpacing = 0.09.em,
        color = DetailColors.GreenDeep
    )

    /** Judul buku di kartu sampul */
    val CoverTitle = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 17.sp,
        lineHeight = 19.sp
    )

    /** Paragraf sinopsis: 14.5 / 1.75 */
    val Body = TextStyle(
        fontFamily = ManropeFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 14.5.sp,
        lineHeight = 25.sp,
        color = DetailColors.InkBody
    )

    /** Paragraf kecil: 13.5 / 1.55 */
    val BodySmall = TextStyle(
        fontFamily = ManropeFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 13.5.sp,
        lineHeight = 21.sp,
        color = DetailColors.Muted
    )

    /** Komentar: 14 / 1.65 */
    val Comment = TextStyle(
        fontFamily = ManropeFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 14.sp,
        lineHeight = 23.sp,
        color = DetailColors.InkBody
    )

    /** Meta harga/rilis: 12.5 / 1.65 */
    val Meta = TextStyle(
        fontFamily = ManropeFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 12.5.sp,
        lineHeight = 20.5.sp,
        color = DetailColors.Muted
    )

    /** Label kecil abu: 13 */
    val LabelSmall = TextStyle(
        fontFamily = ManropeFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 13.sp,
        lineHeight = 18.sp,
        color = DetailColors.Muted
    )

    /** Angka besar ketersediaan: DM Serif 40 */
    val BigNumber = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontWeight = FontWeight.Normal,
        fontSize = 40.sp,
        lineHeight = 40.sp
    )
}
