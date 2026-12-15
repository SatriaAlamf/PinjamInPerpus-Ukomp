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

    /**
     * Tenggat pelunasan denda (fine_due_days). Null = tanpa tenggat.
     * Dipakai untuk memberi tahu anggota kapan denda harus dilunasi.
     */
    @SerializedName("due_at")
    val dueAt: String? = null,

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

    /**
     * `manual_method` hanya diisi untuk pembayaran yang dicatat staff
     * (cash / transfer / debit / qris). Tanpa field ini, pembayaran tunai
     * terbaca sebagai "MANUAL" dan metode aslinya tidak diketahui anggota.
     */
    @SerializedName("manual_method")
    val manualMethod: String? = null,

    /**
     * Petugas yang memproses pembayaran manual (null untuk pembayaran online).
     */
    @SerializedName("processed_by_user")
    val processedByUser: FineProcessorResponse? = null,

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

/**
 * Label metode pembayaran yang ramah anggota.
 *
 * Pembayaran manual bisa berupa tunai, transfer, kartu debit, atau QRIS —
 * semuanya bernilai `method = "manual"` di API sehingga `manual_method`
 * harus dibaca lebih dulu.
 */
fun FineTransactionResponse.methodLabel(): String = when (method.lowercase()) {
    "manual" -> when (manualMethod?.lowercase()) {
        "cash", "tunai" -> "Tunai"
        "transfer" -> "Transfer bank"
        "debit" -> "Kartu debit"
        "qris" -> "QRIS"
        null, "" -> "Manual (meja)"
        else -> manualMethod!!.replaceFirstChar { it.uppercase() }
    }
    "midtrans" -> "Online (Midtrans)"
    "xendit" -> "Online (Xendit)"
    else -> method.uppercase()
}

data class FineProcessorResponse(
    @SerializedName("id")
    val id: Int = 0,

    @SerializedName("name")
    val name: String? = null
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

    @SerializedName("invoice_url")
    val invoiceUrl: String? = null,

    @SerializedName("expires_at")
    val expiresAt: String? = null
)
