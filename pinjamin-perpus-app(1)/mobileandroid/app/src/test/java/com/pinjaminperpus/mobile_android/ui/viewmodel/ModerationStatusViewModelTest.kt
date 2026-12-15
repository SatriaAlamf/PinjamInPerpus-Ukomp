package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.AppealItemResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CreateAppealResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RestrictionItemResponse
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.advanceUntilIdle
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

@OptIn(ExperimentalCoroutinesApi::class)
class ModerationStatusViewModelTest {

    @get:Rule
    val dispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    @Test
    fun `load maps restrictions and appeals`() = runTest {
        fake.restrictionsResult = Result.success(
            listOf(
                RestrictionItemResponse(
                    type = "comment",
                    reasonCode = "harassment",
                    moderationActionId = 5,
                    endsAt = "2026-12-10T00:00:00Z",
                    isActive = true,
                    appealable = true
                ),
                RestrictionItemResponse(type = "warning", isActive = false)
            )
        )
        fake.appealsResult = Result.success(
            listOf(AppealItemResponse(appealId = 2, moderationActionId = 5, message = "Mohon tinjau", status = "pending"))
        )

        val vm = ModerationStatusViewModel(fake)
        vm.load()
        advanceUntilIdle()

        val state = vm.state.value
        assertEquals(1, state.activeRestrictions.size)
        assertEquals(1, state.appealable.size)
        assertEquals(1, state.appeals.size)
        assertNull(state.error)
        assertTrue(!state.loading)
    }

    @Test
    fun `short appeal message is rejected locally`() = runTest {
        val vm = ModerationStatusViewModel(fake)
        vm.appeal(5, "pendek")
        advanceUntilIdle()

        assertEquals(0, fake.appealCalls.size)
        assertEquals("Banding minimal 10 karakter.", vm.state.value.error)
    }

    @Test
    fun `appeal sends action id and reloads`() = runTest {
        fake.createAppealResult = Result.success(CreateAppealResponse(appealId = 9, status = "pending"))

        val vm = ModerationStatusViewModel(fake)
        vm.appeal(7, "Saya tidak melanggar aturan komunitas.")
        advanceUntilIdle()

        assertEquals(1, fake.appealCalls.size)
        assertEquals(7, fake.appealCalls.first().first)
        assertEquals("Banding terkirim. Tunggu keputusan moderator.", vm.state.value.message)
    }

    @Test
    fun `appeal failure surfaces error`() = runTest {
        fake.createAppealResult = Result.failure(FakeSocialDataSource.failure("Banding sudah ada", 422))

        val vm = ModerationStatusViewModel(fake)
        vm.appeal(7, "Sudah pernah mengirim banding ini.")
        advanceUntilIdle()

        assertEquals("Banding sudah ada", vm.state.value.error)
        assertTrue(!vm.state.value.submitting)
    }
}
