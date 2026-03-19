package com.pinjaminperpus.mobile_android.data.remote.response

import com.google.gson.annotations.SerializedName

/**
 * Notification data from API - matches backend Notification model
 * GET /api/mobile/notifications returns paginated list of these
 *
 * Backend types: due_reminder, borrow_success, return_success, new_book, promo,
 * system, announcement, extension_approved, extension_rejected,
 * registration_approved, registration_rejected, general, warning, fine, loan
 */
data class NotificationResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("member_id")
    val memberId: Int,

    @SerializedName("title")
    val title: String,

    @SerializedName("message")
    val message: String,

    @SerializedName("type")
    val type: String,

    @SerializedName("is_read")
    val isRead: Boolean,

    @SerializedName("data")
    val data: Map<String, Any?>? = null,

    @SerializedName("created_at")
    val createdAt: String? = null,

    @SerializedName("updated_at")
    val updatedAt: String? = null
)

/**
 * Response for unread count endpoint
 * GET /api/mobile/notifications/unread-count
 */
data class UnreadCountResponse(
    @SerializedName("unread_count")
    val unreadCount: Int
)
