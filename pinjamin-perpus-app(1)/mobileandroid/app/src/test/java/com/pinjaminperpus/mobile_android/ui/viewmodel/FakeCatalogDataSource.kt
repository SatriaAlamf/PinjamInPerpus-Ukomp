package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import com.pinjaminperpus.mobile_android.data.repository.CatalogSearchDataSource

class FakeCatalogDataSource : CatalogSearchDataSource {

    var results: List<BookResponse> = emptyList()
    var lastPage: Int = 1
    var queries: MutableList<String> = mutableListOf()

    override suspend fun searchBooks(
        query: String,
        page: Int
    ): Result<Pair<List<BookResponse>, PaginationInfo?>> {
        queries += query
        return Result.success(results to PaginationInfo(currentPage = page, lastPage = lastPage))
    }

    companion object {
        fun book(id: Int, title: String = "Buku $id") = BookResponse(
            id = id,
            title = title,
            author = "Penulis $id"
        )
    }
}
