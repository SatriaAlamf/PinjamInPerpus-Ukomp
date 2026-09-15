package com.pinjaminperpus.mobile_android.data.remote.response

import com.google.gson.annotations.SerializedName

/**
 * Generic API Response wrapper matching backend ApiResponse trait
 * Backend returns: { success: boolean, message: string, data: T }
 */
data class ApiResponse<T>(
    @SerializedName("success")
    val success: Boolean,

    @SerializedName("message")
    val message: String,

    @SerializedName("data")
    val data: T? = null,

    @SerializedName("errors")
    val errors: Map<String, List<String>>? = null
)

/**
 * Member data returned from login endpoint
 * Matches backend MemberAuthController login response
 */
data class LoginResponse(
    @SerializedName("token")
    val token: String,

    @SerializedName("member")
    val member: MemberResponse
)

/**
 * Member data model matching backend Member model fields
 * Variable naming matches web-staff conventions (snake_case from API)
 */
data class MemberResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("user_id")
    val userId: Int? = null,

    @SerializedName("role")
    val role: String? = null,

    @SerializedName("member_id")
    val memberId: String? = null,

    @SerializedName("account_type")
    val accountType: String? = null,

    @SerializedName("can_use_member_features")
    val canUseMemberFeatures: Boolean = false,

    @SerializedName("name")
    val name: String,

    @SerializedName("email")
    val email: String,

    @SerializedName("phone")
    val phone: String? = null,

    @SerializedName("address")
    val address: String? = null,

    @SerializedName("type")
    val type: String? = null,

    @SerializedName("status")
    val status: String? = null,

    @SerializedName("membership_contact_email")
    val membershipContactEmail: String? = null,

    @SerializedName("membership_rejection_reason")
    val membershipRejectionReason: String? = null,

    @SerializedName("photo")
    val photo: String? = null,

    @SerializedName("fines")
    val fines: Int = 0,

    @SerializedName("active_borrowings_count")
    val activeBorrowingsCount: Int = 0
)

/**
 * Profile response with statistics
 * Matches backend MemberAuthController profile() response
 */
data class ProfileResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("user_id")
    val userId: Int? = null,

    @SerializedName("role")
    val role: String? = null,

    @SerializedName("member_id")
    val memberId: String? = null,

    @SerializedName("account_type")
    val accountType: String? = null,

    @SerializedName("can_use_member_features")
    val canUseMemberFeatures: Boolean = false,

    @SerializedName("name")
    val name: String,

    @SerializedName("email")
    val email: String,

    @SerializedName("phone")
    val phone: String? = null,

    @SerializedName("address")
    val address: String? = null,

    @SerializedName("type")
    val type: String? = null,

    @SerializedName("status")
    val status: String? = null,

    @SerializedName("membership_contact_email")
    val membershipContactEmail: String? = null,

    @SerializedName("membership_rejection_reason")
    val membershipRejectionReason: String? = null,

    @SerializedName("photo")
    val photo: String? = null,

    @SerializedName("fines")
    val fines: Int = 0,

    @SerializedName("statistics")
    val statistics: MemberStatistics? = null
)

/**
 * Statistics sub-object from profile response
 */
data class MemberStatistics(
    @SerializedName("total_borrowed")
    val totalBorrowed: Int = 0,

    @SerializedName("current_borrowing")
    val currentBorrowing: Int = 0,

    @SerializedName("total_fines_paid")
    val totalFinesPaid: Int = 0,

    @SerializedName("max_books_allowed")
    val maxBooksAllowed: Int = 2,

    @SerializedName("borrow_duration")
    val borrowDuration: Int = 7
)

/**
 * Registration request body matching backend validation rules
 */
data class RegisterRequest(
    @SerializedName("name")
    val name: String,

    @SerializedName("email")
    val email: String,

    @SerializedName("password")
    val password: String,

    @SerializedName("phone")
    val phone: String? = null,

    @SerializedName("address")
    val address: String? = null,

    @SerializedName("type")
    val type: String? = null
)

/**
 * Registration response from backend
 */
data class RegisterResponse(
    @SerializedName("member_id")
    val memberId: String? = null,

    @SerializedName("name")
    val name: String,

    @SerializedName("email")
    val email: String,

    @SerializedName("status")
    val status: String,

    @SerializedName("account_type")
    val accountType: String? = null,

    @SerializedName("can_use_member_features")
    val canUseMemberFeatures: Boolean = false
)

/**
 * Update profile request body
 */
data class UpdateProfileRequest(
    @SerializedName("name")
    val name: String? = null,

    @SerializedName("phone")
    val phone: String? = null,

    @SerializedName("address")
    val address: String? = null,

    @SerializedName("photo")
    val photo: String? = null
)

/**
 * Update profile response
 */
data class UpdateProfileResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("member_id")
    val memberId: String? = null,

    @SerializedName("account_type")
    val accountType: String? = null,

    @SerializedName("name")
    val name: String,

    @SerializedName("email")
    val email: String,

    @SerializedName("phone")
    val phone: String? = null,

    @SerializedName("address")
    val address: String? = null,

    @SerializedName("photo")
    val photo: String? = null
)

data class GoogleAuthRequest(
    @SerializedName("id_token")
    val idToken: String
)

data class MembershipRequest(
    @SerializedName("phone")
    val phone: String,

    @SerializedName("address")
    val address: String,

    @SerializedName("type")
    val type: String,

    @SerializedName("identity_card")
    val identityCard: String? = null
)

data class MembershipRequestResponse(
    @SerializedName("status")
    val status: String,

    @SerializedName("account_type")
    val accountType: String,

    @SerializedName("membership_contact_email")
    val membershipContactEmail: String? = null
)

/**
 * Change password request body
 */
data class ChangePasswordRequest(
    @SerializedName("current_password")
    val currentPassword: String,

    @SerializedName("new_password")
    val newPassword: String,

    @SerializedName("new_password_confirmation")
    val newPasswordConfirmation: String
)
