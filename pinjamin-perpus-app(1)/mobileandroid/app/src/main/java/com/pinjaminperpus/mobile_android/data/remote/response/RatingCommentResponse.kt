package com.pinjaminperpus.mobile_android.data.remote.response

import com.google.gson.annotations.SerializedName

/**
 * P0 split rating/comment contracts.
 *
 * ANTICIPATED ENDPOINTS (server not yet implemented — main will reconcile):
 * - GET    /api/mobile/catalog/books/{id}/ratings
 * - PUT    /api/mobile/ratings/{book}          (save or update own rating)
 * - DELETE /api/mobile/ratings/{book}          (remove own rating)
 * - GET    /api/mobile/catalog/books/{id}/comments
 * - POST   /api/mobile/catalog/books/{id}/comments
 * - PATCH  /api/mobile/comments/{id}
 * - DELETE /api/mobile/comments/{id}
 *
 * Legacy combined BookReview DTOs in CatalogResponse.kt are kept untouched
 * until the backend confirms the split response contract.
 */

// ==================== RATING (INDEPENDENT) ====================

/**
 * A single member's rating for a book (1-5, no comment attached).
 */
data class BookRatingResponse(
    @SerializedName("id")
    val id: Int? = null,

    @SerializedName("book_id")
    val bookId: Int? = null,

    @SerializedName("member_id")
    val memberId: Int? = null,

    @SerializedName("rating")
    val rating: Int,

    @SerializedName("created_at")
    val createdAt: String? = null,

    @SerializedName("updated_at")
    val updatedAt: String? = null,

    @SerializedName("member")
    val member: MemberMinimal? = null
)

/**
 * Rating summary + the current member's own rating.
 */
data class BookRatingsResponse(
    @SerializedName("average_rating")
    val averageRating: Float? = null,

    @SerializedName("ratings_count")
    val ratingsCount: Int = 0,

    @SerializedName("rating_distribution")
    val ratingDistribution: Map<String, Int> = emptyMap(),

    @SerializedName("my_rating")
    val myRating: BookRatingResponse? = null,

    @SerializedName("can_rate")
    val canRate: Boolean = false
)

/**
 * Body for PUT /mobile/ratings/{book}
 */
data class SaveRatingRequest(
    @SerializedName("rating")
    val rating: Int
)

// ==================== COMMENT (INDEPENDENT) ====================

/**
 * A standalone comment on a book (no rating attached).
 * Tolerates both "comment" and "content" field spellings until contract is fixed.
 */
data class CommentResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("book_id")
    val bookId: Int? = null,

    @SerializedName("member_id")
    val memberId: Int? = null,

    @SerializedName("comment")
    val comment: String? = null,

    @SerializedName("content")
    val content: String? = null,

    @SerializedName("created_at")
    val createdAt: String? = null,

    @SerializedName("updated_at")
    val updatedAt: String? = null,

    @SerializedName("member")
    val member: MemberMinimal? = null
) {
    fun body(): String = comment ?: content ?: ""
    fun getMemberName(): String = member?.name ?: "Anonim"
    fun getMemberInitials(): String {
        val name = member?.name ?: "A"
        val parts = name.split(" ")
        return if (parts.size >= 2) {
            "${parts[0].first()}${parts[1].first()}".uppercase()
        } else {
            name.take(2).uppercase()
        }
    }
    fun getFormattedDate(): String {
        val date = createdAt ?: return ""
        return try {
            val parts = date.split("T")[0].split("-")
            if (parts.size == 3) {
                val months = listOf("", "Jan", "Feb", "Mar", "Apr", "Mei", "Jun",
                    "Jul", "Agu", "Sep", "Okt", "Nov", "Des")
                val month = parts[1].toIntOrNull() ?: 0
                "${parts[2].toInt()} ${months.getOrElse(month) { "" }} ${parts[0]}"
            } else date.take(10)
        } catch (e: Exception) { date.take(10) }
    }
}

/**
 * Body for POST /mobile/catalog/books/{id}/comments
 */
data class CreateCommentRequest(
    @SerializedName("comment")
    val comment: String
)

/**
 * Body for PATCH /mobile/comments/{id}
 */
data class UpdateCommentRequest(
    @SerializedName("comment")
    val comment: String
)
