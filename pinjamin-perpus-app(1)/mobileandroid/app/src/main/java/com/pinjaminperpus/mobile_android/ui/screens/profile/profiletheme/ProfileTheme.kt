package com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme

import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.R

/**
 * Token desain halaman Profil, diambil langsung dari stylesheet prototipe
 * "PinjamIn Perpus Profil" (blok <style> tiap frame: `.stats`, `.tab`, `.chip`,
 * `.cv`, `.grp`, `.row`, `.gh`, `.lbl`, `.fld`, `.sb`, `.ur`).
 */
object ProfColors {
    val Bg = Color(0xFFF7F8F7)
    val White = Color(0xFFFFFFFF)
    val Line = Color(0xFFE5E7E5)
    val LineSoft = Color(0xFFECEFEC)   // latar fan cover koleksi
    val Title = Color(0xFF171A18)
    val Body = Color(0xFF262A27)
    val Muted = Color(0xFF6A706B)
    val MutedSoft = Color(0xFF9AA09B)  // chevron pada baris pengaturan
    val Green = Color(0xFF477A56)      // tombol & garis tab aktif
    val GreenText = Color(0xFF2F5A3D)  // teks hijau tua pada tint
    val GreenTint = Color(0xFFE8F0E9)
    val GreenBorder = Color(0xFFB9D0BE)
    val Gold = Color(0xFF8A6A1F)       // angka rating
    val Danger = Color(0xFFB3261E)     // "Keluar"
    val AvatarBg = Color(0xFFC9DCCD)
    val AvatarFg = Color(0xFF2F5A3D)
}

/**
 * Palet avatar generatif. Prototipe memakai lima pasangan tetap; dipilih
 * deterministik dari username/userId supaya pengguna tanpa foto selalu
 * mendapat warna yang sama.
 */
data class AvatarTone(val background: Color, val foreground: Color)

object ProfAvatarPalette {
    val tones = listOf(
        AvatarTone(Color(0xFFC9DCCD), Color(0xFF2F5A3D)),
        AvatarTone(Color(0xFFE6D9C3), Color(0xFF6B4F1D)),
        AvatarTone(Color(0xFFE3D4DD), Color(0xFF6B3F5E)),
        AvatarTone(Color(0xFFD9E2EE), Color(0xFF2B3A55)),
        AvatarTone(Color(0xFFE5E7E5), Color(0xFF6A706B))
    )

    fun forKey(key: String?): AvatarTone {
        if (key.isNullOrBlank()) return tones.first()
        var hash = 0
        for (c in key) hash = (hash * 31 + c.code) and 0x7FFFFFFF
        return tones[hash % tones.size]
    }
}

/** Sembilan warna sampul generatif dari kelas `.cv` pada prototipe. */
object ProfCoverPalette {
    val colors = listOf(
        Color(0xFF2F4A3A), Color(0xFFB0623F), Color(0xFF2B3A55),
        Color(0xFF8A6A1F), Color(0xFF6B3F5E), Color(0xFF4F6B6A),
        Color(0xFF9A5B4B), Color(0xFF3C3C3C), Color(0xFF556B2F)
    )

    fun forKey(key: String?): Color {
        if (key.isNullOrBlank()) return colors.first()
        var hash = 0
        for (c in key) hash = (hash * 31 + c.code) and 0x7FFFFFFF
        return colors[hash % colors.size]
    }
}

/** Manrope + DM Serif Display sudah dibundel di res/font (dipakai juga di Detail Buku). */
val ManropeFamily = FontFamily(
    Font(R.font.manrope_400, FontWeight.Normal),
    Font(R.font.manrope_500, FontWeight.Medium),
    Font(R.font.manrope_600, FontWeight.SemiBold),
    Font(R.font.manrope_700, FontWeight.Bold),
    Font(R.font.manrope_800, FontWeight.ExtraBold)
)

val SerifDisplayFamily = FontFamily(Font(R.font.dm_serif_display_400, FontWeight.Normal))

object ProfText {
    val HeaderTitle = TextStyle(fontFamily = ManropeFamily, fontSize = 20.sp, lineHeight = 24.sp, fontWeight = FontWeight.ExtraBold, color = ProfColors.Title)
    val BarTitle = TextStyle(fontFamily = ManropeFamily, fontSize = 16.sp, lineHeight = 20.sp, fontWeight = FontWeight.Bold, color = ProfColors.Title)
    val BarTitleLg = TextStyle(fontFamily = ManropeFamily, fontSize = 18.sp, lineHeight = 22.sp, fontWeight = FontWeight.ExtraBold, color = ProfColors.Title)
    val DisplayName = TextStyle(fontFamily = SerifDisplayFamily, fontSize = 28.sp, lineHeight = 31.sp, color = ProfColors.Title)
    val Handle = TextStyle(fontFamily = ManropeFamily, fontSize = 14.sp, lineHeight = 19.sp, fontWeight = FontWeight.Normal, color = ProfColors.Muted)
    val Bio = TextStyle(fontFamily = ManropeFamily, fontSize = 14.5.sp, lineHeight = 22.sp, color = ProfColors.Body)
    val Link = TextStyle(fontFamily = ManropeFamily, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.Bold, color = ProfColors.Green)
    val Meta = TextStyle(fontFamily = ManropeFamily, fontSize = 12.sp, lineHeight = 17.sp, color = ProfColors.Muted)
    val MetaSmall = TextStyle(fontFamily = ManropeFamily, fontSize = 11.sp, lineHeight = 15.sp, fontWeight = FontWeight.SemiBold, color = ProfColors.Muted)
    val StatNumber = TextStyle(fontFamily = ManropeFamily, fontSize = 19.sp, lineHeight = 23.sp, fontWeight = FontWeight.ExtraBold, color = ProfColors.Title)
    val StatLabel = TextStyle(fontFamily = ManropeFamily, fontSize = 12.sp, lineHeight = 16.sp, fontWeight = FontWeight.SemiBold, color = ProfColors.Muted)
    val Tab = TextStyle(fontFamily = ManropeFamily, fontSize = 14.sp, lineHeight = 18.sp, fontWeight = FontWeight.SemiBold, color = ProfColors.Muted)
    val TabActive = Tab.copy(color = ProfColors.Title)
    val Chip = TextStyle(fontFamily = ManropeFamily, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.SemiBold, color = ProfColors.Body)
    val Button = TextStyle(fontFamily = ManropeFamily, fontSize = 14.sp, lineHeight = 18.sp, fontWeight = FontWeight.SemiBold, color = ProfColors.Title)
    val ButtonPrimary = Button.copy(color = ProfColors.GreenText)
    val ButtonOnGreen = Button.copy(color = ProfColors.White)
    val ButtonSmall = TextStyle(fontFamily = ManropeFamily, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.Bold, color = ProfColors.Title)
    val ButtonSmallOnGreen = ButtonSmall.copy(color = ProfColors.White)
    val TileTitle = TextStyle(fontFamily = ManropeFamily, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.Bold, color = ProfColors.Title)
    val TileAuthor = TextStyle(fontFamily = ManropeFamily, fontSize = 12.sp, lineHeight = 16.sp, color = ProfColors.Muted)
    val TileStatus = TextStyle(fontFamily = ManropeFamily, fontSize = 11.sp, lineHeight = 15.sp, fontWeight = FontWeight.SemiBold, color = ProfColors.Muted)
    val Rating = TextStyle(fontFamily = ManropeFamily, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.ExtraBold, color = ProfColors.Gold)
    val GroupHeader = TextStyle(fontFamily = ManropeFamily, fontSize = 12.sp, lineHeight = 16.sp, fontWeight = FontWeight.ExtraBold, color = ProfColors.Muted)
    val SectionHeader = TextStyle(fontFamily = ManropeFamily, fontSize = 15.sp, lineHeight = 19.sp, fontWeight = FontWeight.ExtraBold, color = ProfColors.Title)
    val GroupDesc = TextStyle(fontFamily = ManropeFamily, fontSize = 12.5.sp, lineHeight = 18.sp, color = ProfColors.Muted)
    val RowTitle = TextStyle(fontFamily = ManropeFamily, fontSize = 15.sp, lineHeight = 20.sp, fontWeight = FontWeight.SemiBold, color = ProfColors.Title)
    val RowValue = TextStyle(fontFamily = ManropeFamily, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.SemiBold, color = ProfColors.GreenText)
    val RowValueMuted = TextStyle(fontFamily = ManropeFamily, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.Medium, color = ProfColors.Muted)
    val FieldLabel = TextStyle(fontFamily = ManropeFamily, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.Bold, color = ProfColors.Title)
    val FieldText = TextStyle(fontFamily = ManropeFamily, fontSize = 15.sp, lineHeight = 20.sp, color = ProfColors.Title)
    val ListTitle = TextStyle(fontFamily = SerifDisplayFamily, fontSize = 19.sp, lineHeight = 22.sp, color = ProfColors.Title)
    val EmptyTitle = TextStyle(fontFamily = ManropeFamily, fontSize = 16.sp, lineHeight = 21.sp, fontWeight = FontWeight.ExtraBold, color = ProfColors.Title)
    val EmptyBody = TextStyle(fontFamily = ManropeFamily, fontSize = 14.sp, lineHeight = 22.sp, color = ProfColors.Muted)
    val UserName = TextStyle(fontFamily = ManropeFamily, fontSize = 14.sp, lineHeight = 19.sp, fontWeight = FontWeight.Bold, color = ProfColors.Title)
    val CoverTitle = TextStyle(fontFamily = SerifDisplayFamily, fontSize = 15.sp, lineHeight = 16.sp, color = Color(0xFFF7F8F7))
    val CoverAuthor = TextStyle(fontFamily = ManropeFamily, fontSize = 7.sp, lineHeight = 9.sp, fontWeight = FontWeight.Bold, color = Color(0xFFF7F8F7))
}
