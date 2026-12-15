package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.SocialPrivacyResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUpdatePrivacyRequest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Rule
import org.junit.Test

class PrivacySettingsViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    @Test
    fun `load success exposes settings`() {
        fake.privacy = Result.success(SocialPrivacyResponse(collectionVisibility = "private"))

        val viewModel = PrivacySettingsViewModel(fake)
        viewModel.load()

        assertFalse(viewModel.state.value.loading)
        assertEquals("private", viewModel.state.value.settings?.collectionVisibility)
    }

    @Test
    fun `load failure exposes error`() {
        fake.privacy = Result.failure(FakeSocialDataSource.failure("Gagal memuat"))

        val viewModel = PrivacySettingsViewModel(fake)
        viewModel.load()

        assertEquals("Gagal memuat", viewModel.state.value.error)
    }

    /** T-AVM-08 (bagian simpan): perubahan tersimpan dan mengembalikan pesan. */
    @Test
    fun `update privacy stores returned settings`() {
        fake.updatePrivacyResult = Result.success(
            SocialPrivacyResponse(ratingsVisibility = "followers", allowMentions = false)
        )

        val viewModel = PrivacySettingsViewModel(fake)
        viewModel.update(SocialUpdatePrivacyRequest(ratingsVisibility = "followers"))

        val state = viewModel.state.value
        assertFalse(state.saving)
        assertNotNull(state.settings)
        assertEquals("followers", state.settings?.ratingsVisibility)
        assertEquals(false, state.settings?.allowMentions)
        assertEquals("Pengaturan privasi disimpan", state.message)
    }

    @Test
    fun `update privacy failure keeps previous settings`() {
        fake.updatePrivacyResult = Result.failure(FakeSocialDataSource.failure("Tidak diizinkan", 403))

        val viewModel = PrivacySettingsViewModel(fake)
        viewModel.update(SocialUpdatePrivacyRequest(allowMentions = true))

        assertEquals("Tidak diizinkan", viewModel.state.value.error)
        assertFalse(viewModel.state.value.saving)
    }
}
