package com.pinjaminperpus.mobile_android.ui.viewmodel

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Rule
import org.junit.Test

class SocialListViewModelTest {

    @get:Rule
    val mainDispatcherRule = MainDispatcherRule()

    private val fake = FakeSocialDataSource()

    /** T-AVM-03: pagination menambahkan halaman berikutnya tanpa duplikat. */
    @Test
    fun `load more appends next page and dedupes users`() {
        fake.followingPages = mutableMapOf(
            1 to listOf(
                FakeSocialDataSource.user(1, "satu"),
                FakeSocialDataSource.user(2, "dua")
            ),
            2 to listOf(
                FakeSocialDataSource.user(2, "dua"),
                FakeSocialDataSource.user(3, "tiga")
            )
        )
        fake.lastPage = 2

        val viewModel = SocialListViewModel(fake, SocialListKind.FOLLOWING, "ndoggorakarik")
        viewModel.load()
        viewModel.loadMore()

        val state = viewModel.state.value
        assertEquals(listOf(1, 2, 3), state.items.map { it.userId })
        assertEquals(2, state.page)
        assertFalse(state.loadingMore)
    }

    /** T-AVM-03: halaman terakhir tidak memicu permintaan tambahan. */
    @Test
    fun `load more is ignored when last page reached`() {
        fake.followingPages = mutableMapOf(
            1 to listOf(FakeSocialDataSource.user(1, "satu"))
        )
        fake.lastPage = 1

        val viewModel = SocialListViewModel(fake, SocialListKind.FOLLOWING, "ndoggorakarik")
        viewModel.load()
        viewModel.loadMore()

        assertEquals(1, viewModel.state.value.items.size)
        assertEquals(1, viewModel.state.value.page)
    }

    @Test
    fun `toggle follow delegates to repository`() {
        fake.followingPages = mutableMapOf(
            1 to listOf(FakeSocialDataSource.user(5, "lima", following = false))
        )
        fake.lastPage = 1

        val viewModel = SocialListViewModel(fake, SocialListKind.FOLLOWING, "ndoggorakarik")
        viewModel.load()
        viewModel.toggleFollow(viewModel.state.value.items.first())

        assertEquals(listOf("lima"), fake.followCalls)
        assertEquals("Mengikuti pengguna", viewModel.state.value.message)
    }

    @Test
    fun `remove follower drops row and reports message`() {
        fake.followingPages = mutableMapOf(
            1 to listOf(FakeSocialDataSource.user(7, "tujuh"))
        )

        val viewModel = SocialListViewModel(fake, SocialListKind.FOLLOWERS, "ndoggorakarik")
        viewModel.load()
        viewModel.removeFollower(viewModel.state.value.items.first())

        assertEquals(0, viewModel.state.value.items.size)
        assertEquals("Pengikut dihapus", viewModel.state.value.message)
    }
}
