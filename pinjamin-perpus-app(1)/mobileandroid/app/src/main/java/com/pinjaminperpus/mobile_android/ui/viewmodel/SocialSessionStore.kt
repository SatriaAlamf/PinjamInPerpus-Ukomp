package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.SocialCapabilitiesResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialProfileResponse
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow

/**
 * Sesi sosial tingkat aplikasi (AN-01).
 *
 * Menyimpan profil sosial terakhir yang dimuat agar layar lain dapat membaca
 * username, jumlah pengikut, permintaan tertunda, dan capabilities tanpa
 * melakukan permintaan ulang. Sumber kebenaran tetap backend; ini hanya cache.
 */
object SocialSessionStore {

    private val _profile = MutableStateFlow<SocialProfileResponse?>(null)
    val profile: StateFlow<SocialProfileResponse?> = _profile.asStateFlow()

    val current: SocialProfileResponse?
        get() = _profile.value

    val username: String?
        get() = _profile.value?.username

    val capabilities: SocialCapabilitiesResponse?
        get() = _profile.value?.capabilities

    val isMember: Boolean
        get() = _profile.value?.capabilities?.membershipStatus == "active"

    val pendingFollowRequests: Int
        get() = _profile.value?.pendingFollowRequests ?: 0

    fun update(profile: SocialProfileResponse) {
        _profile.value = profile
    }

    fun clear() {
        _profile.value = null
    }
}
