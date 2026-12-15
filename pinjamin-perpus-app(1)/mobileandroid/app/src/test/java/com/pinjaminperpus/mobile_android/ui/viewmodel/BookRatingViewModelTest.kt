package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.MyRatingSummaryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RatingSummaryResponse
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class BookRatingViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    @Test
    fun `load exposes summary and personal state`() {
        fake.ratingSummaryValue = RatingSummaryResponse(
            averageRating = 4.3,
            ratingsCount = 10,
            distribution = mapOf("4.0" to 6, "5.0" to 4)
        )
        fake.myRatingSummaryValue = MyRatingSummaryResponse(myRating = 4.0, canRate = true)

        val viewModel = BookRatingViewModel(fake, 12)
        viewModel.load()

        val state = viewModel.state.value
        assertFalse(state.loading)
        assertEquals(4.3, state.summary.averageRating, 0.001)
        assertEquals(10, state.summary.ratingsCount)
        assertEquals(4.0, state.mine.myRating)
        assertTrue(state.mine.canRate)
    }

    @Test
    fun `submit sends rating and updates my rating`() {
        fake.ratingSummaryValue = RatingSummaryResponse(averageRating = 4.0, ratingsCount = 1)

        val viewModel = BookRatingViewModel(fake, 12)
        viewModel.submit(4.5)

        assertEquals(listOf(4.5), fake.submittedRatings)
        assertEquals(4.5, viewModel.state.value.mine.myRating)
        assertEquals("Rating disimpan", viewModel.state.value.message)
        assertFalse(viewModel.state.value.submitting)
    }

    @Test
    fun `remove clears my rating`() {
        fake.myRatingSummaryValue = MyRatingSummaryResponse(myRating = 3.0, canRate = true)

        val viewModel = BookRatingViewModel(fake, 12)
        viewModel.load()
        viewModel.remove()

        assertNull(viewModel.state.value.mine.myRating)
        assertEquals("Rating dihapus", viewModel.state.value.message)
    }

    @Test
    fun `guest sees can rate false`() {
        fake.myRatingSummaryValue = MyRatingSummaryResponse(canRate = false)

        val viewModel = BookRatingViewModel(fake, 12)
        viewModel.load()

        assertFalse(viewModel.state.value.mine.canRate)
    }
}
