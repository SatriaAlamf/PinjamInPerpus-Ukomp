package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import kotlinx.coroutines.ExperimentalCoroutinesApi
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

@OptIn(ExperimentalCoroutinesApi::class)
class SocialSearchViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    @Test
    fun `queries shorter than two characters do not hit the api`() {
        val viewModel = SocialSearchViewModel(fake)

        viewModel.onQueryChange("a")

        assertTrue(fake.searchTerms.isEmpty())
        assertFalse(viewModel.state.value.searched)
    }

    @Test
    fun `query is debounced before searching`() {
        fake.searchResult = listOf(FakeSocialDataSource.user(3, "tiga")) to null
        val viewModel = SocialSearchViewModel(fake)

        viewModel.onQueryChange("tig")
        assertTrue("Pencarian tidak boleh langsung jalan", fake.searchTerms.isEmpty())

        mainDispatcherRule.dispatcher.scheduler.advanceTimeBy(400)
        mainDispatcherRule.dispatcher.scheduler.runCurrent()

        assertEquals(listOf("tig"), fake.searchTerms)
        assertEquals(1, viewModel.state.value.items.size)
        assertTrue(viewModel.state.value.searched)
    }

    @Test
    fun `new query cancels previous pending search`() {
        fake.searchResult = listOf(FakeSocialDataSource.user(4, "empat")) to null
        val viewModel = SocialSearchViewModel(fake)

        viewModel.onQueryChange("emp")
        mainDispatcherRule.dispatcher.scheduler.advanceTimeBy(100)
        viewModel.onQueryChange("empat")
        mainDispatcherRule.dispatcher.scheduler.advanceTimeBy(400)
        mainDispatcherRule.dispatcher.scheduler.runCurrent()

        assertEquals(listOf("empat"), fake.searchTerms)
    }

    @Test
    fun `pagination appends and dedupes`() {
        fake.searchResult = listOf(
            FakeSocialDataSource.user(1, "satu"),
            FakeSocialDataSource.user(2, "dua")
        ) to PaginationInfo(currentPage = 1, lastPage = 2, total = 3)

        val viewModel = SocialSearchViewModel(fake)
        viewModel.onQueryChange("du")
        mainDispatcherRule.dispatcher.scheduler.advanceUntilIdle()

        fake.searchResult = listOf(
            FakeSocialDataSource.user(2, "dua"),
            FakeSocialDataSource.user(3, "tiga")
        ) to PaginationInfo(currentPage = 2, lastPage = 2, total = 3)

        viewModel.loadMore()
        mainDispatcherRule.dispatcher.scheduler.advanceUntilIdle()

        assertEquals(listOf(1, 2, 3), viewModel.state.value.items.map { it.userId })
        assertEquals(2, viewModel.state.value.page)
    }

    @Test
    fun `toggle follow updates row optimistically`() {
        fake.searchResult = listOf(FakeSocialDataSource.user(9, "sembilan")) to null
        val viewModel = SocialSearchViewModel(fake)

        viewModel.onQueryChange("sem")
        mainDispatcherRule.dispatcher.scheduler.advanceUntilIdle()
        viewModel.toggleFollow(viewModel.state.value.items.first())

        assertTrue(viewModel.state.value.items.first().following)
        assertEquals("Mengikuti pengguna", viewModel.state.value.message)
    }
}
