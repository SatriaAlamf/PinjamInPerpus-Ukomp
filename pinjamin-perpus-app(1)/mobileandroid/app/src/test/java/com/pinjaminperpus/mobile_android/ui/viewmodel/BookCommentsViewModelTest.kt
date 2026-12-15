package com.pinjaminperpus.mobile_android.ui.viewmodel

import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.advanceUntilIdle
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

@OptIn(ExperimentalCoroutinesApi::class)
class BookCommentsViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    @Test
    fun `load fetches comments with default sort`() {
        fake.commentItems = listOf(
            FakeSocialDataSource.comment(1, "Komentar satu"),
            FakeSocialDataSource.comment(2, "Komentar dua")
        )

        val viewModel = BookCommentsViewModel(fake, 5)
        viewModel.load()

        assertEquals(2, viewModel.state.value.items.size)
        assertEquals(listOf("recent"), fake.commentsSort)
        assertFalse(viewModel.state.value.loading)
    }

    @Test
    fun `sort change refetches with top`() {
        val viewModel = BookCommentsViewModel(fake, 5)
        viewModel.setSort("top")

        assertEquals("top", viewModel.state.value.sort)
        assertEquals("top", fake.commentsSort.last())
    }

    @Test
    fun `post sends trimmed body and reloads`() {
        val viewModel = BookCommentsViewModel(fake, 5)
        viewModel.post("  Halo dunia  ", false)

        assertEquals(listOf("Halo dunia"), fake.postedComments)
        assertEquals("Komentar dikirim", viewModel.state.value.message)
        assertFalse(viewModel.state.value.posting)
    }

    @Test
    fun `empty post is ignored`() {
        val viewModel = BookCommentsViewModel(fake, 5)
        viewModel.post("   ", false)

        assertTrue(fake.postedComments.isEmpty())
    }

    @Test
    fun `reply sends to parent and clears replying state`() {
        val viewModel = BookCommentsViewModel(fake, 5)
        viewModel.startReply(7)
        viewModel.reply(7, "Setuju!", false)

        assertEquals(listOf(7 to "Setuju!"), fake.postedReplies)
        assertEquals(null, viewModel.state.value.replyingTo)
        assertEquals("Balasan dikirim", viewModel.state.value.message)
    }

    @Test
    fun `like toggles optimistically using server counts`() {
        fake.commentItems = listOf(FakeSocialDataSource.comment(3, "Suka", likedByMe = false))

        val viewModel = BookCommentsViewModel(fake, 5)
        viewModel.load()
        viewModel.toggleLike(viewModel.state.value.items.first())

        val row = viewModel.state.value.items.first()
        assertTrue(row.likedByMe)
        assertEquals(2, row.likedCount)
        assertEquals(listOf(3), fake.likedCommentIds)
    }

    @Test
    fun `delete removes row and reports`() {
        fake.commentItems = listOf(FakeSocialDataSource.comment(4, "Hapus saya", isMine = true))

        val viewModel = BookCommentsViewModel(fake, 5)
        viewModel.load()
        viewModel.delete(4)

        assertEquals(listOf(4), fake.deletedCommentIds)
        assertTrue(viewModel.state.value.items.isEmpty())
        assertEquals("Komentar dihapus", viewModel.state.value.message)
    }

    @Test
    fun `open report loads reasons and submit sends comment report`() = runTest {
        val viewModel = BookCommentsViewModel(fake, bookId = 3)

        viewModel.openReport(11)
        advanceUntilIdle()

        assertEquals(11, viewModel.state.value.reportTargetId)
        assertEquals(3, viewModel.state.value.reportReasons.size)

        viewModel.submitReport("harassment", "Komentar kasar")
        advanceUntilIdle()

        assertEquals(1, fake.reportCalls.size)
        assertEquals("comment", fake.reportCalls.first().first)
        assertEquals(11, fake.reportCalls.first().second)
        assertEquals("harassment", fake.reportCalls.first().third)
        assertEquals("Laporan terkirim. Terima kasih.", viewModel.state.value.message)
        assertNull(viewModel.state.value.reportTargetId)
    }

    @Test
    fun `duplicate report shows existing message`() = runTest {
        fake.createReportResult = Result.success(
            com.pinjaminperpus.mobile_android.data.remote.response.CreateReportResponse(
                reportId = 4,
                status = "pending",
                duplicate = true
            )
        )

        val viewModel = BookCommentsViewModel(fake, bookId = 3)
        viewModel.openReport(12)
        advanceUntilIdle()
        viewModel.submitReport("spam", null)
        advanceUntilIdle()

        assertEquals("Laporan ini sudah pernah dikirim.", viewModel.state.value.message)
    }
}
