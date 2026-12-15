package com.pinjaminperpus.mobile_android.ui.viewmodel

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class BookPickerViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val catalog = FakeCatalogDataSource()
    private val social = FakeSocialDataSource()

    @Test
    fun `short queries do not hit catalog`() {
        val viewModel = BookPickerViewModel(catalog, social, "abc123")

        viewModel.onQueryChange("b")

        assertTrue(catalog.queries.isEmpty())
        assertFalse(viewModel.state.value.searched)
    }

    @Test
    fun `search is debounced and populates results`() {
        catalog.results = listOf(FakeCatalogDataSource.book(1), FakeCatalogDataSource.book(2))

        val viewModel = BookPickerViewModel(catalog, social, "abc123")
        viewModel.onQueryChange("bumi")
        assertTrue(catalog.queries.isEmpty())

        mainDispatcherRule.dispatcher.scheduler.advanceTimeBy(400)
        mainDispatcherRule.dispatcher.scheduler.runCurrent()

        assertEquals(listOf("bumi"), catalog.queries)
        assertEquals(2, viewModel.state.value.items.size)
        assertTrue(viewModel.state.value.searched)
    }

    @Test
    fun `selection toggles ids`() {
        val viewModel = BookPickerViewModel(catalog, social, "abc123")

        viewModel.toggleSelection(5)
        viewModel.toggleSelection(7)
        assertEquals(setOf(5, 7), viewModel.state.value.selectedIds)

        viewModel.toggleSelection(5)
        assertEquals(setOf(7), viewModel.state.value.selectedIds)
    }

    @Test
    fun `save sends selected ids to list`() {
        catalog.results = listOf(FakeCatalogDataSource.book(3))
        val viewModel = BookPickerViewModel(catalog, social, "listkey")

        viewModel.onQueryChange("buku")
        mainDispatcherRule.dispatcher.scheduler.advanceTimeBy(400)
        mainDispatcherRule.dispatcher.scheduler.runCurrent()

        viewModel.toggleSelection(3)
        viewModel.save()

        assertEquals(listOf("listkey" to listOf(3)), social.addedBooks)
        assertTrue(viewModel.state.value.saved)
        assertEquals("Buku ditambahkan ke daftar", viewModel.state.value.message)
    }

    @Test
    fun `save without selection is ignored`() {
        val viewModel = BookPickerViewModel(catalog, social, "listkey")

        viewModel.save()

        assertTrue(social.addedBooks.isEmpty())
        assertFalse(viewModel.state.value.saved)
    }

    @Test
    fun `pagination appends without duplicates`() {
        catalog.results = listOf(
            FakeCatalogDataSource.book(1),
            FakeCatalogDataSource.book(2)
        )
        catalog.lastPage = 2

        val viewModel = BookPickerViewModel(catalog, social, "listkey")
        viewModel.onQueryChange("buku")
        mainDispatcherRule.dispatcher.scheduler.advanceTimeBy(400)
        mainDispatcherRule.dispatcher.scheduler.runCurrent()

        catalog.results = listOf(
            FakeCatalogDataSource.book(2),
            FakeCatalogDataSource.book(3)
        )
        viewModel.loadMore()
        mainDispatcherRule.dispatcher.scheduler.runCurrent()

        assertEquals(listOf(1, 2, 3), viewModel.state.value.items.map { it.id })
        assertEquals(2, viewModel.state.value.page)
    }
}
