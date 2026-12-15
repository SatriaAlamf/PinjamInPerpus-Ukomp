package com.pinjaminperpus.mobile_android.ui.screens.profile.profiletheme

import java.time.Duration
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneId
import java.time.format.DateTimeParseException

/**
 * Pembantu format tampilan profil. Semua nilai berasal dari DTO backend:
 * `SocialProfileResponse`, `CollectionEntryResponse`, `ProfileRatingResponse`,
 * `ReadingListResponse`, `SocialUserSummaryResponse`.
 */
object ProfFormat {

    /** Inisial avatar: satu huruf untuk satu kata, dua huruf untuk nama panjang. */
    fun initials(name: String?, fallback: String = "?"): String {
        val clean = name?.trim().orEmpty()
        if (clean.isEmpty()) return fallback
        val words = clean.split(' ', '\t', '\n').filter { it.isNotBlank() }
        return when {
            words.isEmpty() -> fallback
            words.size == 1 -> words.first().take(1).uppercase()
            else -> (words.first().take(1) + words[1].take(1)).uppercase()
        }
    }

    /** Angka ringkas gaya prototipe: 312 → "312", 1.400 → "1,4rb", 2.000.000 → "2jt". */
    fun compactCount(value: Int): String {
        return when {
            value < 1_000 -> value.toString()
            value < 10_000 -> "${oneDecimal(value / 1_000.0)}rb".replace(".", ",")
            value < 1_000_000 -> "${(value / 1_000)}rb"
            value < 10_000_000 -> "${oneDecimal(value / 1_000_000.0)}jt".replace(".", ",")
            else -> "${value / 1_000_000}jt"
        }
    }

    private fun oneDecimal(value: Double): String {
        val rounded = Math.round(value * 10.0) / 10.0
        val text = if (rounded % 1.0 == 0.0) rounded.toInt().toString() else rounded.toString()
        return text.replace('.', ',')
    }

    /** Rating satu desimal dengan koma: 4.5 → "4,5". */
    fun rating(value: Double): String = oneDecimal(value)

    // ---------- status koleksi (user_book_entries.status) ----------

    const val STATUS_ALL = "all"
    const val STATUS_FAVORITE = "favorite"

    /** Urutan chip pada prototipe, memakai nilai status nyata dari backend. */
    val collectionChips: List<Pair<String, String>> = listOf(
        STATUS_ALL to "Semua",
        "want_to_read" to "Ingin Dibaca",
        "currently_reading" to "Sedang Dibaca",
        "read" to "Selesai",
        "paused" to "Dijeda",
        "did_not_finish" to "Tidak Selesai",
        STATUS_FAVORITE to "Favorit"
    )

    fun collectionStatusLabel(status: String?): String = when (status) {
        "want_to_read" -> "Ingin Dibaca"
        "currently_reading" -> "Sedang Dibaca"
        "read" -> "Selesai"
        "paused" -> "Dijeda"
        "did_not_finish" -> "Tidak Selesai"
        else -> "Belum diatur"
    }

    /** Titik status: terisi hijau (selesai), cincin hijau (sedang dibaca), abu (lainnya). */
    fun collectionDotStyle(status: String?): StatusDot = when (status) {
        "read" -> StatusDot.Filled
        "currently_reading" -> StatusDot.Outline
        else -> StatusDot.Plain
    }

    enum class StatusDot { Filled, Outline, Plain }

    // ---------- visibilitas (profile_visibility & privacy settings) ----------

    val visibilityOptions: List<Pair<String, String>> = listOf(
        "public" to "Publik",
        "followers" to "Pengikut",
        "private" to "Privat"
    )

    fun visibilityLabel(value: String?): String = when (value) {
        "public" -> "Publik"
        "followers" -> "Pengikut"
        "private" -> "Privat"
        else -> "Publik"
    }

    // ---------- waktu relatif (requested_at pada permintaan mengikuti) ----------

    fun relativeTime(iso: String?, now: Instant = Instant.now()): String {
        if (iso.isNullOrBlank()) return ""
        val instant = parseInstant(iso) ?: return ""
        val minutes = Duration.between(instant, now).toMinutes()
        return when {
            minutes < 1 -> "Baru saja"
            minutes < 60 -> "$minutes menit lalu"
            minutes < 60 * 24 -> "${minutes / 60} jam lalu"
            minutes < 60 * 48 -> "Kemarin"
            minutes < 60 * 24 * 30 -> "${minutes / (60 * 24)} hari lalu"
            else -> "${minutes / (60 * 24 * 30)} bulan lalu"
        }
    }

    private fun parseInstant(value: String): Instant? {
        return try {
            Instant.parse(value)
        } catch (_: DateTimeParseException) {
            try {
                val datePart = value.take(10)
                LocalDate.parse(datePart).atStartOfDay(ZoneId.systemDefault()).toInstant()
            } catch (_: Exception) {
                null
            }
        }
    }
}
