package com.pinjaminperpus.mobile_android.ui.screens.home

import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Bookmark
import androidx.compose.material.icons.outlined.AutoStories
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.Favorite
import androidx.compose.material.icons.outlined.History
import androidx.compose.material.icons.outlined.Label
import androidx.compose.material.icons.outlined.Memory
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.School
import androidx.compose.material.icons.outlined.Science
import androidx.compose.material.icons.outlined.TrendingUp
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse

/**
 * Model tampilan Beranda. Semua isi berasal dari DTO backend:
 * `CategoryResponse` (grid kategori), `BookResponse` (semua rak buku),
 * dan `SocialProfileResponse` (avatar header).
 */
object HomeModels {

    /** Warna aksen kategori; fallback hijau prototipe bila `color` kosong/tidak valid. */
    fun categoryColor(category: CategoryResponse): Color =
        parseHex(category.color) ?: Color(0xFF477A56)

    fun parseHex(hex: String?): Color? {
        val value = hex?.trim().orEmpty()
        if (!value.startsWith("#")) return null
        val digits = value.removePrefix("#")
        return try {
            when (digits.length) {
                6 -> Color(0xFF000000 or digits.toLong(16))
                8 -> Color(digits.toLong(16))
                else -> null
            }
        } catch (_: NumberFormatException) {
            null
        }
    }

    /**
     * Ikon kategori diambil dari kolom `icon` (nama ikon lucide yang diatur staf),
     * lalu dipetakan ke ikon Material yang setara.
     */
    fun categoryIcon(category: CategoryResponse): ImageVector = when (category.icon?.trim()) {
        "BookOpen" -> Icons.Outlined.AutoStories
        "FileText" -> Icons.Outlined.Description
        "BookMarked" -> Icons.Filled.Bookmark
        "Atom" -> Icons.Outlined.Science
        "Clock" -> Icons.Outlined.History
        "Cpu" -> Icons.Outlined.Memory
        "Feather" -> Icons.Outlined.Edit
        "GraduationCap" -> Icons.Outlined.School
        "Tag" -> Icons.Outlined.Label
        "Heart" -> Icons.Outlined.Favorite
        "User" -> Icons.Outlined.Person
        "TrendingUp" -> Icons.Outlined.TrendingUp
        else -> Icons.Outlined.AutoStories
    }

    /** Nomor urut dua digit untuk daftar "Sedang Banyak Diminati" (01, 02, …). */
    fun rankLabel(index: Int): String = (index + 1).toString().padStart(2, '0')

    /** Label jumlah peminjaman bulan berjalan dari endpoint `catalog/popular`. */
    fun borrowCountLabel(count: Int): String = "$count× dipinjam bulan ini"
}

/** Satu slide banner Beranda. Tujuan navigasinya nyata (Jelajah / grid genre / Buku Saya). */
data class HomeBannerSlide(
    val kicker: String,
    val title: String,
    val subtitle: String,
    val cta: String,
    val kickerColor: Color,
    val subtitleColor: Color,
    val background: List<Color>,
    val destination: HomeBannerDestination
)

enum class HomeBannerDestination { CATALOG, GENRE, COLLECTION }

object HomeBanners {
    /**
     * Prototipe memuat 4 slide. Slide "Program Perpustakaan / Klub baca" tidak dibuat
     * karena tidak ada data program atau event di backend; tiga slide sisanya
     * memakai teks prototipe dengan tujuan nyata.
     */
    val slides = listOf(
        HomeBannerSlide(
            kicker = "DISCOVER SOMETHING NEW",
            title = "Find your next story.",
            subtitle = "Temukan buku yang membuatmu ingin terus membaca.",
            cta = "Jelajahi koleksi",
            kickerColor = Color(0xFFBFE6D2),
            subtitleColor = Color(0xFFE3F1EA),
            background = listOf(Color(0xFF14261C), Color(0xFF25412F), Color(0xFF477A56)),
            destination = HomeBannerDestination.CATALOG
        ),
        HomeBannerSlide(
            kicker = "EXPLORE BY GENRE",
            title = "Temukan genre favoritmu.",
            subtitle = "Dari fiksi sampai sains, mulai dari yang kamu suka.",
            cta = "Pilih genre",
            kickerColor = Color(0xFF9FE0CB),
            subtitleColor = Color(0xFFDDE2F5),
            background = listOf(Color(0xFF16233B), Color(0xFF23395C), Color(0xFF3D5F8A)),
            destination = HomeBannerDestination.GENRE
        ),
        HomeBannerSlide(
            kicker = "BUKU SAYA",
            title = "Rak bacaanmu.",
            subtitle = "Simpan buku yang ingin, sedang, atau sudah kamu baca.",
            cta = "Buka Buku Saya",
            kickerColor = Color(0xFFE5D2A8),
            subtitleColor = Color(0xFFF3E8CF),
            background = listOf(Color(0xFF2A2113), Color(0xFF4A3A1C), Color(0xFF8A6A1F)),
            destination = HomeBannerDestination.COLLECTION
        )
    )
}
