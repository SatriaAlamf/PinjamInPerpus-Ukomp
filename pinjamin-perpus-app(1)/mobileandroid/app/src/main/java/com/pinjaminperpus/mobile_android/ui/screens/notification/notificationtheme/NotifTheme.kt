package com.pinjaminperpus.mobile_android.ui.screens.notification.notificationtheme

import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccessTime
import androidx.compose.material.icons.filled.AssignmentReturn
import androidx.compose.material.icons.filled.AutoAwesome
import androidx.compose.material.icons.filled.Campaign
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.EventAvailable
import androidx.compose.material.icons.filled.EventBusy
import androidx.compose.material.icons.filled.Forum
import androidx.compose.material.icons.filled.HowToReg
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.LocalOffer
import androidx.compose.material.icons.filled.MenuBook
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material.icons.filled.Payments
import androidx.compose.material.icons.filled.PersonOff
import androidx.compose.material.icons.filled.Warning
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.ManropeFamily
import com.pinjaminperpus.mobile_android.ui.screens.detail.detailtheme.SerifDisplayFamily
import java.time.Instant
import java.time.LocalDate
import java.time.LocalDateTime
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.time.format.DateTimeParseException
import java.util.Locale

/**
 * Token desain halaman Notifikasi.
 *
 * Nilai warna dan keluarga huruf sengaja sama dengan Beranda/Profil
 * (`HomeColors`, `ProfColors`, Manrope + DM Serif Display) supaya halaman ini
 * memakai bahasa visual aplikasi, bukan gaya baru.
 */
object NotifColors {
    val Bg = Color(0xFFF7F8F7)
    val White = Color(0xFFFFFFFF)
    val Line = Color(0xFFE5E7E5)
    val LineSoft = Color(0xFFECEFEC)

    val Title = Color(0xFF171A18)
    val Body = Color(0xFF262A27)
    val Muted = Color(0xFF6A706B)
    val MutedSoft = Color(0xFF9AA09B)

    val Green = Color(0xFF477A56)
    val GreenText = Color(0xFF2F5A3D)
    val GreenTint = Color(0xFFE8F0E9)
    val GreenBorder = Color(0xFFB9D0BE)

    val Gold = Color(0xFF8A6A1F)
    val GoldTint = Color(0xFFFBF3E2)

    val Danger = Color(0xFFB3261E)
    val DangerTint = Color(0xFFFBEAE7)

    val Scrim = Color(0x66000000)
}

object NotifText {
    /** Judul halaman — serif, sama seperti judul bagian Beranda. */
    val PageTitle = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontSize = 26.sp,
        lineHeight = 30.sp,
        color = NotifColors.Title
    )

    val SummaryNumber = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontSize = 34.sp,
        lineHeight = 36.sp,
        color = NotifColors.GreenText
    )

    val SummaryLabel = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 14.sp,
        lineHeight = 19.sp,
        fontWeight = FontWeight.Bold,
        color = NotifColors.Title
    )

    val SummaryBody = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 12.5.sp,
        lineHeight = 18.sp,
        color = NotifColors.Muted
    )

    val Kicker = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 10.5.sp,
        lineHeight = 14.sp,
        fontWeight = FontWeight.ExtraBold,
        color = NotifColors.Muted
    )

    val GroupHeader = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 12.sp,
        lineHeight = 16.sp,
        fontWeight = FontWeight.ExtraBold,
        color = NotifColors.Muted
    )

    val CardTitle = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 14.5.sp,
        lineHeight = 19.sp,
        fontWeight = FontWeight.SemiBold,
        color = NotifColors.Title
    )

    val CardTitleUnread = CardTitle.copy(fontWeight = FontWeight.ExtraBold)

    val CardBody = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 12.8.sp,
        lineHeight = 18.sp,
        color = NotifColors.Muted
    )

    val CardMeta = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 11.5.sp,
        lineHeight = 15.sp,
        fontWeight = FontWeight.SemiBold,
        color = NotifColors.MutedSoft
    )

    val Tag = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 11.sp,
        lineHeight = 15.sp,
        fontWeight = FontWeight.Bold,
        color = NotifColors.Muted
    )

    val Segmented = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 13.sp,
        lineHeight = 17.sp,
        fontWeight = FontWeight.SemiBold,
        color = NotifColors.Muted
    )

    val SegmentedActive = Segmented.copy(fontWeight = FontWeight.ExtraBold, color = NotifColors.GreenText)

    val Chip = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 12.5.sp,
        lineHeight = 17.sp,
        fontWeight = FontWeight.SemiBold,
        color = NotifColors.Body
    )

    val ChipActive = Chip.copy(fontWeight = FontWeight.Bold, color = NotifColors.White)

    val ChipCount = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 10.5.sp,
        lineHeight = 14.sp,
        fontWeight = FontWeight.ExtraBold,
        color = NotifColors.GreenText
    )

    val ActionLabel = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 14.5.sp,
        lineHeight = 19.sp,
        fontWeight = FontWeight.SemiBold,
        color = NotifColors.Body
    )

    val ActionLabelDanger = ActionLabel.copy(color = NotifColors.Danger)

    val SheetTitle = TextStyle(
        fontFamily = SerifDisplayFamily,
        fontSize = 19.sp,
        lineHeight = 24.sp,
        color = NotifColors.Title
    )

    val SheetBody = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 14.sp,
        lineHeight = 22.sp,
        color = NotifColors.Body
    )

    val ButtonLabel = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 14.sp,
        lineHeight = 18.sp,
        fontWeight = FontWeight.Bold,
        color = NotifColors.White
    )

    val EmptyTitle = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 16.sp,
        lineHeight = 21.sp,
        fontWeight = FontWeight.ExtraBold,
        color = NotifColors.Title
    )

    val EmptyBody = TextStyle(
        fontFamily = ManropeFamily,
        fontSize = 13.5.sp,
        lineHeight = 21.sp,
        color = NotifColors.Muted
    )
}

/**
 * Satu tampilan untuk satu jenis notifikasi. Semua masukan berasal dari kolom
 * nyata backend: `type` (15 nilai + `community`) dan `category`
 * (`library`/`community`/`system`).
 */
data class NotifVisual(
    val icon: ImageVector,
    val ink: Color,
    val tint: Color,
    val label: String,
    val urgent: Boolean = false
)

object NotifVisuals {

    fun of(type: String?, category: String?): NotifVisual {
        val key = type?.lowercase(Locale.ROOT).orEmpty()

        return when (key) {
            "borrow_success", "loan" -> NotifVisual(
                Icons.Filled.MenuBook, NotifColors.GreenText, NotifColors.GreenTint, "Peminjaman"
            )

            "return_success" -> NotifVisual(
                Icons.Filled.AssignmentReturn, NotifColors.GreenText, NotifColors.GreenTint, "Pengembalian"
            )

            "due_reminder" -> NotifVisual(
                Icons.Filled.AccessTime, NotifColors.Gold, NotifColors.GoldTint, "Jatuh tempo", urgent = true
            )

            "extension_approved" -> NotifVisual(
                Icons.Filled.EventAvailable, NotifColors.GreenText, NotifColors.GreenTint, "Perpanjangan"
            )

            "extension_rejected" -> NotifVisual(
                Icons.Filled.EventBusy, NotifColors.Danger, NotifColors.DangerTint, "Perpanjangan ditolak", urgent = true
            )

            "fine" -> NotifVisual(
                Icons.Filled.Payments, NotifColors.Danger, NotifColors.DangerTint, "Denda", urgent = true
            )

            "warning" -> NotifVisual(
                Icons.Filled.Warning, NotifColors.Gold, NotifColors.GoldTint, "Peringatan", urgent = true
            )

            "new_book" -> NotifVisual(
                Icons.Filled.AutoAwesome, NotifColors.GreenText, NotifColors.GreenTint, "Koleksi baru"
            )

            "promo" -> NotifVisual(
                Icons.Filled.LocalOffer, NotifColors.Gold, NotifColors.GoldTint, "Promo"
            )

            "announcement" -> NotifVisual(
                Icons.Filled.Campaign, NotifColors.GreenText, NotifColors.GreenTint, "Pengumuman"
            )

            "registration_approved" -> NotifVisual(
                Icons.Filled.HowToReg, NotifColors.GreenText, NotifColors.GreenTint, "Keanggotaan"
            )

            "registration_rejected" -> NotifVisual(
                Icons.Filled.PersonOff, NotifColors.Danger, NotifColors.DangerTint, "Keanggotaan ditolak", urgent = true
            )

            "system" -> NotifVisual(
                Icons.Filled.Info, NotifColors.Muted, NotifColors.LineSoft, "Sistem"
            )

            "community" -> NotifVisual(
                Icons.Filled.Forum, NotifColors.Green, NotifColors.GreenTint, "Komunitas"
            )

            "general" -> NotifVisual(
                Icons.Filled.Notifications, NotifColors.GreenText, NotifColors.GreenTint, "Informasi"
            )

            else -> when (category) {
                "community" -> NotifVisual(
                    Icons.Filled.Forum, NotifColors.Green, NotifColors.GreenTint, "Komunitas"
                )

                "library" -> NotifVisual(
                    Icons.Filled.Notifications, NotifColors.GreenText, NotifColors.GreenTint, "Perpustakaan"
                )

                else -> NotifVisual(
                    Icons.Filled.Notifications, NotifColors.Muted, NotifColors.LineSoft, "Informasi"
                )
            }
        }
    }
}

/**
 * Format waktu. Sumber data `created_at` berbentuk ISO-8601 dari Laravel
 * (`2026-12-05T13:00:00.000000Z`), tetapi nilai lama tanpa zona juga diterima.
 */
object NotifFormat {

    private val localeId = Locale("id", "ID")
    private val fullDate = DateTimeFormatter.ofPattern("d MMMM yyyy", localeId)
    private val fullDateWithDay = DateTimeFormatter.ofPattern("EEEE, d MMMM yyyy", localeId)
    private val clockFormat = DateTimeFormatter.ofPattern("HH.mm", localeId)
    private val shortDate = DateTimeFormatter.ofPattern("d MMM", localeId)

    fun parse(raw: String?): Instant? {
        val value = raw?.trim().orEmpty()
        if (value.isEmpty()) return null

        runCatching { return OffsetDateTime.parse(value).toInstant() }
        runCatching {
            val local = LocalDateTime.parse(value)
            return local.atZone(ZoneId.systemDefault()).toInstant()
        }
        // Nilai tanpa 'T' (mis. "2026-12-05 13:00:00") dari data lama.
        runCatching {
            val local = LocalDateTime.parse(value.replace(' ', 'T'))
            return local.atZone(ZoneId.systemDefault()).toInstant()
        }

        return try {
            val millis = java.text.SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US)
                .parse(value)
                ?.time
            millis?.let { Instant.ofEpochMilli(it) }
        } catch (_: Exception) {
            null
        }
    }

    /** Tanggal kalender lokal untuk pengelompokan. */
    fun day(raw: String?): LocalDate? =
        parse(raw)?.atZone(ZoneId.systemDefault())?.toLocalDate()

    /** "Baru saja", "12 menit lalu", "3 jam lalu", "Kemarin", "4 hari lalu", "12 Des 2025". */
    fun relative(raw: String?): String {
        val instant = parse(raw) ?: return ""
        val now = Instant.now()
        val minutes = java.time.Duration.between(instant, now).toMinutes()

        return when {
            minutes < 1 -> "Baru saja"
            minutes < 60 -> "$minutes menit lalu"
            minutes < 60 * 24 -> "${minutes / 60} jam lalu"
            minutes < 60 * 48 -> "Kemarin"
            minutes < 60 * 24 * 7 -> "${minutes / (60 * 24)} hari lalu"
            else -> {
                val date = instant.atZone(ZoneId.systemDefault()).toLocalDate()
                shortDate.format(date)
            }
        }
    }

    /** Jam lokal 24 jam: "09.30". */
    fun clock(raw: String?): String {
        val instant = parse(raw) ?: return ""
        return clockFormat.format(instant.atZone(ZoneId.systemDefault()))
    }

    /** "Hari ini · 09.30", "Kemarin · 19.30", atau "12 Desember 2025 · 09.30". */
    fun cardTime(raw: String?): String {
        val instant = parse(raw) ?: return relative(raw)
        val date = instant.atZone(ZoneId.systemDefault()).toLocalDate()
        val today = LocalDate.now()
        val time = clockFormat.format(instant.atZone(ZoneId.systemDefault()))

        return when {
            date == today -> "Hari ini · $time"
            date == today.minusDays(1) -> "Kemarin · $time"
            else -> "${fullDate.format(date)} · $time"
        }
    }

    /** "Senin, 12 Desember 2025 · 09.30" untuk lembar detail. */
    fun full(raw: String?): String {
        val instant = parse(raw) ?: return ""
        val zoned = instant.atZone(ZoneId.systemDefault())
        return "${fullDateWithDay.format(zoned.toLocalDate())} · ${clockFormat.format(zoned)}"
    }

    fun dayLabel(date: LocalDate): String {
        val today = LocalDate.now()
        return when (date) {
            today -> "Hari ini"
            today.minusDays(1) -> "Kemarin"
            else -> fullDate.format(date)
        }
    }
}
