package com.pinjaminperpus.mobile_android.data.remote.response

import com.google.gson.annotations.SerializedName
import java.net.URI

/**
 * Paginated API Response wrapper matching backend paginatedResponse trait
 * Backend returns: { success, message, data: [...], pagination: {...} }
 */
data class PaginatedResponse<T>(
    @SerializedName("success")
    val success: Boolean,

    @SerializedName("message")
    val message: String? = null,

    @SerializedName("data")
    val data: List<T>? = null,

    @SerializedName("pagination")
    val pagination: PaginationInfo? = null
)

/**
 * Pagination info matching backend pagination format
 * Variable naming matches web-staff PaginationInfo interface
 */
data class PaginationInfo(
    @SerializedName("current_page")
    val currentPage: Int = 1,

    @SerializedName("last_page")
    val lastPage: Int = 1,

    @SerializedName("per_page")
    val perPage: Int = 20,

    @SerializedName("total")
    val total: Int = 0,

    @SerializedName("from")
    val from: Int? = null,

    @SerializedName("to")
    val to: Int? = null
)

// ==================== CATEGORY ====================

/**
 * Category response matching backend Category model
 * Variable naming matches web-staff Category interface
 */
data class CategoryResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("name")
    val name: String,

    @SerializedName("description")
    val description: String? = null,

    @SerializedName("icon")
    val icon: String? = null,

    @SerializedName("color")
    val color: String? = null,

    @SerializedName("books_count")
    val booksCount: Int = 0,

    /** Gambar mosaic yang diunggah staf di web-staff (null → pakai icon+color). */
    @SerializedName("cover_url")
    val coverUrl: String? = null,

    /** Urutan tampil pada grid kategori Beranda. */
    @SerializedName("sort_order")
    val sortOrder: Int = 0,

    @SerializedName("created_at")
    val createdAt: String? = null
)

// ==================== BOOK ====================

/**
 * Book response matching backend Book model + computed attributes
 * Variable naming matches web-staff Book interface
 */
data class BookResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("title")
    val title: String,

    @SerializedName("author")
    val author: String,

    @SerializedName("publisher")
    val publisher: String? = null,

    @SerializedName("publish_year")
    val publishYear: Int? = null,

    @SerializedName("isbn")
    val isbn: String? = null,

    @SerializedName("category_id")
    val categoryId: Int? = null,

    @SerializedName("stock")
    val stock: Int = 0,

    @SerializedName("description")
    val description: String? = null,

    @SerializedName("cover")
    val cover: String? = null,

    @SerializedName("pages")
    val pages: Int? = null,

    @SerializedName("language")
    val language: String? = "Indonesia",

    @SerializedName("created_at")
    val createdAt: String? = null,

    // Computed attributes from backend
    @SerializedName("available_stock")
    val availableStock: Int = 0,

    @SerializedName("copies_total")
    val copiesTotal: Int = 0,

    @SerializedName("copies_available")
    val copiesAvailable: Int = 0,

    // Blueprint Fase 8: payload aditif — jumlah unit sedang dipinjam.
    @SerializedName("copies_on_loan")
    val copiesOnLoan: Int? = null,

    @SerializedName("copies_maintenance")
    val copiesMaintenance: Int = 0,

    @SerializedName("borrowed_count")
    val borrowedCount: Int = 0,

    @SerializedName("average_rating")
    val averageRating: Float? = null,

    @SerializedName("review_count")
    val reviewCount: Int = 0,

    @SerializedName("total_reviews")
    val totalReviews: Int = 0,

    @SerializedName("total_borrowed")
    val totalBorrowed: Int = 0,

    /** Jumlah peminjaman bulan berjalan (hanya dikirim endpoint `catalog/popular`). */
    @SerializedName("borrowings_this_month")
    val borrowingsThisMonth: Int = 0,

    @SerializedName("is_available")
    val isAvailable: Boolean? = null,

    // Relationship
    @SerializedName("category")
    val category: CategoryMinimal? = null
) {
    val effectiveAvailable: Boolean get() = isAvailable ?: (availableStock > 0)
    val effectiveRating: Float get() = averageRating ?: 0f
    val effectiveReviewCount: Int get() = if (totalReviews > 0) totalReviews else reviewCount

    /**
     * Blueprint Fase 8 (M-4): SATU rumus badge ketersediaan — selalu
     * "X dari Y" bila data eksemplar ada, terlepas dari sumber layar.
     */
    fun availabilityLabel(): String? =
        if (copiesTotal > 0) "$copiesAvailable dari $copiesTotal eksemplar" else null

    /**
     * Generate full cover URL from backend storage path
     */
    fun getCoverUrl(baseUrl: String): String? {
        val value = cover?.trim().orEmpty()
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
}

/**
 * Minimal category for relationship in book response
 */
data class CategoryMinimal(
    @SerializedName("id")
    val id: Int,

    @SerializedName("name")
    val name: String
)

// ==================== BOOK DETAIL ====================

/**
 * Book detail response matching backend MobileCatalogController@bookDetail
 */
data class BookDetailResponse(
    @SerializedName("book")
    val book: BookResponse,

    @SerializedName("has_active_borrowing")
    val hasActiveBorrowing: Boolean = false,

    @SerializedName("is_favorited")
    val isFavorited: Boolean = false,

    @SerializedName("copies_availability")
    val copiesAvailability: CopyAvailability? = null
) {
    // Convenience properties for QR scanner and other screens
    val id: Int get() = book.id
    val title: String? get() = book.title
    val author: String? get() = book.author
    val isbn: String? get() = book.isbn
    val availableStock: Int? get() = book.availableStock
    val cover: String? get() = book.cover
}

/**
 * Minimal book for relationships (borrowing, fine, comment)
 */
data class BookMinimal(
    @SerializedName("id")
    val id: Int,

    @SerializedName("title")
    val title: String,

    @SerializedName("author")
    val author: String? = null,

    @SerializedName("cover")
    val cover: String? = null
)

/**
 * Minimal member for relationship in review response
 */
data class MemberMinimal(
    @SerializedName("id")
    val id: Int,

    @SerializedName("name")
    val name: String,

    @SerializedName("photo")
    val photo: String? = null
)

/**
 * Home screen response matching backend MobileHomeController
 */
data class HomeResponse(
    @SerializedName("banners")
    val banners: List<BannerResponse> = emptyList(),

    @SerializedName("popular_books")
    val popularBooks: List<BookResponse> = emptyList(),

    @SerializedName("new_books")
    val newArrivals: List<BookResponse> = emptyList(),

    @SerializedName("categories")
    val categories: List<CategoryResponse> = emptyList(),

    @SerializedName("library_info")
    val libraryInfo: LibraryInfoResponse? = null,

    @SerializedName("member_stats")
    val memberStats: MemberStatsResponse? = null
)

/**
 * Member statistics in home response
 */
data class MemberStatsResponse(
    @SerializedName("active_borrowings")
    val activeBorrowings: Int = 0,

    @SerializedName("fines")
    val fines: Int = 0,

    @SerializedName("unread_notifications")
    val unreadNotifications: Int = 0
)

/**
 * Banner response matching backend Banner model
 */
data class BannerResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("title")
    val title: String,

    @SerializedName("subtitle")
    val subtitle: String? = null,

    @SerializedName("image")
    val image: String? = null,

    @SerializedName("tag")
    val tag: String? = null,

    @SerializedName("tag_color")
    val tagColor: String? = "primary",

    @SerializedName("is_active")
    val isActive: Boolean = true,

    @SerializedName("order")
    val order: Int = 0
)

/**
 * Library info response
 */
data class LibraryInfoResponse(
    @SerializedName("name")
    val name: String? = null,

    @SerializedName("address")
    val address: String? = null,

    @SerializedName("phone")
    val phone: String? = null,

    @SerializedName("email")
    val email: String? = null,

    @SerializedName("open_hours")
    val openHours: String? = null,

    @SerializedName("total_books")
    val totalBooks: Int = 0,

    @SerializedName("total_members")
    val totalMembers: Int = 0
)

/**
 * Response for favorite toggle
 */
data class FavoriteToggleResponse(
    @SerializedName("is_favorited")
    val isFavorited: Boolean,

    @SerializedName("favorite_count")
    val favoriteCount: Int
)

/**
 * Response for favorite check
 */
data class FavoriteCheckResponse(
    @SerializedName("is_favorited")
    val isFavorited: Boolean,

    @SerializedName("favorite_count")
    val favoriteCount: Int
)

/**
 * Response for favorite IDs
 */
data class FavoriteIdsResponse(
    @SerializedName("book_ids")
    val bookIds: List<Int> = emptyList()
)

/**
 * Ringkasan ketersediaan eksemplar (API-01: tanpa kode unit).
 *
 * `byLocation` = rekap per rak, `items` = satu baris per eksemplar berisi
 * status + rak tempat unit fisik berada.
 */
data class CopyAvailability(
    @SerializedName("total")
    val total: Int = 0,

    @SerializedName("available")
    val available: Int = 0,

    @SerializedName("maintenance")
    val maintenance: Int = 0,

    @SerializedName("on_loan")
    val onLoan: Int = 0,

    @SerializedName("by_location")
    val byLocation: List<CopyAvailabilityLocation> = emptyList(),

    @SerializedName("items")
    val items: List<CopyAvailabilityItem> = emptyList()
)

data class CopyAvailabilityLocation(
    @SerializedName("code")
    val code: String? = null,

    @SerializedName("name")
    val name: String? = null,

    @SerializedName("floor")
    val floor: String? = null,

    @SerializedName("zone")
    val zone: String? = null,

    @SerializedName("shelf")
    val shelf: String? = null,

    @SerializedName("available")
    val available: Int = 0,

    @SerializedName("total")
    val total: Int = 0,

    @SerializedName("on_loan")
    val onLoan: Int = 0,

    @SerializedName("maintenance")
    val maintenance: Int = 0
) {
    /** Label rak ringkas, mis. "Rak A-01-03 · Fiksi". */
    val rackLabel: String
        get() = buildList {
            code?.takeIf { it.isNotBlank() }?.let { add("Rak $it") }
            name?.takeIf { it.isNotBlank() }?.let { add(it) }
        }.joinToString(" · ").ifBlank { "Rak belum ditentukan" }
}

data class CopyAvailabilityItem(
    @SerializedName("seq")
    val seq: Int = 0,

    @SerializedName("status")
    val status: String = "",

    @SerializedName("status_label")
    val statusLabel: String = "",

    @SerializedName("loanable")
    val loanable: Boolean = false,

    @SerializedName("location")
    val location: CopyAvailabilityLocation? = null
) {
    /** Nama eksemplar tanpa membocorkan kode unit. */
    val label: String
        get() = if (seq > 0) "Eksemplar $seq" else "Eksemplar"
}
