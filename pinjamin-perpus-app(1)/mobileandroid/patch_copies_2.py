import io

base = 'app/src/main/java/com/pinjaminperpus/mobile_android/'


def load(path):
    return io.open(base + path, encoding='utf-8').read()


def save(path, s):
    io.open(base + path, 'w', encoding='utf-8', newline='').write(s)
    print('patched', path)


# ================= QRScannerScreen.kt =================
p = 'ui/screens/scanner/QRScannerScreen.kt'
s = load(p)

s = s.replace('''enum class ScanMode {
    LOGIN,
    BORROW,
    RETURN,
    EXTEND
}''', '''enum class ScanMode {
    CHECK_BOOK,
    REQUEST_BORROW,
    REQUEST_RETURN,
    REQUEST_EXTENSION
}''')

# rename usages
s = s.replace('ScanMode.BORROW', 'ScanMode.REQUEST_BORROW')
s = s.replace('ScanMode.RETURN', 'ScanMode.REQUEST_RETURN')
s = s.replace('ScanMode.EXTEND', 'ScanMode.REQUEST_EXTENSION')

# default param
s = s.replace('mode: ScanMode = ScanMode.REQUEST_BORROW,', 'mode: ScanMode = ScanMode.CHECK_BOOK,')

# title when-block
s = s.replace('''                        text = when (mode) {
                            ScanMode.LOGIN -> "Login QR Code"
                            ScanMode.REQUEST_BORROW -> "Scan Peminjaman"
                            ScanMode.REQUEST_RETURN -> "Scan Pengembalian"
                            ScanMode.REQUEST_EXTENSION -> "Scan Perpanjangan"
                        },''', '''                        text = when (mode) {
                            ScanMode.CHECK_BOOK -> "Cek Buku"
                            ScanMode.REQUEST_BORROW -> "Ajukan Pinjam"
                            ScanMode.REQUEST_RETURN -> "Ajukan Kembali"
                            ScanMode.REQUEST_EXTENSION -> "Ajukan Perpanjangan"
                        },''')

# mode toggle visibility
s = s.replace('''            // Mode Toggle (only for BORROW/RETURN/EXTEND modes, not LOGIN)
            if (mode != ScanMode.LOGIN) {''', '''            // Mode Toggle (4 mode anggota)
            if (true) {''')

# instructions
s = s.replace('''                        text = when (mode) {
                            ScanMode.LOGIN -> "Arahkan kamera ke QR Code member"
                            ScanMode.REQUEST_BORROW -> "Arahkan kamera ke QR Code buku"
                            ScanMode.REQUEST_RETURN -> "Arahkan kamera ke QR Code buku"
                            ScanMode.REQUEST_EXTENSION -> "Arahkan kamera ke QR Code buku"
                        },''', '''                        text = "Arahkan kamera ke QR Code eksemplar atau buku",''')

# ScanResultState.BookFound extension
s = s.replace('''    data class BookFound(
        val book: BookDetailResponse,
        val qrData: String
    ) : ScanResultState()''', '''    data class BookFound(
        val book: BookDetailResponse,
        val qrData: String,
        val copyCode: String? = null,
        val loanable: Boolean = true,
        val reasonText: String? = null
    ) : ScanResultState()''')

# overlay call for BookFound
s = s.replace('''                        BookFoundContent(
                            book = result.book,
                            mode = mode,
                            onConfirm = onConfirm,
                            onCancel = onDismiss
                        )''', '''                        BookFoundContent(
                            book = result.book,
                            mode = mode,
                            copyCode = result.copyCode,
                            loanable = result.loanable,
                            reasonText = result.reasonText,
                            onConfirm = onConfirm,
                            onCancel = onDismiss
                        )''')

# SuccessContent login reference
s = s.replace('showHistoryButton = mode != ScanMode.LOGIN,', 'showHistoryButton = true,')

# BookFoundContent signature
s = s.replace('''private fun BookFoundContent(
    book: BookDetailResponse,
    mode: ScanMode,
    onConfirm: () -> Unit,
    onCancel: () -> Unit
) {''', '''private fun BookFoundContent(
    book: BookDetailResponse,
    mode: ScanMode,
    copyCode: String? = null,
    loanable: Boolean = true,
    reasonText: String? = null,
    onConfirm: () -> Unit,
    onCancel: () -> Unit
) {''')

# availability badge uses copies data
s = s.replace('''            val isAvailable = (book.availableStock ?: 0) > 0
            Surface(
                shape = RoundedCornerShape(50),
                color = if (isAvailable) Success.copy(alpha = 0.1f) else Error.copy(alpha = 0.1f)
            ) {
                Text(
                    text = if (isAvailable) "Tersedia (${book.availableStock})" else "Tidak Tersedia",''', '''            val isAvailable = loanable && (book.availableStock ?: 0) > 0
            Surface(
                shape = RoundedCornerShape(50),
                color = if (isAvailable) Success.copy(alpha = 0.1f) else Error.copy(alpha = 0.1f)
            ) {
                Text(
                    text = when {
                        !loanable && !reasonText.isNullOrEmpty() -> reasonText
                        isAvailable -> "Bisa dipinjam (${book.availableStock} tersedia)"
                        else -> "Tidak Tersedia"
                    },''')

# show copy code + title-level note under ISBN
s = s.replace('''            if (!book.isbn.isNullOrEmpty()) {
                Text(
                    text = "ISBN: ${book.isbn}",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }''', '''            if (!book.isbn.isNullOrEmpty()) {
                Text(
                    text = "ISBN: ${book.isbn}",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
            if (!copyCode.isNullOrEmpty()) {
                Text(
                    text = "Eksemplar: $copyCode",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            } else {
                Text(
                    text = "Kode judul terdeteksi. Buka detail buku untuk memilih eksemplar.",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }''')

# action labels
s = s.replace('''                            ScanMode.REQUEST_BORROW -> "Ajukan Peminjaman"
                            ScanMode.REQUEST_RETURN -> "Ajukan Pengembalian"
                            ScanMode.REQUEST_EXTENSION -> "Ajukan Perpanjangan"
                            else -> "Ajukan"''', '''                            ScanMode.CHECK_BOOK -> "Cek Kelayakan"
                            ScanMode.REQUEST_BORROW -> "Ajukan Peminjaman"
                            ScanMode.REQUEST_RETURN -> "Ajukan Pengembalian"
                            ScanMode.REQUEST_EXTENSION -> "Ajukan Perpanjangan"
                            else -> "Ajukan"''')

# confirm button: hide for CHECK_BOOK, disable when not loanable
s = s.replace('''    // Action Button
    Button(
        onClick = onConfirm,
        modifier = Modifier
            .fillMaxWidth()
            .height(52.dp),
        shape = RoundedCornerShape(12.dp),
        colors = ButtonDefaults.buttonColors(containerColor = Primary)
    ) {
        Icon(
            imageVector = when (mode) {
                ScanMode.REQUEST_BORROW -> Icons.Default.LibraryAdd
                ScanMode.REQUEST_RETURN -> Icons.Default.AssignmentReturn
                ScanMode.REQUEST_EXTENSION -> Icons.Default.Update
                else -> Icons.Default.LibraryAdd
            },''', '''    // Action Button (hanya mode yang mengubah permintaan)
    if (mode != ScanMode.CHECK_BOOK) Button(
        onClick = onConfirm,
        enabled = loanable,
        modifier = Modifier
            .fillMaxWidth()
            .height(52.dp),
        shape = RoundedCornerShape(12.dp),
        colors = ButtonDefaults.buttonColors(containerColor = Primary)
    ) {
        Icon(
            imageVector = when (mode) {
                ScanMode.REQUEST_BORROW -> Icons.Default.LibraryAdd
                ScanMode.REQUEST_RETURN -> Icons.Default.AssignmentReturn
                ScanMode.REQUEST_EXTENSION -> Icons.Default.Update
                else -> Icons.Default.LibraryAdd
            },''')

s = s.replace('''            text = when (mode) {
                ScanMode.REQUEST_BORROW -> "Pinjam Buku Ini"
                ScanMode.REQUEST_RETURN -> "Kembalikan Buku Ini"
                ScanMode.REQUEST_EXTENSION -> "Perpanjang Pinjaman"
                else -> "Pinjam Buku Ini"
            },''', '''            text = when (mode) {
                ScanMode.REQUEST_BORROW -> "Ajukan Pinjam Eksemplar Ini"
                ScanMode.REQUEST_RETURN -> "Ajukan Pengembalian"
                ScanMode.REQUEST_EXTENSION -> "Ajukan Perpanjangan"
                else -> "Ajukan Pinjam Eksemplar Ini"
            },''')

# ModeToggle modes
s = s.replace('''            val modes = listOf(
                ScanMode.REQUEST_BORROW to "Pinjam",
                ScanMode.REQUEST_RETURN to "Kembali",
                ScanMode.REQUEST_EXTENSION to "Perpanjang"
            )''', '''            val modes = listOf(
                ScanMode.CHECK_BOOK to "Cek",
                ScanMode.REQUEST_BORROW to "Pinjam",
                ScanMode.REQUEST_RETURN to "Kembali",
                ScanMode.REQUEST_EXTENSION to "Perpanjang"
            )''')

assert 'ScanMode.LOGIN' not in s, 'LOGIN still referenced in screen'
save(p, s)

# ================= Navigation.kt =================
p = 'ui/navigation/Navigation.kt'
s = load(p)
s = s.replace('fun createRoute(mode: ScanMode = ScanMode.BORROW) = "qr_scanner?mode=${mode.name}"',
              'fun createRoute(mode: ScanMode = ScanMode.CHECK_BOOK) = "qr_scanner?mode=${mode.name}"')
s = s.replace('''                    onQrLoginClick = {
                        navController.navigate(Screen.QRScanner.createRoute(ScanMode.LOGIN))
                    }''', '''                    onQrLoginClick = { /* QR login dihapus (A-01) */ }''')
s = s.replace('navController.navigate(Screen.QRScanner.createRoute(ScanMode.RETURN))',
              'navController.navigate(Screen.QRScanner.createRoute(ScanMode.REQUEST_RETURN))')
s = s.replace('''                        defaultValue = ScanMode.BORROW.name''', '''                        defaultValue = ScanMode.CHECK_BOOK.name''')
s = s.replace('''                val modeString = backStackEntry.arguments?.getString("mode") ?: ScanMode.BORROW.name
                var mode by remember { mutableStateOf(ScanMode.valueOf(modeString)) }''',
              '''                val modeString = backStackEntry.arguments?.getString("mode") ?: ScanMode.CHECK_BOOK.name
                // AND-NAV01: versi lama bisa mengirim ?mode=LOGIN / EXTEND → fallback tanpa crash
                var mode by remember {
                    mutableStateOf(runCatching { ScanMode.valueOf(modeString) }.getOrDefault(ScanMode.CHECK_BOOK))
                }''')
s = s.replace('''                val loginSuccess by qrScannerViewModel.loginSuccess.collectAsState()

                // Handle login success - navigate to home
                LaunchedEffect(loginSuccess) {
                    if (loginSuccess) {
                        qrScannerViewModel.clearLoginSuccess()
                        navController.navigate(Screen.Home.route) {
                            popUpTo(0) { inclusive = true }
                        }
                    }
                }

''', '')
save(p, s)

# ================= QrScannerViewModel.kt =================
p = 'ui/viewmodel/QrScannerViewModel.kt'
s = load(p)

s = s.replace('''import com.pinjaminperpus.mobile_android.data.repository.BorrowingRepository''',
              '''import com.pinjaminperpus.mobile_android.data.repository.BorrowingRepository
import com.pinjaminperpus.mobile_android.data.repository.CopyRepository''')

s = s.replace('''    private val borrowingRepository = BorrowingRepository(apiService)''',
              '''    private val borrowingRepository = BorrowingRepository(apiService)
    private val copyRepository = CopyRepository(apiService)''')

s = s.replace('''    private var pendingBookDetail: BookDetailResponse? = null
    private var pendingBorrowing: BorrowingResponse? = null
    private var pendingLoginEmail: String? = null
    private var pendingLoginPassword: String? = null
    private var currentMode: ScanMode = ScanMode.BORROW''',
              '''    private var pendingBookDetail: BookDetailResponse? = null
    private var pendingBorrowing: BorrowingResponse? = null
    private var pendingCopyCode: String? = null
    private var currentMode: ScanMode = ScanMode.CHECK_BOOK''')

s = s.replace('''                when (mode) {
                    ScanMode.LOGIN -> handleLoginScan(jsonObject, qrData)
                    ScanMode.BORROW -> handleBorrowScan(jsonObject, qrData, type)
                    ScanMode.RETURN -> handleReturnScan(jsonObject, qrData, type)
                    ScanMode.EXTEND -> handleExtendScan(jsonObject, qrData, type)
                }''',
              '''                when (mode) {
                    ScanMode.CHECK_BOOK -> handleCheckBookScan(jsonObject, qrData, type)
                    ScanMode.REQUEST_BORROW -> handleBorrowScan(jsonObject, qrData, type)
                    ScanMode.REQUEST_RETURN -> handleReturnScan(jsonObject, qrData, type)
                    ScanMode.REQUEST_EXTENSION -> handleExtendScan(jsonObject, qrData, type)
                }''')

# remove login handler block
start = s.index('''    /**
     * Handle LOGIN mode: expect member QR with email+password
     */''')
end = s.index('''    /**
     * Handle BORROW mode: scan book QR''')
s = s[:start] + '''    /**
     * CHECK_BOOK: resolve kode → kelayakan + info buku (read-only).
     */
    private suspend fun handleCheckBookScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code eksemplar atau buku."
            )
            return
        }

        val eligibility = copyRepository.checkEligibility(qrData).getOrNull()

        if (eligibility?.copy?.copyCode != null) {
            val bookDetail = eligibility.book?.id?.let { bookRepository.getBookDetail(it).getOrNull() }
            pendingCopyCode = eligibility.copy.copyCode
            pendingBookDetail = bookDetail
            _scanResult.value = ScanResultState.BookFound(
                book = bookDetail ?: emptyBookDetail(eligibility),
                qrData = qrData,
                copyCode = eligibility.copy.copyCode,
                loanable = eligibility.loanable,
                reasonText = eligibility.reasonText
            )
            return
        }

        // Kode judul/ISBN lama: tetap dikenali, tanpa permintaan eksemplar (AND-Q03).
        val bookDetail = findBookFromQr(jsonObject, qrData) ?: return
        pendingCopyCode = null
        pendingBookDetail = bookDetail
        _scanResult.value = ScanResultState.BookFound(
            book = bookDetail,
            qrData = qrData,
            loanable = false,
            reasonText = "Kode judul terdeteksi. Pindai QR eksemplar untuk mengajukan pinjam."
        )
    }

    private fun emptyBookDetail(eligibility: com.pinjaminperpus.mobile_android.data.remote.response.CopyEligibilityResponse): BookDetailResponse {
        val book = com.pinjaminperpus.mobile_android.data.remote.response.BookResponse(
            id = eligibility.book?.id ?: 0,
            title = eligibility.book?.title,
            author = eligibility.book?.author,
            cover = eligibility.book?.cover
        )
        return BookDetailResponse(book = book)
    }

''' + s[end:]

s = s.replace('''    private suspend fun handleBorrowScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code buku."
            )
            return
        }

        val bookDetail = findBookFromQr(jsonObject, qrData)
        if (bookDetail != null) {
            pendingBookDetail = bookDetail
            _scanResult.value = ScanResultState.BookFound(
                book = bookDetail,
                qrData = qrData
            )
        }
    }''', '''    private suspend fun handleBorrowScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code eksemplar."
            )
            return
        }

        val eligibility = copyRepository.checkEligibility(qrData).getOrNull()

        if (eligibility?.copy?.copyCode == null) {
            _scanResult.value = ScanResultState.Error(
                title = "Butuh QR Eksemplar",
                message = "Untuk mengajukan pinjam, pindai QR pada label eksemplar. Kode judul hanya untuk melihat detail."
            )
            return
        }

        if (!eligibility.loanable) {
            _scanResult.value = ScanResultState.Error(
                title = "Tidak Bisa Dipinjam",
                message = eligibility.reasonText ?: "Eksemplar ini sedang tidak dapat dipinjam."
            )
            return
        }

        val bookDetail = eligibility.book?.id?.let { bookRepository.getBookDetail(it).getOrNull() }
        pendingCopyCode = eligibility.copy.copyCode
        pendingBookDetail = bookDetail
        _scanResult.value = ScanResultState.BookFound(
            book = bookDetail ?: emptyBookDetail(eligibility),
            qrData = qrData,
            copyCode = eligibility.copy.copyCode,
            loanable = true
        )
    }''')

# confirmAction: remove LOGIN branch, pass copy code
s = s.replace('''                when (currentMode) {
                    ScanMode.LOGIN -> {
                        val email = pendingLoginEmail
                        val password = pendingLoginPassword
                        if (email != null && password != null) {
                            val result = authRepository.login(email, password)
                            result.onSuccess {
                                _scanResult.value = ScanResultState.Success(
                                    title = "Login Berhasil!",
                                    message = "Selamat datang kembali"
                                )
                                _loginSuccess.value = true
                            }.onFailure { e ->
                                _scanResult.value = ScanResultState.Error(
                                    title = "Login Gagal",
                                    message = e.message ?: "Email atau password salah"
                                )
                            }
                        }
                    }
                    ScanMode.BORROW -> {
                        val book = pendingBookDetail
                        if (book != null) {
                            val result = borrowingRepository.requestBorrow(book.book.id)''',
              '''                when (currentMode) {
                    ScanMode.REQUEST_BORROW -> {
                        val book = pendingBookDetail
                        if (book != null) {
                            val result = borrowingRepository.requestBorrow(book.book.id, pendingCopyCode)''')

s = s.replace('''                    ScanMode.RETURN -> {''', '''                    ScanMode.REQUEST_RETURN -> {''')
s = s.replace('''                    ScanMode.EXTEND -> {''', '''                    ScanMode.REQUEST_EXTENSION -> {''')
s = s.replace('''                    ScanMode.BORROW -> {
                        val book = pendingBookDetail''', '''                    ScanMode.REQUEST_BORROW -> {
                        val book = pendingBookDetail''')

s = s.replace('''        pendingBookDetail = null
        pendingBorrowing = null
        pendingLoginEmail = null
        pendingLoginPassword = null''', '''        pendingBookDetail = null
        pendingBorrowing = null
        pendingCopyCode = null''')

assert 'ScanMode.LOGIN' not in s
assert 'pendingLoginEmail' not in s
save(p, s)

# ================= Detail Buku =================
p = 'ui/screens/detail/BookDetailScreen.kt'
s = load(p)
s = s.replace('''        BookInfoRow("Total Stok", "${book.stock}")
        BookInfoRow("Stok Tersedia", "${book.availableStock}")''',
              '''        BookInfoRow("Total Stok", "${book.stock}")
        BookInfoRow("Stok Tersedia", "${book.availableStock}")
        BookInfoRow("Eksemplar Terdaftar", "${book.copiesTotal}")
        BookInfoRow("Eksemplar Tersedia", "${book.copiesAvailable}")
        BookInfoRow("Eksemplar Dipelihara", "${book.copiesMaintenance}")''')
s = s.replace('''                        text = if (isAvailable) "Tersedia • ${currentBook.availableStock} Stok" else "Tidak Tersedia",''',
              '''                        text = if (isAvailable) {
                            val total = currentBook.copiesTotal
                            if (total > 0) "Tersedia • ${currentBook.availableStock} dari $total eksemplar" else "Tersedia • ${currentBook.availableStock} Stok"
                        } else "Tidak Tersedia",''')
save(p, s)

# ================= Riwayat =================
p = 'ui/screens/history/HistoryScreen.kt'
s = load(p)
old = '''                    Text(
                        text = borrowing.book?.author ?: "",
                        style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )'''
new = '''                    Text(
                        text = borrowing.book?.author ?: "",
                        style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )

                    if (!borrowing.copyCode.isNullOrEmpty()) {
                        Text(
                            text = "Eksemplar: ${borrowing.copyCode}",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }'''
assert s.count(old) >= 1
s = s.replace(old, new)
save(p, s)

print('android ui patched')
