package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.WilayahApi
import com.pinjaminperpus.mobile_android.data.remote.WilayahItem
import com.pinjaminperpus.mobile_android.data.remote.response.MembershipApplicationStatus
import com.pinjaminperpus.mobile_android.data.remote.response.MembershipTypeItem
import com.pinjaminperpus.mobile_android.data.repository.AuthRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

/** Isi formulir pengajuan keanggotaan (R14). */
data class MembershipFormPayload(
    val membershipTypeId: Int,
    val fullName: String,
    val phone: String,
    val address: String,
    val identityType: String,
    val identityNumber: String?,
    val nik: String?,
    val dateOfBirth: String,
    val gender: String?,
    val provinceCode: String?,
    val provinceName: String,
    val cityCode: String?,
    val cityName: String,
    val districtCode: String?,
    val districtName: String,
    val villageCode: String?,
    val villageName: String,
    val postalCode: String?,
    val nisn: String? = null,
    val institutionName: String? = null
)

class MembershipApplicationViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val repository = AuthRepository(apiService, authPreferences)

    data class UiState(
        val loading: Boolean = false,
        val submitting: Boolean = false,
        val types: List<MembershipTypeItem> = emptyList(),
        val application: MembershipApplicationStatus? = null,
        val error: String? = null,
        val successMessage: String? = null,
        val provinces: List<WilayahItem> = emptyList(),
        val cities: List<WilayahItem> = emptyList(),
        val districts: List<WilayahItem> = emptyList(),
        val villages: List<WilayahItem> = emptyList(),
        val loadingRegion: Boolean = false,
        /** Terisi bila API wilayah gagal; layar menawarkan isi manual. */
        val regionError: String? = null
    )

    private val _state = MutableStateFlow(UiState())
    val state: StateFlow<UiState> = _state.asStateFlow()

    /** Muat tipe keanggotaan + status pengajuan terakhir. */
    fun refresh() {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)

            repository.getMembershipTypes()
                .onSuccess { types -> _state.value = _state.value.copy(types = types) }
                .onFailure { error -> _state.value = _state.value.copy(error = error.message) }

            repository.getMembershipApplicationStatus()
                .onSuccess { application ->
                    _state.value = _state.value.copy(application = application)
                }

            loadProvinces()
            _state.value = _state.value.copy(loading = false)
        }
    }

    fun loadProvinces() {
        viewModelScope.launch {
            _state.value = _state.value.copy(loadingRegion = true, regionError = null)
            try {
                val provinces = WilayahApi.service.provinces().data
                _state.value = _state.value.copy(provinces = provinces)
            } catch (e: Exception) {
                _state.value = _state.value.copy(
                    regionError = "Data wilayah tidak dapat dimuat. Isi wilayah secara manual."
                )
            } finally {
                _state.value = _state.value.copy(loadingRegion = false)
            }
        }
    }

    fun loadCities(provinceCode: String) {
        viewModelScope.launch {
            _state.value = _state.value.copy(
                cities = emptyList(), districts = emptyList(), villages = emptyList(), loadingRegion = true
            )
            try {
                _state.value = _state.value.copy(cities = WilayahApi.service.regencies(provinceCode).data)
            } catch (e: Exception) {
                _state.value = _state.value.copy(regionError = "Gagal memuat kota/kabupaten. Isi manual atau coba lagi.")
            } finally {
                _state.value = _state.value.copy(loadingRegion = false)
            }
        }
    }

    fun loadDistricts(cityCode: String) {
        viewModelScope.launch {
            _state.value = _state.value.copy(districts = emptyList(), villages = emptyList(), loadingRegion = true)
            try {
                _state.value = _state.value.copy(districts = WilayahApi.service.districts(cityCode).data)
            } catch (e: Exception) {
                _state.value = _state.value.copy(regionError = "Gagal memuat kecamatan. Isi manual atau coba lagi.")
            } finally {
                _state.value = _state.value.copy(loadingRegion = false)
            }
        }
    }

    fun loadVillages(districtCode: String) {
        viewModelScope.launch {
            _state.value = _state.value.copy(villages = emptyList(), loadingRegion = true)
            try {
                _state.value = _state.value.copy(villages = WilayahApi.service.villages(districtCode).data)
            } catch (e: Exception) {
                _state.value = _state.value.copy(regionError = "Gagal memuat kelurahan/desa. Isi manual atau coba lagi.")
            } finally {
                _state.value = _state.value.copy(loadingRegion = false)
            }
        }
    }

    fun submit(payload: MembershipFormPayload) {
        viewModelScope.launch {
            _state.value = _state.value.copy(submitting = true, error = null, successMessage = null)

            repository.requestMembership(
                membershipTypeId = payload.membershipTypeId,
                fullName = payload.fullName,
                phone = payload.phone,
                address = payload.address,
                nik = payload.nik,
                identityType = payload.identityType,
                identityNumber = payload.identityNumber,
                nisn = payload.nisn,
                institutionName = payload.institutionName,
                dateOfBirth = payload.dateOfBirth,
                gender = payload.gender,
                provinceCode = payload.provinceCode,
                provinceName = payload.provinceName,
                cityCode = payload.cityCode,
                cityName = payload.cityName,
                districtCode = payload.districtCode,
                districtName = payload.districtName,
                villageCode = payload.villageCode,
                villageName = payload.villageName,
                postalCode = payload.postalCode
            )
                .onSuccess {
                    _state.value = _state.value.copy(
                        submitting = false,
                        successMessage = "Pengajuan terkirim. Datang ke perpustakaan membawa identitas asli untuk verifikasi."
                    )
                    refresh()
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(
                        submitting = false,
                        error = error.message ?: "Gagal mengirim pengajuan keanggotaan"
                    )
                }
        }
    }

    fun clearMessages() {
        _state.value = _state.value.copy(error = null, successMessage = null)
    }
}
