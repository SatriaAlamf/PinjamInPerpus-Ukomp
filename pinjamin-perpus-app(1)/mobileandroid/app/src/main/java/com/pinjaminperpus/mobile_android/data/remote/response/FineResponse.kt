package com.pinjaminperpus.mobile_android.data.remote.response

import com.google.gson.annotations.SerializedName

data class FineCaseResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("code")
    val code: String,

    @SerializedName("status")
    val status: String,

    @SerializedName("origin")
    val origin: String,

    @SerializedName("subtotal_amount")
    val subtotalAmount: Int = 0,

    @SerializedName("paid_amount")
    val paidAmount: Int = 0,

    @SerializedName("outstanding_amount")
    val outstandingAmount: Int = 0,

    @SerializedName("issued_at")
    val issuedAt: String? = null,

    @SerializedName("borrowing_id")
    val borrowingId: Int? = null,

    @SerializedName("borrowing")
    val borrowing: FineBorrowingResponse? = null,

    @SerializedName("transactions")
    val transactions: List<FineTransactionResponse> = emptyList(),

    @SerializedName("charges")
    val charges: List<FineChargeResponse> = emptyList()
)

data class FineBorrowingResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("book")
    val book: BookMinimal? = null
)

data class FineTransactionResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("status")
    val status: String,

    @SerializedName("method")
    val method: String,

    @SerializedName("payment_code")
    val paymentCode: String,

    @SerializedName("requested_amount")
    val requestedAmount: Int = 0,

    @SerializedName("paid_amount")
    val paidAmount: Int = 0,

    @SerializedName("paid_at")
    val paidAt: String? = null,

    @SerializedName("created_at")
    val createdAt: String? = null
)

data class FineChargeResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("type")
    val type: String,

    @SerializedName("description")
    val description: String,

    @SerializedName("amount")
    val amount: Int = 0
)

data class FinePaymentInitiationResponse(
    @SerializedName("transaction_id")
    val transactionId: Int,

    @SerializedName("payment_code")
    val paymentCode: String,

    @SerializedName("order_id")
    val orderId: String,

    @SerializedName("snap_token")
    val snapToken: String? = null,

    @SerializedName("redirect_url")
    val redirectUrl: String? = null,

    @SerializedName("expires_at")
    val expiresAt: String? = null,

    @SerializedName("client_key")
    val clientKey: String? = null
)
