package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.SocialFollowResultResponse
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class SocialProfileViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    @After
    fun tearDown() {
        SocialSessionStore.clear()
    }

    /** T-AVM-01: memuat profil & capabilities. */
    @Test
    fun `load success exposes profile and updates session store`() {
        val viewModel = SocialProfileViewModel(fake)

        viewModel.load()

        val state = viewModel.state.value
        assertFalse(state.loading)
        assertEquals("ndoggorakarik", state.profile?.username)
        assertEquals("ndoggorakarik", SocialSessionStore.username)
        assertNull(state.error)
    }

    /** T-AVM-01: error server dipetakan ke state error, bukan crash. */
    @Test
    fun `load failure exposes error message`() {
        fake.myProfile = Result.failure(FakeSocialDataSource.failure("Gagal memuat profil"))

        val viewModel = SocialProfileViewModel(fake)
        viewModel.load()

        val state = viewModel.state.value
        assertFalse(state.loading)
        assertNull(state.profile)
        assertEquals("Gagal memuat profil", state.error)
    }

    /** T-AVM-03 (bagian profil): simpan perubahan menampilkan pesan sukses. */
    @Test
    fun `update profile success shows confirmation and clears saving flag`() {
        val viewModel = SocialProfileViewModel(fake)

        viewModel.updateProfile("Nama Baru", "Bio baru")

        val state = viewModel.state.value
        assertFalse(state.saving)
        assertEquals("Profil berhasil disimpan", state.message)
        assertEquals("ndoggorakarik", state.profile?.username)
    }

    @Test
    fun `update profile failure keeps saving false and surfaces error`() {
        fake.updateProfileResult = Result.failure(FakeSocialDataSource.failure("Bio terlalu panjang", 422))

        val viewModel = SocialProfileViewModel(fake)
        viewModel.updateProfile("Nama", "x")

        val state = viewModel.state.value
        assertFalse(state.saving)
        assertEquals("Bio terlalu panjang", state.error)
    }

    /** T-AVM-03: username error ditempatkan pada field terpisah. */
    @Test
    fun `change username failure sets username error only`() {
        fake.changeUsernameResult =
            Result.failure(FakeSocialDataSource.failure("Username sudah dipakai", 422))

        val viewModel = SocialProfileViewModel(fake)
        viewModel.changeUsername("dipakai")

        val state = viewModel.state.value
        assertFalse(state.saving)
        assertEquals("Username sudah dipakai", state.usernameError)
        assertNull(state.message)
    }

    /** T-AVM-08 (bagian status): capabilities membership ikut tersimpan di sesi. */
    @Test
    fun `session store reflects membership capability from profile`() {
        fake.myProfile = Result.success(
            FakeSocialDataSource.sampleProfile().copy(
                capabilities = com.pinjaminperpus.mobile_android.data.remote.response.SocialCapabilitiesResponse(
                    canCreateList = true,
                    canRate = true,
                    canComment = true,
                    membershipStatus = "active"
                )
            )
        )

        val viewModel = SocialProfileViewModel(fake)
        viewModel.load()

        assertTrue(SocialSessionStore.isMember)
        assertEquals("active", SocialSessionStore.capabilities?.membershipStatus)
    }

    @Test
    fun `clearMessage removes transient message`() {
        fake.followResult = Result.success(SocialFollowResultResponse(status = "following"))
        val viewModel = SocialProfileViewModel(fake)

        viewModel.updateProfile("Nama", null)
        viewModel.clearMessage()

        assertNull(viewModel.state.value.message)
    }
}
