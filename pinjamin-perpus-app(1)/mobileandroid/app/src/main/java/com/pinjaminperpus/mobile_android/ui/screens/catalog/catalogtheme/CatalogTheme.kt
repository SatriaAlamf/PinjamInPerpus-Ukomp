package com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme

import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.ManropeFamily as CatalogManrope
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.SerifDisplayFamily as CatalogSerif

/**
 * Token Katalog dari stylesheet prototipe "Katalog PinjamIn Perpus"
 * (`.hdr`, `.search`, `.chip`, `.sh2`, `.ssub`, `.cv`, `.bt`, `.ba`, `.av`,
 * `.lr`, `.cb`, `.btn`, `.seg`, `.ft`, `.em`, `.gh`, `.sg`).
 * Keluarga font sama dengan halaman Detail Buku.
 */
object CatColors {
    val Bg = Color(0xFFF7F8F7)
    val Surface = Color(0xFFFFFFFF)
    val Line = Color(0xFFE5E7E5)
    val LineStrong = Color(0xFFCDD2CE)
    val Title = Color(0xFF171A18)
    val Body = Color(0xFF262A27)
    val Muted = Color(0xFF6A706B)
    val Green = Color(0xFF477A56)
    val GreenDeep = Color(0xFF264B35)
    val GreenTint = Color(0xFFE8F0E9)
    val GreenChipBorder = Color(0xFFC9DDCE)
    val Available = Color(0xFF2F6A43)
    val Unavailable = Color(0xFF8A5A12)
    val UnavailableDot = Color(0xFFB7791F)
    val Skeleton = Color(0xFFE9ECE9)
    val Error = Color(0xFFA83A2F)
}

object CatText {
    val HeaderTitle = TextStyle(fontFamily = CatalogManrope, fontSize = 20.sp, lineHeight = 24.sp, fontWeight = FontWeight.ExtraBold, color = CatColors.Title)
    val SearchPlaceholder = TextStyle(fontFamily = CatalogManrope, fontSize = 14.sp, lineHeight = 19.sp, fontWeight = FontWeight.Medium, color = CatColors.Muted)
    val SearchValue = TextStyle(fontFamily = CatalogManrope, fontSize = 14.sp, lineHeight = 19.sp, fontWeight = FontWeight.Medium, color = CatColors.Title)
    val Chip = TextStyle(fontFamily = CatalogManrope, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.SemiBold, color = CatColors.Body)
    val ChipActive = TextStyle(fontFamily = CatalogManrope, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.Bold, color = CatColors.GreenDeep)
    val FilterChip = TextStyle(fontFamily = CatalogManrope, fontSize = 12.5.sp, lineHeight = 16.sp, fontWeight = FontWeight.Bold, color = CatColors.GreenDeep)
    val SectionTitle = TextStyle(fontFamily = CatalogSerif, fontSize = 21.sp, lineHeight = 27.sp, color = CatColors.Title)
    val SectionSub = TextStyle(fontFamily = CatalogManrope, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.Medium, color = CatColors.Muted)
    val Link = TextStyle(fontFamily = CatalogManrope, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.Bold, color = CatColors.Green)
    val Kicker = TextStyle(fontFamily = CatalogManrope, fontSize = 10.5.sp, lineHeight = 14.sp, fontWeight = FontWeight.Bold, color = CatColors.Green)
    val BookTitle = TextStyle(fontFamily = CatalogSerif, fontSize = 15.sp, lineHeight = 19.sp, color = CatColors.Title)
    val BookAuthor = TextStyle(fontFamily = CatalogManrope, fontSize = 12.5.sp, lineHeight = 17.sp, fontWeight = FontWeight.Medium, color = CatColors.Muted)
    val ListTitle = TextStyle(fontFamily = CatalogSerif, fontSize = 16.sp, lineHeight = 21.sp, color = CatColors.Title)
    val Meta = TextStyle(fontFamily = CatalogManrope, fontSize = 12.sp, lineHeight = 16.sp, fontWeight = FontWeight.Medium, color = CatColors.Muted)
    val Count = TextStyle(fontFamily = CatalogManrope, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.Medium, color = CatColors.Muted)
    val CountStrong = TextStyle(fontFamily = CatalogManrope, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.ExtraBold, color = CatColors.Title)
    val Available = TextStyle(fontFamily = CatalogManrope, fontSize = 12.sp, lineHeight = 16.sp, fontWeight = FontWeight.Bold, color = CatColors.Available)
    val Unavailable = TextStyle(fontFamily = CatalogManrope, fontSize = 12.sp, lineHeight = 16.sp, fontWeight = FontWeight.Bold, color = CatColors.Unavailable)
    val Button = TextStyle(fontFamily = CatalogManrope, fontSize = 13.sp, lineHeight = 17.sp, fontWeight = FontWeight.Bold, color = CatColors.Title)
    val ButtonOnGreen = TextStyle(fontFamily = CatalogManrope, fontSize = 14.sp, lineHeight = 18.sp, fontWeight = FontWeight.Bold, color = Color.White)
    val ButtonGhost = TextStyle(fontFamily = CatalogManrope, fontSize = 14.sp, lineHeight = 18.sp, fontWeight = FontWeight.Bold, color = CatColors.GreenDeep)
    val SheetTitle = TextStyle(fontFamily = CatalogManrope, fontSize = 18.sp, lineHeight = 24.sp, fontWeight = FontWeight.ExtraBold, color = CatColors.Title)
    val GroupTitle = TextStyle(fontFamily = CatalogManrope, fontSize = 13.sp, lineHeight = 18.sp, fontWeight = FontWeight.ExtraBold, color = CatColors.Title)
    val GroupCaption = TextStyle(fontFamily = CatalogManrope, fontSize = 12.sp, lineHeight = 16.sp, fontWeight = FontWeight.Medium, color = CatColors.Muted)
    val KickerUpper = TextStyle(fontFamily = CatalogManrope, fontSize = 11.sp, lineHeight = 14.sp, fontWeight = FontWeight.Bold, color = CatColors.Muted)
    val Suggestion = TextStyle(fontFamily = CatalogManrope, fontSize = 14.5.sp, lineHeight = 20.sp, fontWeight = FontWeight.SemiBold, color = CatColors.Body)
    val EmptyTitle = TextStyle(fontFamily = CatalogSerif, fontSize = 26.sp, lineHeight = 30.sp, color = CatColors.Title)
    val EmptyBody = TextStyle(fontFamily = CatalogManrope, fontSize = 14.sp, lineHeight = 21.sp, fontWeight = FontWeight.Medium, color = CatColors.Muted)
    val CoverTitle = TextStyle(fontFamily = CatalogManrope, fontSize = 12.sp, lineHeight = 13.sp, fontWeight = FontWeight.ExtraBold, color = Color(0xFFF7F8F7))
    val CoverAuthor = TextStyle(fontFamily = CatalogManrope, fontSize = 7.sp, lineHeight = 9.sp, fontWeight = FontWeight.Bold, color = Color(0xFFF7F8F7))
}

/** Urutan katalog — setiap opsi memetakan ke `sort_by`/`sort_order` backend nyata. */
enum class CatalogSort(val label: String, val sortBy: String?, val sortOrder: String, val hint: String?) {
    RELEVANCE("Relevan", null, "desc", null),
    NEWEST("Terbaru Ditambahkan", "created_at", "desc", "Paling baru masuk koleksi"),
    NEWEST_YEAR("Tahun Terbit Terbaru", "publish_year", "desc", "Terbitan paling muda"),
    TITLE_ASC("Judul A–Z", "title", "asc", null),
    TITLE_DESC("Judul Z–A", "title", "desc", null),
    MOST_BORROWED("Paling Sering Dipinjam", "popular", "desc", "Terbanyak bulan ini"),
    TOP_RATED("Rating Tertinggi", "rating", "desc", "Ulasan pembaca terbaik");

    companion object {
        /** Membaca opsi urutan dari argumen navigasi (nama enum). */
        fun fromKey(key: String?): CatalogSort? =
            if (key.isNullOrBlank()) null else entries.firstOrNull { it.name.equals(key, ignoreCase = true) }
    }
}

/**
 * Filter lanjutan. Semua field punya padanan parameter di
 * `GET mobile/catalog/search` dan `GET mobile/catalog/books`.
 */
data class CatalogFilters(
    val categoryId: Int? = null,
    val categoryName: String? = null,
    val availableOnly: Boolean = false,
    val language: String? = null,
    val yearFrom: Int? = null,
    val yearTo: Int? = null,
    val pagesMin: Int? = null,
    val pagesMax: Int? = null,
    val author: String? = null,
    val publisher: String? = null
) {
    val activeCount: Int
        get() = listOf(
            categoryId != null,
            availableOnly,
            language != null,
            yearFrom != null || yearTo != null,
            pagesMin != null || pagesMax != null,
            !author.isNullOrBlank(),
            !publisher.isNullOrBlank()
        ).count { it }

    val isEmpty: Boolean get() = activeCount == 0

    fun labelList(): List<String> = buildList {
        categoryName?.let { add(it) }
        if (availableOnly) add("Tersedia")
        language?.let { add(it) }
        when {
            yearFrom != null && yearTo != null -> add("$yearFrom–$yearTo")
            yearFrom != null -> add("≥ $yearFrom")
            yearTo != null -> add("≤ $yearTo")
        }
        when {
            pagesMin != null && pagesMax != null -> add("$pagesMin–$pagesMax hlm")
            pagesMin != null -> add("≥ $pagesMin hlm")
            pagesMax != null -> add("≤ $pagesMax hlm")
        }
        if (!author.isNullOrBlank()) add("Penulis: $author")
        if (!publisher.isNullOrBlank()) add("Penerbit: $publisher")
    }
}

/** Rentang halaman pada sheet filter (chip). */
data class PageRange(val label: String, val min: Int?, val max: Int?)

object CatalogFilterOptions {
    val pageRanges = listOf(
        PageRange("Di bawah 150", null, 149),
        PageRange("150–300", 150, 300),
        PageRange("300–500", 301, 500),
        PageRange("Di atas 500", 501, null)
    )

    /** Rentang tahun mengikuti data nyata: 1900 .. tahun berjalan. */
    val years: IntRange = 1900..java.time.LocalDate.now().year
}
