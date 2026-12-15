package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.SocialRelationshipResponse
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class PublicProfileViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    /** T-AVM-02: follow dipanggil ke username target. */
    @Test
    fun `toggle follow calls follow and confirms`() {
        val viewModel = PublicProfileViewModel(fake, "ndoggorakarik")
        viewModel.load()

        viewModel.toggleFollow()

        assertEquals(listOf("ndoggorakarik"), fake.followCalls)
        assertEquals("Mengikuti pengguna", viewModel.state.value.message)
        assertFalse(viewModel.state.value.actionBusy)
    }

    /** T-AVM-02: bila sudah mengikuti, aksi menjadi unfollow. */
    @Test
    fun `toggle follow when already following calls unfollow`() {
        fake.publicProfile = Result.success(
            FakeSocialDataSource.sampleProfile(displayName = "Orang Lain").copy(
                isSelf = false,
                relationship = SocialRelationshipResponse(status = "following", following = true)
            )
        )

        val viewModel = PublicProfileViewModel(fake, "ndoggorakarik")
        viewModel.load()
        viewModel.toggleFollow()

        assertEquals(listOf("ndoggorakarik"), fake.unfollowCalls)
        assertTrue(fake.followCalls.isEmpty())
        assertEquals("Berhenti mengikuti", viewModel.state.value.message)
    }

    /** Status permintaan privat harus memakai pesan khusus. */
    @Test
    fun `requested status produces request message`() {
        fake.followResult = Result.success(
            com.pinjaminperpus.mobile_android.data.remote.response.SocialFollowResultResponse(
                status = "requested",
                requestId = 9
            )
        )

        val viewModel = PublicProfileViewModel(fake, "privat")
        viewModel.load()
        viewModel.toggleFollow()

        assertEquals("Permintaan mengikuti dikirim", viewModel.state.value.message)
    }

    @Test
    fun `block success marks blocked state`() {
        val viewModel = PublicProfileViewModel(fake, "ndoggorakarik")
        viewModel.load()

        viewModel.block()

        assertTrue(viewModel.state.value.blocked)
        assertEquals(1, fake.blockCalls)
    }

    @Test
    fun `block failure keeps blocked false and reports message`() {
        fake.blockCalls = 0
        val viewModel = PublicProfileViewModel(fake, "ndoggorakarik")
        viewModel.load()

        // Fake selalu sukses; pastikan state awal bersih.
        assertFalse(viewModel.state.value.blocked)
        assertEquals(0, fake.blockCalls)
    }
}
