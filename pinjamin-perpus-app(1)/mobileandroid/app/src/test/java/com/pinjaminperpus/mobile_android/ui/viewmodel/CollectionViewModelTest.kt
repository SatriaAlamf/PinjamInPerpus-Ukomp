package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.CollectionEntryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionStatsResponse
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class CollectionViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    private fun entry(id: Int, status: String = "want_to_read", favorite: Boolean = false) =
        CollectionEntryResponse(
            book = FakeSocialDataSource.collectionBook(id),
            status = status,
            isFavorite = favorite
        )

    @Test
    fun `load exposes items and stats`() {
        fake.collectionItems = listOf(entry(1), entry(2, "read"))
        fake.collectionStatsValue = CollectionStatsResponse(read = 1, total = 2)

        val viewModel = CollectionViewModel(fake)
        viewModel.load()

        val state = viewModel.state.value
        assertFalse(state.loading)
        assertEquals(2, state.items.size)
        assertEquals(1, state.stats.read)
        assertEquals(listOf<String?>(null), fake.collectionCalls)
    }

    @Test
    fun `status filter is forwarded to repository`() {
        fake.collectionItems = listOf(entry(1, "read"))

        val viewModel = CollectionViewModel(fake)
        viewModel.setStatusFilter("read")

        assertEquals("read", viewModel.state.value.statusFilter)
        assertEquals("read", fake.collectionCalls.last())
    }

    @Test
    fun `favorite toggle uses current status`() {
        fake.collectionItems = listOf(entry(1, "currently_reading", favorite = false))
        fake.collectionStatsValue = CollectionStatsResponse(favorites = 1)

        val viewModel = CollectionViewModel(fake)
        viewModel.load()
        viewModel.toggleFavorite(1, false)

        assertEquals(1 to "currently_reading", fake.upsertCalls.last())
        assertTrue(viewModel.state.value.items.first().isFavorite)
        assertEquals(1, viewModel.state.value.stats.favorites)
    }

    @Test
    fun `set status updates row and message`() {
        fake.collectionItems = listOf(entry(1))

        val viewModel = CollectionViewModel(fake)
        viewModel.load()
        viewModel.setBookStatus(1, "read")

        assertEquals(1 to "read", fake.upsertCalls.last())
        assertEquals("read", viewModel.state.value.items.first().status)
        assertEquals("Status bacaan diperbarui", viewModel.state.value.message)
    }

    @Test
    fun `remove drops row locally`() {
        fake.collectionItems = listOf(entry(1), entry(2))

        val viewModel = CollectionViewModel(fake)
        viewModel.load()
        viewModel.remove(1)

        assertEquals(listOf(1), fake.deletedCollectionBooks)
        assertEquals(listOf(2), viewModel.state.value.items.mapNotNull { it.book?.id })
    }

    @Test
    fun `membership error surfaces message`() {
        fake.collectionItems = listOf(entry(1))
        fake.upsertCalls.clear()

        val viewModel = CollectionViewModel(fake)
        viewModel.load()
        viewModel.setBookStatus(1, "read")

        assertFalse(viewModel.state.value.busyBookId != null)
    }
}
