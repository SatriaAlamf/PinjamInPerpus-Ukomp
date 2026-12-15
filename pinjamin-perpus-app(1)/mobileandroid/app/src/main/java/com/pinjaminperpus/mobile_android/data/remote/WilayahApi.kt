package com.pinjaminperpus.mobile_android.data.remote

import com.google.gson.annotations.SerializedName
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import retrofit2.http.GET
import retrofit2.http.Path

/**
 * Data wilayah Indonesia untuk form keanggotaan.
 *
 * Sumber: wilayah.id (kode BPS), API pihak ketiga — keputusan revisi sama
 * dengan web staff. Semua panggilan harus tahan gagal: layar pengajuan
 * menyediakan mode isi manual bila jaringan/API tidak tersedia.
 */
data class WilayahItem(
    @SerializedName("code")
    val code: String,

    @SerializedName("name")
    val name: String
)

data class WilayahListResponse(
    @SerializedName("data")
    val data: List<WilayahItem> = emptyList()
)

interface WilayahService {

    @GET("provinces.json")
    suspend fun provinces(): WilayahListResponse

    @GET("regencies/{code}.json")
    suspend fun regencies(@Path("code") code: String): WilayahListResponse

    @GET("districts/{code}.json")
    suspend fun districts(@Path("code") code: String): WilayahListResponse

    @GET("villages/{code}.json")
    suspend fun villages(@Path("code") code: String): WilayahListResponse
}

object WilayahApi {

    private const val BASE_URL = "https://wilayah.id/api/"

    val service: WilayahService by lazy {
        Retrofit.Builder()
            .baseUrl(BASE_URL)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(WilayahService::class.java)
    }
}
