package com.pinjaminperpus.mobile_android.ui.screens.activity.activitytheme

import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Date
import java.util.Locale
import java.util.TimeZone
import java.util.concurrent.TimeUnit

/**
 * Helper tanggal/angka untuk layar Aktivitas.
 * Semua nilai diturunkan dari string ISO milik backend (bukan data karangan).
 */
object ActFormat {

    private val MONTHS_SHORT = listOf(
        "Jan", "Feb", "Mar", "Apr", "Mei", "Jun",
        "Jul", "Agu", "Sep", "Okt", "Nov", "Des"
    )
    private val MONTHS_LONG = listOf(
        "Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember"
    )

    private fun parse(value: String?): Date? {
        if (value.isNullOrBlank()) return null
        val patterns = listOf(
            "yyyy-MM-dd'T'HH:mm:ss.SSSSSS'Z'",
            "yyyy-MM-dd'T'HH:mm:ss'Z'",
            "yyyy-MM-dd'T'HH:mm:ss.SSS'Z'",
            "yyyy-MM-dd'T'HH:mm:ssXXX",
            "yyyy-MM-dd HH:mm:ss",
            "yyyy-MM-dd"
        )
        for (pattern in patterns) {
            try {
                val format = SimpleDateFormat(pattern, Locale.US)
                format.timeZone = TimeZone.getTimeZone("UTC")
                return format.parse(value)
            } catch (_: Exception) {
                // lanjut ke pola berikutnya
            }
        }
        return null
    }

    /** "28 Okt 2026" */
    fun date(value: String?): String {
        val date = parse(value) ?: return "—"
        val calendar = Calendar.getInstance().apply { time = date }
        return "${calendar.get(Calendar.DAY_OF_MONTH)} ${MONTHS_SHORT[calendar.get(Calendar.MONTH)]} ${calendar.get(Calendar.YEAR)}"
    }

    /** "25 Nov 2026, 13.05" */
    fun dateTime(value: String?): String {
        val date = parse(value) ?: return "—"
        val calendar = Calendar.getInstance().apply { time = date }
        val hour = calendar.get(Calendar.HOUR_OF_DAY).toString().padStart(2, '0')
        val minute = calendar.get(Calendar.MINUTE).toString().padStart(2, '0')
        return "${date(value)}, $hour.$minute"
    }

    /** "November 2026" — judul grup bulan pada tab Riwayat. */
    fun monthYear(value: String?): String {
        val date = parse(value) ?: return "—"
        val calendar = Calendar.getInstance().apply { time = date }
        return "${MONTHS_LONG[calendar.get(Calendar.MONTH)]} ${calendar.get(Calendar.YEAR)}"
    }

    /** Kunci grup urut menurun: 2026-11 */
    fun monthKey(value: String?): String {
        val date = parse(value) ?: return ""
        val calendar = Calendar.getInstance().apply { time = date }
        val month = (calendar.get(Calendar.MONTH) + 1).toString().padStart(2, '0')
        return "${calendar.get(Calendar.YEAR)}-$month"
    }

    /** Selisih hari kalender (b - a). */
    fun daysBetween(from: String?, to: String?): Int {
        val a = parse(from) ?: return 0
        val b = parse(to) ?: return 0
        val start = Calendar.getInstance().apply {
            time = a
            set(Calendar.HOUR_OF_DAY, 0)
            set(Calendar.MINUTE, 0)
            set(Calendar.SECOND, 0)
            set(Calendar.MILLISECOND, 0)
        }
        val end = Calendar.getInstance().apply {
            time = b
            set(Calendar.HOUR_OF_DAY, 0)
            set(Calendar.MINUTE, 0)
            set(Calendar.SECOND, 0)
            set(Calendar.MILLISECOND, 0)
        }
        val millis = end.timeInMillis - start.timeInMillis
        return TimeUnit.MILLISECONDS.toDays(millis).toInt()
    }

    /** Tanggal hari ini dalam format ISO (yyyy-MM-dd). */    fun nowIsoDate(): String {
        val calendar = Calendar.getInstance()
        val month = (calendar.get(Calendar.MONTH) + 1).toString().padStart(2, '0')
        val day = calendar.get(Calendar.DAY_OF_MONTH).toString().padStart(2, '0')
        return "${calendar.get(Calendar.YEAR)}-$month-$day"
    }

    /** Menambah [days] hari pada tanggal ISO dan mengembalikan ISO juga. */
    fun addDays(value: String?, days: Int): String {
        val date = parse(value) ?: return value ?: ""
        val calendar = Calendar.getInstance().apply {
            time = date
            add(Calendar.DAY_OF_MONTH, days)
        }
        val month = (calendar.get(Calendar.MONTH) + 1).toString().padStart(2, '0')
        val day = calendar.get(Calendar.DAY_OF_MONTH).toString().padStart(2, '0')
        return "${calendar.get(Calendar.YEAR)}-$month-$day"
    }

    /** Hari ini dalam milidetik (awal hari). */
    fun todayStart(): Long = Calendar.getInstance().apply {
        set(Calendar.HOUR_OF_DAY, 0)
        set(Calendar.MINUTE, 0)
        set(Calendar.SECOND, 0)
        set(Calendar.MILLISECOND, 0)
    }.timeInMillis

    /** Sisa hari dari sekarang sampai tanggal tertentu (negatif = lewat). */
    fun daysFromToday(value: String?): Int {
        val target = parse(value) ?: return 0
        val targetStart = Calendar.getInstance().apply {
            time = target
            set(Calendar.HOUR_OF_DAY, 0)
            set(Calendar.MINUTE, 0)
            set(Calendar.SECOND, 0)
            set(Calendar.MILLISECOND, 0)
        }.timeInMillis
        return TimeUnit.MILLISECONDS.toDays(targetStart - todayStart()).toInt()
    }

    /** Tanggal hari ini untuk teks "Diperbarui …". */
    fun nowLabel(): String {
        val calendar = Calendar.getInstance()
        val hour = calendar.get(Calendar.HOUR_OF_DAY).toString().padStart(2, '0')
        val minute = calendar.get(Calendar.MINUTE).toString().padStart(2, '0')
        return "${calendar.get(Calendar.DAY_OF_MONTH)} ${MONTHS_SHORT[calendar.get(Calendar.MONTH)]} " +
            "${calendar.get(Calendar.YEAR)}, $hour.$minute"
    }

    /** "Rp8.000" — pemisah ribuan titik sesuai gaya prototipe. */
    fun rupiah(amount: Int): String {
        val digits = amount.toString()
        val builder = StringBuilder()
        for ((index, char) in digits.withIndex()) {
            if (index > 0 && (digits.length - index) % 3 == 0) builder.append('.')
            builder.append(char)
        }
        return "Rp$builder"
    }
}
