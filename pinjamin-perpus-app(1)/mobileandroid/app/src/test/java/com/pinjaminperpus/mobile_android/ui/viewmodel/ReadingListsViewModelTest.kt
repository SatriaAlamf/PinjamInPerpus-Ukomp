package com.pinjaminperpus.mobile_android.ui.viewmodel

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

class ReadingListsViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    @Test
    fun `loads own lists by default`() {
        fake.mineLists = listOf(FakeSocialDataSource.sampleList(id = 1, slug = "satu"))

        val viewModel = ReadingListsViewModel(fake)
        viewModel.load()

        assertEquals(ListsTab.MINE, viewModel.state.value.tab)
        assertEquals(1, viewModel.state.value.items.size)
        assertFalse(viewModel.state.value.loading)
    }

    @Test
    fun `switching tab loads different source`() {
        fake.discoverListsValue = listOf(FakeSocialDataSource.sampleList(id = 9, slug = "discover"))

        val viewModel = ReadingListsViewModel(fake)
        viewModel.selectTab(ListsTab.DISCOVER)

        assertEquals(ListsTab.DISCOVER, viewModel.state.value.tab)
        assertEquals("discover", viewModel.state.value.items.first().slug)
    }

    @Test
    fun `create sends request and keeps mine tab`() {
        val viewModel = ReadingListsViewModel(fake)
        viewModel.create("Daftar Baru", "Deskripsi", "private")

        val request = fake.createdListRequests.last()
        assertEquals("Daftar Baru", request.title)
        assertEquals("private", request.visibility)
        assertEquals(ListsTab.MINE, viewModel.state.value.tab)
        assertEquals("Daftar dibuat", viewModel.state.value.message)
    }

    @Test
    fun `follow and unfollow toggle row state`() {
        fake.mineLists = listOf(FakeSocialDataSource.sampleList(id = 2, slug = "dua"))

        val viewModel = ReadingListsViewModel(fake)
        viewModel.load()
        val list = viewModel.state.value.items.first()

        viewModel.toggleFollow(list)
        assertTrue(viewModel.state.value.items.first().isFollowing)
        assertEquals(listOf("dua"), fake.followListCalls)

        viewModel.toggleFollow(viewModel.state.value.items.first())
        assertFalse(viewModel.state.value.items.first().isFollowing)
        assertEquals(listOf("dua", "dua"), fake.followListCalls)
    }

    @Test
    fun `copy calls repository and switches to mine`() {
        val viewModel = ReadingListsViewModel(fake)
        viewModel.copy(FakeSocialDataSource.sampleList(id = 3, slug = "tiga"))

        assertEquals(listOf("tiga"), fake.copyListCalls)
        assertEquals(ListsTab.MINE, viewModel.state.value.tab)
        assertEquals("Daftar disalin ke akun Anda", viewModel.state.value.message)
    }
}
