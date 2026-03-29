package com.pinjaminperpus.mobile_android.notification

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.pinjaminperpus.mobile_android.MainActivity
import com.pinjaminperpus.mobile_android.R
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse
import java.net.HttpURLConnection
import java.net.URL

/**
 * NotificationHelper - handles Android system push notifications.
 *
 * Creates notification channels and shows notifications in the system tray.
 * Supports different notification types with appropriate icons and priorities.
 *
 * Channel hierarchy:
 * - pinjamin_loan: Loan-related (borrow, return, extension) — HIGH
 * - pinjamin_reminder: Due date reminders, fines — HIGH
 * - pinjamin_general: General, system, announcements — DEFAULT
 */
class NotificationHelper(private val context: Context) {

    companion object {
        const val CHANNEL_LOAN = "pinjamin_loan"
        const val CHANNEL_REMINDER = "pinjamin_reminder"
        const val CHANNEL_GENERAL = "pinjamin_general"

        private const val GROUP_KEY = "com.pinjaminperpus.NOTIFICATIONS"
    }

    init {
        createNotificationChannels()
    }

    /**
     * Create notification channels (required for Android 8.0+)
     */
    private fun createNotificationChannels() {
        val loanChannel = NotificationChannel(
            CHANNEL_LOAN,
            "Peminjaman",
            NotificationManager.IMPORTANCE_HIGH
        ).apply {
            description = "Notifikasi terkait peminjaman, pengembalian, dan perpanjangan buku"
            enableVibration(true)
            setShowBadge(true)
        }

        val reminderChannel = NotificationChannel(
            CHANNEL_REMINDER,
            "Pengingat & Denda",
            NotificationManager.IMPORTANCE_HIGH
        ).apply {
            description = "Pengingat jatuh tempo dan informasi denda"
            enableVibration(true)
            setShowBadge(true)
        }

        val generalChannel = NotificationChannel(
            CHANNEL_GENERAL,
            "Umum",
            NotificationManager.IMPORTANCE_DEFAULT
        ).apply {
            description = "Notifikasi umum, pengumuman, dan informasi sistem"
            setShowBadge(true)
        }

        val notificationManager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        notificationManager.createNotificationChannels(
            listOf(loanChannel, reminderChannel, generalChannel)
        )
    }

    /**
     * Show system notification for a NotificationResponse from the API.
     * Maps notification type to appropriate channel and priority.
     */
    fun showNotification(notification: NotificationResponse) {
        // Check POST_NOTIFICATIONS permission (Android 13+)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (ContextCompat.checkSelfPermission(
                    context,
                    Manifest.permission.POST_NOTIFICATIONS
                ) != PackageManager.PERMISSION_GRANTED
            ) {
                return
            }
        }

        val channelId = getChannelForType(notification.type)
        val priority = getPriorityForType(notification.type)
        val smallIcon = getIconForType(notification.type)
        val logoUrl = notification.data?.get("logo_url")?.toString()
        val largeIcon = loadBitmapFromUrl(logoUrl) ?: BitmapFactory.decodeResource(context.resources, R.drawable.push_logo)

        // Create intent to open the app when notification is tapped
        val intent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
            putExtra("notification_id", notification.id)
            putExtra("open_notifications", true)
            notification.data?.forEach { (key, value) ->
                if (value != null) {
                    putExtra("payload_$key", value.toString())
                }
            }
        }

        val pendingIntent = PendingIntent.getActivity(
            context,
            notification.id,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val builder = NotificationCompat.Builder(context, channelId)
            .setSmallIcon(smallIcon)
            .setContentTitle(notification.title)
            .setContentText(notification.message)
            .setStyle(
                NotificationCompat.BigTextStyle()
                    .bigText(notification.message)
            )
            .setPriority(priority)
            .setContentIntent(pendingIntent)
            .setAutoCancel(true)
            .setGroup(GROUP_KEY)
            .setCategory(getCategoryForType(notification.type))

        if (largeIcon != null) {
            builder.setLargeIcon(largeIcon)
        }

        try {
            NotificationManagerCompat.from(context).notify(notification.id, builder.build())
        } catch (e: SecurityException) {
            // Permission not granted, silently fail
        }
    }

    /**
     * Show a simple notification with custom title and message
     */
    fun showSimpleNotification(
        id: Int,
        title: String,
        message: String,
        channelId: String = CHANNEL_GENERAL
    ) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (ContextCompat.checkSelfPermission(
                    context,
                    Manifest.permission.POST_NOTIFICATIONS
                ) != PackageManager.PERMISSION_GRANTED
            ) {
                return
            }
        }

        val intent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
            putExtra("open_notifications", true)
        }

        val pendingIntent = PendingIntent.getActivity(
            context,
            id,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val builder = NotificationCompat.Builder(context, channelId)
            .setSmallIcon(R.mipmap.ic_logo_foreground)
            .setContentTitle(title)
            .setContentText(message)
            .setStyle(NotificationCompat.BigTextStyle().bigText(message))
            .setPriority(NotificationCompat.PRIORITY_DEFAULT)
            .setContentIntent(pendingIntent)
            .setAutoCancel(true)
            .setLargeIcon(BitmapFactory.decodeResource(context.resources, R.drawable.push_logo))

        try {
            NotificationManagerCompat.from(context).notify(id, builder.build())
        } catch (e: SecurityException) {
            // Permission not granted
        }
    }

    /**
     * Cancel a specific notification
     */
    fun cancelNotification(id: Int) {
        NotificationManagerCompat.from(context).cancel(id)
    }

    /**
     * Cancel all notifications
     */
    fun cancelAllNotifications() {
        NotificationManagerCompat.from(context).cancelAll()
    }

    // ==================== TYPE MAPPING HELPERS ====================

    private fun getChannelForType(type: String): String {
        return when (type) {
            "borrow_success", "return_success", "loan",
            "extension_approved", "extension_rejected" -> CHANNEL_LOAN

            "due_reminder", "fine", "warning" -> CHANNEL_REMINDER

            else -> CHANNEL_GENERAL
        }
    }

    private fun getPriorityForType(type: String): Int {
        return when (type) {
            "due_reminder", "fine", "warning" -> NotificationCompat.PRIORITY_HIGH
            "borrow_success", "return_success", "loan",
            "extension_approved", "extension_rejected" -> NotificationCompat.PRIORITY_HIGH
            else -> NotificationCompat.PRIORITY_DEFAULT
        }
    }

    private fun getIconForType(type: String): Int {
        // Use app logo foreground for status bar small icon.
        return R.mipmap.ic_logo_foreground
    }

    private fun getCategoryForType(type: String): String {
        return when (type) {
            "due_reminder", "warning", "fine" -> NotificationCompat.CATEGORY_REMINDER
            "borrow_success", "return_success" -> NotificationCompat.CATEGORY_STATUS
            "system", "announcement" -> NotificationCompat.CATEGORY_SYSTEM
            else -> NotificationCompat.CATEGORY_SOCIAL
        }
    }

    private fun loadBitmapFromUrl(url: String?): Bitmap? {
        if (url.isNullOrBlank()) return null

        return try {
            val connection = (URL(url).openConnection() as HttpURLConnection).apply {
                connectTimeout = 5000
                readTimeout = 5000
                doInput = true
            }

            connection.connect()
            connection.inputStream.use { input ->
                BitmapFactory.decodeStream(input)
            }
        } catch (_: Exception) {
            null
        }
    }
}
