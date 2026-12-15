package com.pinjaminperpus.mobile_android.data.remote.response

import com.google.gson.annotations.SerializedName
import java.net.URI

// ==================== BORROWING ====================

/**
 * Borrowing response matching backend Borrowing model + computed attributes.
 * Field names match backend JSON exactly (snake_case).
 * Used for both active borrowings and history.
 */
data class BorrowingResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("member_id")
    val memberId: Int,

    @SerializedName("book_id")
    val bookId: Int,

    @SerializedName("borrow_date")
    val borrowDate: String? = null,

    @SerializedName("due_date")
    val dueDate: String? = null,

    @SerializedName("return_date")
    val returnDate: String? = null,

    @SerializedName("status")
    val status: String = "pending",

    @SerializedName("copy_code")
    val copyCode: String? = null,

    @SerializedName("fine")
    val fine: Int = 0,

    @SerializedName("book_condition")
    val bookCondition: String? = null,

    @SerializedName("processed_by")
    val processedBy: Int? = null,

    @SerializedName("notes")
    val notes: String? = null,

    @SerializedName("created_at")
    val createdAt: String? = null,

    @SerializedName("updated_at")
    val updatedAt: String? = null,

    // Computed attributes from backend
    @SerializedName("days_remaining")
    val daysRemaining: Int = 0,

    @SerializedName("is_overdue")
    val isOverdue: Boolean = false,

    @SerializedName("calculated_fine")
    val calculatedFine: Int = 0,

    @SerializedName("can_extend")
    val canExtend: Boolean = false,

    // Relationships
    @SerializedName("book")
    val book: BookMinimal? = null,

    @SerializedName("member")
    val member: MemberMinimal? = null,

    @SerializedName("extension_requests")
    val extensionRequests: List<ExtensionResponse>? = null
) {
    /**
     * Get display-friendly status text
     */
    fun getStatusText(): String = when (status) {
        "pending" -> "Menunggu Konfirmasi"
        "active" -> "Dipinjam"
        "overdue" -> "Terlambat"
        "returned" -> "Dikembalikan"
        "waiting_return" -> "Menunggu Pengembalian"
        "cancelled" -> "Dibatalkan"
        else -> status
    }

    /**
     * Format date from backend ISO format to readable Indonesian format
     */
    fun getFormattedBorrowDate(): String = formatDate(borrowDate)
    fun getFormattedDueDate(): String = formatDate(dueDate)
    fun getFormattedReturnDate(): String = formatDate(returnDate)

    private fun formatDate(dateStr: String?): String {
        if (dateStr.isNullOrEmpty()) return "-"
        return try {
            val parts = dateStr.split("T")[0].split("-")
            if (parts.size == 3) {
                val months = listOf(
                    "", "Jan", "Feb", "Mar", "Apr", "Mei", "Jun",
                    "Jul", "Agu", "Sep", "Okt", "Nov", "Des"
                )
                val month = parts[1].toIntOrNull() ?: 0
                "${parts[2].toInt()} ${months.getOrElse(month) { "" }} ${parts[0]}"
            } else dateStr.take(10)
        } catch (e: Exception) {
            dateStr.take(10)
        }
    }

    /**
     * Get book cover URL for display
     */
    fun getBookCoverUrl(baseUrl: String): String? {
        val value = book?.cover?.trim().orEmpty()
        if (value.isEmpty()) return null

        val normalizedBase = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"

        if (value.startsWith("http", ignoreCase = true)) {
            return try {
                val source = URI(value)
                val sourceHost = source.host?.lowercase()
                val shouldRewrite = isLocalOrPrivateHost(sourceHost)

                if (!shouldRewrite) {
                    value
                } else {
                    val baseUri = URI(normalizedBase)
                    val path = source.rawPath ?: ""
                    val query = source.rawQuery?.let { "?$it" } ?: ""
                    "${baseUri.scheme}://${baseUri.host}${if (baseUri.port != -1) ":${baseUri.port}" else ""}$path$query"
                }
            } catch (_: Exception) {
                value
            }
        }

        if (value.startsWith("/storage/")) {
            return normalizedBase + value.trimStart('/')
        }

        if (value.startsWith("storage/")) {
            return normalizedBase + value
        }

        return normalizedBase + "storage/" + value.trimStart('/')
    }

    private fun isLocalOrPrivateHost(host: String?): Boolean {
        if (host.isNullOrBlank()) return false
        if (host == "localhost" || host == "127.0.0.1" || host == "10.0.2.2") return true

        val isPrivate10 = host.startsWith("10.")
        val isPrivate192 = host.startsWith("192.168.")
        val isPrivate172 = host.matches(Regex("^172\\.(1[6-9]|2\\d|3[0-1])\\..*"))

        return isPrivate10 || isPrivate192 || isPrivate172
    }

    /**
     * Check if borrowing is in an active state (can be interacted with)
     */
    val isActive: Boolean get() = status in listOf("active", "overdue")

    /**
     * Check if user can request return
     */
    val canRequestReturn: Boolean get() = status in listOf("active", "overdue")

    /**
     * Check if borrowing is waiting for staff action
     */
    val isPending: Boolean get() = status == "pending"

    /**
     * Check if return is pending
     */
    val isWaitingReturn: Boolean get() = status == "waiting_return"
}

// ==================== BORROWING STATISTICS ====================

/**
 * Borrowing statistics response matching backend MobileBorrowingController@statistics
 */
data class BorrowingStatisticsResponse(
    @SerializedName("total_borrowed")
    val totalBorrowed: Int = 0,

    @SerializedName("current_borrowing")
    val currentBorrowing: Int = 0,

    @SerializedName("returned")
    val returned: Int = 0,

    @SerializedName("overdue")
    val overdue: Int = 0,

    @SerializedName("outstanding_fines")
    val outstandingFines: Int = 0,

    @SerializedName("total_fines_paid")
    val totalFinesPaid: Int = 0,

    @SerializedName("books_this_year")
    val booksThisYear: Int = 0,

    @SerializedName("max_books_allowed")
    val maxBooksAllowed: Int = 2,

    @SerializedName("remaining_quota")
    val remainingQuota: Int = 2
)

// ==================== BORROW REQUEST ====================

/**
 * Request body for creating a new borrowing request.
 * POST /api/mobile/borrowings/request
 */
data class BorrowRequestBody(
    @SerializedName("book_id")
    val bookId: Int,

    @SerializedName("copy_code")
    val copyCode: String? = null
)

// ==================== RETURN REQUEST RESPONSE ====================

/**
 * Response wrapper for return request containing borrowing and message.
 * Returned from POST /api/mobile/borrowings/{id}/request-return
 */
data class ReturnRequestResponse(
    @SerializedName("borrowing")
    val borrowing: BorrowingResponse,

    @SerializedName("message")
    val message: String? = null
)

// ==================== BORROW REQUEST RESPONSE ====================

/**
 * Response wrapper for borrow request.
 * Returned from POST /api/mobile/borrowings/request
 */
data class BorrowRequestResponse(
    @SerializedName("borrowing")
    val borrowing: BorrowingResponse,

    @SerializedName("message")
    val message: String? = null
)

// ==================== EXTENSION ====================

/**
 * Extension request response matching backend ExtensionRequest model.
 * Field names match backend JSON exactly.
 */
data class ExtensionResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("borrowing_id")
    val borrowingId: Int,

    @SerializedName("member_id")
    val memberId: Int? = null,

    @SerializedName("request_date")
    val requestDate: String? = null,

    @SerializedName("current_due_date")
    val currentDueDate: String? = null,

    @SerializedName("requested_due_date")
    val requestedDueDate: String? = null,

    @SerializedName("new_due_date")
    val newDueDate: String? = null,

    @SerializedName("extension_days")
    val extensionDays: Int = 7,

    @SerializedName("requested_days")
    val requestedDays: Int = 7,

    @SerializedName("reason")
    val reason: String? = null,

    @SerializedName("status")
    val status: String = "pending",

    @SerializedName("copy_code")
    val copyCode: String? = null,

    @SerializedName("processed_by")
    val processedBy: Int? = null,

    @SerializedName("processed_date")
    val processedDate: String? = null,

    @SerializedName("rejection_reason")
    val rejectionReason: String? = null,

    @SerializedName("created_at")
    val createdAt: String? = null,

    @SerializedName("borrowing")
    val borrowing: BorrowingResponse? = null
) {
    fun getStatusText(): String = when (status) {
        "pending" -> "Menunggu"
        "approved" -> "Disetujui"
        "rejected" -> "Ditolak"
        else -> status
    }
}

/**
 * Request body for extension request.
 * POST /api/mobile/borrowings/{id}/extend
 */
data class ExtensionRequestBody(
    @SerializedName("reason")
    val reason: String
)
