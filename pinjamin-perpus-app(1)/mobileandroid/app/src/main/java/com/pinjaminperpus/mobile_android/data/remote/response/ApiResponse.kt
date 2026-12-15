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
    val member: MemberResponse? = null,

    @SerializedName("user")
    val user: CentralUserResponse? = null,

    @SerializedName("profile")
    val profile: MemberResponse? = null
)

data class CentralUserResponse(
    @SerializedName("id")
    val id: Int,

    @SerializedName("name")
    val name: String,

    @SerializedName("email")
    val email: String,

    @SerializedName("phone")
    val phone: String? = null,

    @SerializedName("photo")
    val photo: String? = null,

    @SerializedName("role")
    val role: String,

    @SerializedName("status")
    val status: String,

    @SerializedName("email_verified")
    val emailVerified: Boolean = false,

    @SerializedName("has_password")
    val hasPassword: Boolean = true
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
    @SerializedName("membership_type_id")
    val membershipTypeId: Int,

    @SerializedName("full_name")
    val fullName: String,

    @SerializedName("phone")
    val phone: String,

    @SerializedName("address")
    val address: String,

    /** NIK 16 digit. Wajib hanya untuk dokumen KTP/KIA (D-NIK-6). */
    @SerializedName("nik")
    val nik: String? = null,

    @SerializedName("identity_type")
    val identityType: String,

    @SerializedName("identity_number")
    val identityNumber: String? = null,

    /** Tanggal lahir (YYYY-MM-DD). */
    @SerializedName("date_of_birth")
    val dateOfBirth: String? = null,

    /** L / P. */
    @SerializedName("gender")
    val gender: String? = null,

    /** Alamat wilayah (kode BPS wilayah.id). */
    @SerializedName("province_code")
    val provinceCode: String? = null,
    @SerializedName("province_name")
    val provinceName: String? = null,
    @SerializedName("city_code")
    val cityCode: String? = null,
    @SerializedName("city_name")
    val cityName: String? = null,
    @SerializedName("district_code")
    val districtCode: String? = null,
    @SerializedName("district_name")
    val districtName: String? = null,
    @SerializedName("village_code")
    val villageCode: String? = null,
    @SerializedName("village_name")
    val villageName: String? = null,
    @SerializedName("postal_code")
    val postalCode: String? = null,

    /** NISN 10 digit. Wajib untuk tipe Siswa (D-NIK-4). */
    @SerializedName("nisn")
    val nisn: String? = null,

    /** Nama sekolah / universitas. Wajib untuk Siswa dan Mahasiswa. */
    @SerializedName("institution_name")
    val institutionName: String? = null
)

data class MembershipTypeItem(
    @SerializedName("id")
    val id: Int,

    @SerializedName("name")
    val name: String
)

data class MembershipApplicationStatus(
    @SerializedName("status")
    val status: String,

    @SerializedName("rejection_reason")
    val rejectionReason: String? = null,

    @SerializedName("revision_notes")
    val revisionNotes: String? = null,

    /** Hanya terisi untuk pengajuan baru; objek lama bisa tanpa relasi ini. */
    @SerializedName("membership_type")
    val membershipType: MembershipTypeItem? = null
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

/**
 * Modern Central Auth Data Classes
 */
data class RegisterUserRequest(
    @SerializedName("name")
    val name: String,

    @SerializedName("email")
    val email: String,

    @SerializedName("password")
    val password: String,

    @SerializedName("password_confirmation")
    val passwordConfirmation: String,
    /** Token Cloudflare Turnstile. null bila widget tidak aktif (enforcement off). */
    @SerializedName("cf-turnstile-response")
    val turnstileToken: String? = null
)

data class VerifyEmailRequest(
    @SerializedName("email")
    val email: String,

    @SerializedName("otp")
    val otp: String
)

data class ResendOtpRequest(
    @SerializedName("email")
    val email: String
)

data class ForgotPasswordRequest(
    @SerializedName("email")
    val email: String
)

data class VerifyResetOtpRequest(
    @SerializedName("email")
    val email: String,

    @SerializedName("otp")
    val otp: String
)

data class VerifyResetOtpResponse(
    @SerializedName("email")
    val email: String,

    @SerializedName("reset_token")
    val resetToken: String
)

data class ResetPasswordRequest(
    @SerializedName("email")
    val email: String,

    @SerializedName("reset_token")
    val resetToken: String,

    @SerializedName("password")
    val password: String,

    @SerializedName("password_confirmation")
    val passwordConfirmation: String
)
