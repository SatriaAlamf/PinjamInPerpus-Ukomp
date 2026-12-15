package com.pinjaminperpus.mobile_android.data.remote.response

import com.google.gson.annotations.SerializedName

/**
 * Respons POST /api/mobile/copies/eligibility (04 §7.10).
 * Hanya berisi kode eksemplar yang dipindai, tanpa kondisi unit atau data anggota lain.
 */
data class CopyEligibilityResponse(
    @SerializedName("copy")
    val copy: EligibleCopy? = null,

    @SerializedName("book")
    val book: EligibleBook? = null,

    @SerializedName("loanable")
    val loanable: Boolean = false,

    @SerializedName("reason_code")
    val reasonCode: String? = null,

    @SerializedName("reason_text")
    val reasonText: String? = null,

    @SerializedName("can_request_borrow")
    val canRequestBorrow: Boolean = false,

    @SerializedName("can_request_return")
    val canRequestReturn: Boolean = false,

    @SerializedName("can_request_extension")
    val canRequestExtension: Boolean = false,

    @SerializedName("active_borrowing_id")
    val activeBorrowingId: Int? = null,

    @SerializedName("quota_left")
    val quotaLeft: Int = 0
)

data class EligibleCopy(
    @SerializedName("copy_code")
    val copyCode: String? = null,

    @SerializedName("location")
    val location: String? = null
)

data class EligibleBook(
    @SerializedName("id")
    val id: Int? = null,

    @SerializedName("title")
    val title: String? = null,

    @SerializedName("author")
    val author: String? = null,

    @SerializedName("cover")
    val cover: String? = null
)

data class CopyEligibilityRequest(
    @SerializedName("code")
    val code: String
)
