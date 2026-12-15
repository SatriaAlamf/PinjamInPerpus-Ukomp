package com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme

import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.ManropeFamily
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.SerifDisplayFamily

/**
 * Token desain "Aktivitas" — konversi 1:1 dari prototype
 * `PinjamIn Perpus — Aktivitas.html` (16 frame, kanvas 393px).
 *
 * Nilai warna diambil apa adanya dari blok `:root` pada stylesheet bersama
 * (`--bg`, `--bd`, `--g`, `--am`, `--rd`, `--bl`, `--vi`, `--nt`, dst).
 */
object ActColors {
    // Permukaan
    val Bg = Color(0xFFF7F8F7)
    val White = Color(0xFFFFFFFF)
    val Skeleton = Color(0xFFE9ECE9)

    // Garis
    val Line = Color(0xFFE5E7E5)   // --bd
    val Line2 = Color(0xFFD3D8D4)  // --bd2

    // Tinta
    val Text = Color(0xFF262A27)   // --tx
    val Title = Color(0xFF171A18)  // --t1
    val Muted = Color(0xFF6A706B)  // --mu
    val Chevron = Color(0xFF9AA09B)

    // Hijau (utama)
    val Green = Color(0xFF477A56)  // --g
    val GreenDeep = Color(0xFF264B35) // --gd
    val GreenTint = Color(0xFFE8F0E9) // --gt

    // Amber (peringatan)
    val Amber = Color(0xFFE3A008)  // --am
    val AmberTint = Color(0xFFFFF4D6) // --amt
    val AmberText = Color(0xFF744A00) // --amx

    // Merah (bahaya)
    val Red = Color(0xFFC4402B)    // --rd
    val RedTint = Color(0xFFFCEBE7) // --rdt
    val RedText = Color(0xFF9A2C1B) // --rdx

    // Biru (info)
    val Blue = Color(0xFF2B6190)   // --bl
    val BlueTint = Color(0xFFE6EFF8) // --blt
    val BlueText = Color(0xFF1F4A70) // --blx

    // Violet (proses)
    val Violet = Color(0xFF5B43B0) // --vi
    val VioletTint = Color(0xFFEDE9FA) // --vit
    val VioletText = Color(0xFF42308A) // --vix

    // Netral
    val NeutralTint = Color(0xFFEEF0EE) // --nt
    val NeutralText = Color(0xFF454B46) // --ntx

    // Tombol nonaktif (.btn.x)
    val DisabledBg = Color(0xFFECEEEC)
    val DisabledFg = Color(0xFF7B817C)

    // Scrim sheet (.ov)
    val Scrim = Color(0x85171A18) // rgba(23,26,24,.52)
}

/**
 * Palet sampul generatif (dipakai bila buku tidak punya gambar sampul).
 * Kelas warna diambil dari stylesheet: .yel .tea .mnt .pur .sky .brk .sla .pnk .grn
 */
enum class CoverStyle(val bg: Color, val fg: Color) {
    Yellow(Color(0xFFFFD84D), Color(0xFF171A18)),
    Tea(Color(0xFF14555C), Color(0xFFFFFFFF)),
    Mint(Color(0xFFD3E9D0), Color(0xFF264B35)),
    Purple(Color(0xFF2B1A4D), Color(0xFFFFFFFF)),
    Sky(Color(0xFFBFE0F7), Color(0xFF2E4A5F)),
    Brick(Color(0xFFC45440), Color(0xFFFFFFFF)),
    Slate(Color(0xFF2E4A5F), Color(0xFFFFFFFF)),
    Pink(Color(0xFFF3C6FF), Color(0xFF2B1A4D)),
    Green(Color(0xFF264B35), Color(0xFFFFFFFF));

    companion object {
        fun of(seed: Int): CoverStyle = entries[((seed % entries.size) + entries.size) % entries.size]
    }
}

/** Ukuran sampul yang dipakai di prototype (.w48 .w56 .w64 .w72 .w96). */
object CoverWidth {
    val Row = 56.dp      // kartu Dipinjam & baris Riwayat (disamakan sesuai permintaan)
    val Detail = 96.dp   // header halaman detail
}

object ActText {
    val TopTitle = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.ExtraBold,
        fontSize = 22.sp, lineHeight = 28.sp, letterSpacing = (-0.01).em, color = ActColors.Title
    )
    val TopTitleSmall = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.ExtraBold,
        fontSize = 17.sp, lineHeight = 24.sp, color = ActColors.Title
    )
    val TopSub = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Medium,
        fontSize = 12.sp, lineHeight = 16.sp, color = ActColors.Muted
    )
    val SectionTitle = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.ExtraBold,
        fontSize = 20.sp, lineHeight = 26.sp, letterSpacing = (-0.01).em, color = ActColors.Title
    )
    val SubSection = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.ExtraBold,
        fontSize = 16.sp, lineHeight = 22.sp, color = ActColors.Title
    )
    /** .lb — label kecil kapital */
    val Label = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Bold,
        fontSize = 11.sp, lineHeight = 14.sp, letterSpacing = 0.07.em, color = ActColors.Muted
    )
    /** .bt */
    val BookTitle = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Bold,
        fontSize = 14.sp, lineHeight = 19.sp, color = ActColors.Title
    )
    /** .bt.l */
    val BookTitleLarge = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.ExtraBold,
        fontSize = 18.sp, lineHeight = 23.sp, letterSpacing = (-0.01).em, color = ActColors.Title
    )
    /** .ba */
    val BookAuthor = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Medium,
        fontSize = 12.5.sp, lineHeight = 17.sp, color = ActColors.Muted
    )
    /** .id */
    val CopyId = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.SemiBold,
        fontSize = 12.sp, lineHeight = 16.sp, letterSpacing = 0.02.em, color = ActColors.Muted
    )
    /** .xs */
    val Extra = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Medium,
        fontSize = 12.sp, lineHeight = 16.sp, color = ActColors.Muted
    )
    /** .sm */
    val Small = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Medium,
        fontSize = 13.sp, lineHeight = 18.sp, color = ActColors.Text
    )
    /** .bg — tag status */
    val Badge = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Bold,
        fontSize = 11.sp, lineHeight = 16.sp
    )
    /** .num — angka DM Serif pada ringkasan */
    val BigNumber = TextStyle(
        fontFamily = SerifDisplayFamily, fontWeight = FontWeight.Normal,
        fontSize = 30.sp, lineHeight = 32.sp, color = ActColors.Title
    )
    /** .num pada hero denda */
    val HeroNumber = TextStyle(
        fontFamily = SerifDisplayFamily, fontWeight = FontWeight.Normal,
        fontSize = 40.sp, lineHeight = 44.sp, color = ActColors.White
    )
    /** .kv */
    val KeyValue = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Medium,
        fontSize = 13.sp, lineHeight = 18.sp, color = ActColors.Muted
    )
    val KeyValueStrong = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Bold,
        fontSize = 13.sp, lineHeight = 18.sp, color = ActColors.Title
    )
    /** Angka denda besar (frame 06/08) */
    val SerifNumber = TextStyle(
        fontFamily = SerifDisplayFamily, fontWeight = FontWeight.Normal,
        fontSize = 36.sp, lineHeight = 40.sp, color = ActColors.Title
    )
    /** .rem */
    val Remaining = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.ExtraBold,
        fontSize = 13.sp, lineHeight = 18.sp
    )
    /** .btn */
    val Button = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Bold,
        fontSize = 14.sp, lineHeight = 14.sp
    )
    val ButtonSmall = TextStyle(
        fontFamily = ManropeFamily, fontWeight = FontWeight.Bold,
        fontSize = 13.sp, lineHeight = 13.sp
    )
}
