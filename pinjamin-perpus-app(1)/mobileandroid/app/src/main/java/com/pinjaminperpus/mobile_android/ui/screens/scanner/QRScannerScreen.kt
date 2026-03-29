package com.pinjaminperpus.mobile_android.ui.screens.scanner

import androidx.compose.animation.core.*
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookDetailResponse
import com.pinjaminperpus.mobile_android.data.remote.response.BorrowingResponse
import com.pinjaminperpus.mobile_android.ui.components.BookCoverImage
import com.pinjaminperpus.mobile_android.ui.components.CameraQrScanner
import com.pinjaminperpus.mobile_android.ui.theme.*

enum class ScanMode {
    LOGIN,
    BORROW,
    RETURN,
    EXTEND
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun QRScannerScreen(
    mode: ScanMode = ScanMode.BORROW,
    onBackClick: () -> Unit,
    onModeChange: (ScanMode) -> Unit,
    onOpenHistory: () -> Unit = {},
    onQrScanned: (String) -> Unit = {},
    // State from ViewModel
    isProcessing: Boolean = false,
    scanResult: ScanResultState? = null,
    onConfirmAction: () -> Unit = {},
    onDismissResult: () -> Unit = {},
    onResetScanner: () -> Unit = {}
) {
    var isFlashlightOn by remember { mutableStateOf(false) }
    var hasScannedOnce by remember { mutableStateOf(false) }

    // Reset scan state when mode changes or result is cleared
    LaunchedEffect(mode, scanResult) {
        if (scanResult == null) {
            hasScannedOnce = false
        }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = {
                    Text(
                        text = when (mode) {
                            ScanMode.LOGIN -> "Login QR Code"
                            ScanMode.BORROW -> "Scan Peminjaman"
                            ScanMode.RETURN -> "Scan Pengembalian"
                            ScanMode.EXTEND -> "Scan Perpanjangan"
                        },
                        style = MaterialTheme.typography.titleLarge,
                        fontWeight = FontWeight.Bold,
                        color = Color.White
                    )
                },
                navigationIcon = {
                    IconButton(onClick = onBackClick) {
                        Icon(
                            imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                            contentDescription = "Back",
                            tint = Color.White
                        )
                    }
                },
                actions = {
                    // Flashlight toggle
                    IconButton(onClick = { isFlashlightOn = !isFlashlightOn }) {
                        Icon(
                            imageVector = if (isFlashlightOn) Icons.Default.FlashOn else Icons.Default.FlashOff,
                            contentDescription = if (isFlashlightOn) "Matikan Flash" else "Nyalakan Flash",
                            tint = if (isFlashlightOn) Color.Yellow else Color.White
                        )
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = Color.Transparent
                )
            )
        },
        containerColor = Color.Black
    ) { padding ->
        Box(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
        ) {
            // Real Camera Preview with QR scanning
            if (!hasScannedOnce && scanResult == null) {
                CameraQrScanner(
                    onQrCodeScanned = { qrValue ->
                        hasScannedOnce = true
                        onQrScanned(qrValue)
                    },
                    isFlashlightOn = isFlashlightOn
                )
            } else {
                // Dark background when scanner paused
                Box(
                    modifier = Modifier
                        .fillMaxSize()
                        .background(
                            Brush.verticalGradient(
                                colors = listOf(
                                    Color(0xFF1a1a1a),
                                    Color(0xFF2d2d2d),
                                    Color(0xFF1a1a1a)
                                )
                            )
                        )
                )
            }

            // Scan Frame Overlay
            if (!hasScannedOnce && scanResult == null) {
                ScanFrame(modifier = Modifier.align(Alignment.Center))
            }

            // Mode Toggle (only for BORROW/RETURN/EXTEND modes, not LOGIN)
            if (mode != ScanMode.LOGIN) {
                ModeToggle(
                    mode = mode,
                    onModeChange = { newMode ->
                        hasScannedOnce = false
                        onResetScanner()
                        onModeChange(newMode)
                    },
                    modifier = Modifier
                        .align(Alignment.TopCenter)
                        .padding(top = 16.dp)
                )
            }

            // Instructions at bottom
            if (!hasScannedOnce && scanResult == null) {
                Column(
                    modifier = Modifier
                        .align(Alignment.BottomCenter)
                        .padding(bottom = 32.dp),
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Icon(
                        imageVector = Icons.Default.QrCodeScanner,
                        contentDescription = null,
                        modifier = Modifier.size(32.dp),
                        tint = Color.White.copy(alpha = 0.8f)
                    )

                    Spacer(modifier = Modifier.height(12.dp))

                    Text(
                        text = when (mode) {
                            ScanMode.LOGIN -> "Arahkan kamera ke QR Code member"
                            ScanMode.BORROW -> "Arahkan kamera ke QR Code buku"
                            ScanMode.RETURN -> "Arahkan kamera ke QR Code buku"
                            ScanMode.EXTEND -> "Arahkan kamera ke QR Code buku"
                        },
                        style = MaterialTheme.typography.bodyMedium,
                        color = Color.White.copy(alpha = 0.8f),
                        textAlign = TextAlign.Center
                    )

                    Spacer(modifier = Modifier.height(4.dp))

                    Text(
                        text = "Posisikan QR Code di dalam bingkai",
                        style = MaterialTheme.typography.bodySmall,
                        color = Color.White.copy(alpha = 0.5f),
                        textAlign = TextAlign.Center
                    )
                }
            }

            // Processing indicator
            if (isProcessing) {
                Box(
                    modifier = Modifier
                        .fillMaxSize()
                        .background(Color.Black.copy(alpha = 0.7f)),
                    contentAlignment = Alignment.Center
                ) {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.spacedBy(16.dp)
                    ) {
                        CircularProgressIndicator(
                            color = Primary,
                            modifier = Modifier.size(48.dp)
                        )
                        Text(
                            text = "Memproses...",
                            style = MaterialTheme.typography.bodyLarge,
                            color = Color.White
                        )
                    }
                }
            }

            // Scan result overlay
            if (scanResult != null && !isProcessing) {
                ScanResultOverlay(
                    result = scanResult,
                    mode = mode,
                    onConfirm = onConfirmAction,
                    onOpenHistory = onOpenHistory,
                    onDismiss = {
                        hasScannedOnce = false
                        onDismissResult()
                    },
                    onScanAgain = {
                        hasScannedOnce = false
                        onResetScanner()
                    }
                )
            }
        }
    }
}

// ============== Scan Result State ==============

sealed class ScanResultState {
    data class BookFound(
        val book: BookDetailResponse,
        val qrData: String
    ) : ScanResultState()

    data class BorrowingFound(
        val borrowing: BorrowingResponse,
        val book: BookDetailResponse
    ) : ScanResultState()

    data class LoginData(
        val email: String,
        val password: String
    ) : ScanResultState()

    data class Success(
        val title: String,
        val message: String
    ) : ScanResultState()

    data class Error(
        val title: String,
        val message: String
    ) : ScanResultState()
}

// ============== Scan Result Overlay ==============

@Composable
private fun ScanResultOverlay(
    result: ScanResultState,
    mode: ScanMode,
    onConfirm: () -> Unit,
    onOpenHistory: () -> Unit,
    onDismiss: () -> Unit,
    onScanAgain: () -> Unit
) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.6f)),
        contentAlignment = Alignment.BottomCenter
    ) {
        Surface(
            modifier = Modifier.fillMaxWidth(),
            shape = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp),
            color = MaterialTheme.colorScheme.surface
        ) {
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(24.dp),
                verticalArrangement = Arrangement.spacedBy(16.dp)
            ) {
                when (result) {
                    is ScanResultState.BookFound -> {
                        BookFoundContent(
                            book = result.book,
                            mode = mode,
                            onConfirm = onConfirm,
                            onCancel = onDismiss
                        )
                    }
                    is ScanResultState.BorrowingFound -> {
                        BorrowingFoundContent(
                            borrowing = result.borrowing,
                            book = result.book,
                            mode = mode,
                            onConfirm = onConfirm,
                            onCancel = onDismiss
                        )
                    }
                    is ScanResultState.LoginData -> {
                        LoginDataContent(
                            email = result.email,
                            onConfirm = onConfirm,
                            onCancel = onDismiss
                        )
                    }
                    is ScanResultState.Success -> {
                        SuccessContent(
                            title = result.title,
                            message = result.message,
                            showHistoryButton = mode != ScanMode.LOGIN,
                            onOpenHistory = onOpenHistory,
                            onDone = onDismiss
                        )
                    }
                    is ScanResultState.Error -> {
                        ErrorContent(
                            title = result.title,
                            message = result.message,
                            onScanAgain = onScanAgain,
                            onCancel = onDismiss
                        )
                    }
                }
            }
        }
    }
}

// ============== Content Components ==============

@Composable
private fun BookFoundContent(
    book: BookDetailResponse,
    mode: ScanMode,
    onConfirm: () -> Unit,
    onCancel: () -> Unit
) {
    val storageBaseUrl = ApiConfig.getStorageBaseUrl()

    // Header
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        Icon(
            imageVector = Icons.Default.CheckCircle,
            contentDescription = null,
            tint = Success,
            modifier = Modifier.size(24.dp)
        )
        Text(
            text = "Buku Terdeteksi",
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold
        )
    }

    // Book Info
    Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
        BookCoverImage(
            coverUrl = book.book.getCoverUrl(storageBaseUrl),
            bookTitle = book.title ?: "",
            modifier = Modifier
                .width(88.dp)
                .aspectRatio(2f / 3f),
            cornerRadius = 10.dp
        )

        Column(
            modifier = Modifier.weight(1f),
            verticalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            Text(
                text = book.title ?: "Unknown",
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.Bold,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis
            )
            Text(
                text = book.author ?: "",
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
            if (!book.isbn.isNullOrEmpty()) {
                Text(
                    text = "ISBN: ${book.isbn}",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }

            Spacer(modifier = Modifier.height(4.dp))

            val isAvailable = (book.availableStock ?: 0) > 0
            Surface(
                shape = RoundedCornerShape(50),
                color = if (isAvailable) Success.copy(alpha = 0.1f) else Error.copy(alpha = 0.1f)
            ) {
                Text(
                    text = if (isAvailable) "Tersedia (${book.availableStock})" else "Tidak Tersedia",
                    modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp),
                    style = MaterialTheme.typography.labelSmall,
                    fontWeight = FontWeight.Bold,
                    color = if (isAvailable) Success else Error
                )
            }

            Surface(
                shape = RoundedCornerShape(50),
                color = Primary.copy(alpha = 0.08f)
            ) {
                Text(
                    text = "Aksi: ${
                        when (mode) {
                            ScanMode.BORROW -> "Ajukan Peminjaman"
                            ScanMode.RETURN -> "Ajukan Pengembalian"
                            ScanMode.EXTEND -> "Ajukan Perpanjangan"
                            else -> "Ajukan"
                        }
                    }",
                    modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp),
                    style = MaterialTheme.typography.labelSmall,
                    fontWeight = FontWeight.SemiBold,
                    color = Primary
                )
            }
        }
    }

    // Action Button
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
                ScanMode.BORROW -> Icons.Default.LibraryAdd
                ScanMode.RETURN -> Icons.Default.AssignmentReturn
                ScanMode.EXTEND -> Icons.Default.Update
                else -> Icons.Default.LibraryAdd
            },
            contentDescription = null,
            modifier = Modifier.size(20.dp)
        )
        Spacer(modifier = Modifier.width(8.dp))
        Text(
            text = when (mode) {
                ScanMode.BORROW -> "Pinjam Buku Ini"
                ScanMode.RETURN -> "Kembalikan Buku Ini"
                ScanMode.EXTEND -> "Perpanjang Pinjaman"
                else -> "Pinjam Buku Ini"
            },
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold
        )
    }

    OutlinedButton(
        onClick = onCancel,
        modifier = Modifier
            .fillMaxWidth()
            .height(52.dp),
        shape = RoundedCornerShape(12.dp)
    ) {
        Text(
            text = "Batal",
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold
        )
    }

    Spacer(modifier = Modifier.height(8.dp))
}

@Composable
private fun BorrowingFoundContent(
    borrowing: BorrowingResponse,
    book: BookDetailResponse,
    mode: ScanMode,
    onConfirm: () -> Unit,
    onCancel: () -> Unit
) {
    val storageBaseUrl = ApiConfig.getStorageBaseUrl()

    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        Icon(
            imageVector = Icons.Default.CheckCircle,
            contentDescription = null,
            tint = Success,
            modifier = Modifier.size(24.dp)
        )
        Text(
            text = if (mode == ScanMode.RETURN) "Peminjaman Ditemukan" else "Perpanjangan",
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold
        )
    }

    // Book info
    Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
        BookCoverImage(
            coverUrl = borrowing.getBookCoverUrl(storageBaseUrl)
                ?: book.book.getCoverUrl(storageBaseUrl),
            bookTitle = book.title ?: borrowing.book?.title ?: "",
            modifier = Modifier
                .width(88.dp)
                .aspectRatio(2f / 3f),
            cornerRadius = 10.dp
        )

        Column(
            modifier = Modifier.weight(1f),
            verticalArrangement = Arrangement.spacedBy(6.dp)
        ) {
            Text(
                text = book.title ?: borrowing.book?.title ?: "Unknown",
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.Bold,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis
            )
            Text(
                text = "Status: ${borrowing.getStatusText()}",
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
            Text(
                text = "Tanggal Pinjam: ${borrowing.getFormattedBorrowDate()}",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
            Text(
                text = "Jatuh Tempo: ${borrowing.getFormattedDueDate()}",
                style = MaterialTheme.typography.bodySmall,
                color = if (borrowing.isOverdue) Error else MaterialTheme.colorScheme.onSurfaceVariant
            )
            if (borrowing.isOverdue && borrowing.calculatedFine > 0) {
                Text(
                    text = "Denda: Rp ${String.format("%,d", borrowing.calculatedFine)}",
                    style = MaterialTheme.typography.bodySmall,
                    fontWeight = FontWeight.Bold,
                    color = Error
                )
            }
        }
    }

    Button(
        onClick = onConfirm,
        modifier = Modifier
            .fillMaxWidth()
            .height(52.dp),
        shape = RoundedCornerShape(12.dp),
        colors = ButtonDefaults.buttonColors(containerColor = Primary)
    ) {
        Icon(
            imageVector = if (mode == ScanMode.RETURN) Icons.Default.AssignmentReturn else Icons.Default.Update,
            contentDescription = null,
            modifier = Modifier.size(20.dp)
        )
        Spacer(modifier = Modifier.width(8.dp))
        Text(
            text = if (mode == ScanMode.RETURN) "Ajukan Pengembalian" else "Ajukan Perpanjangan",
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold
        )
    }

    OutlinedButton(
        onClick = onCancel,
        modifier = Modifier
            .fillMaxWidth()
            .height(52.dp),
        shape = RoundedCornerShape(12.dp)
    ) {
        Text("Batal", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
    }

    Spacer(modifier = Modifier.height(8.dp))
}

@Composable
private fun LoginDataContent(
    email: String,
    onConfirm: () -> Unit,
    onCancel: () -> Unit
) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        Icon(
            imageVector = Icons.Default.QrCode2,
            contentDescription = null,
            tint = Primary,
            modifier = Modifier.size(24.dp)
        )
        Text(
            text = "QR Code Member Terdeteksi",
            style = MaterialTheme.typography.titleMedium,
            fontWeight = FontWeight.Bold
        )
    }

    Surface(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(12.dp),
        color = Primary.copy(alpha = 0.08f)
    ) {
        Column(
            modifier = Modifier.padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Icon(
                    imageVector = Icons.Default.Email,
                    contentDescription = null,
                    tint = Primary,
                    modifier = Modifier.size(20.dp)
                )
                Text(
                    text = email,
                    style = MaterialTheme.typography.bodyLarge,
                    fontWeight = FontWeight.SemiBold
                )
            }
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Icon(
                    imageVector = Icons.Default.Lock,
                    contentDescription = null,
                    tint = Primary,
                    modifier = Modifier.size(20.dp)
                )
                Text(
                    text = "••••••••",
                    style = MaterialTheme.typography.bodyLarge,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }
    }

    Button(
        onClick = onConfirm,
        modifier = Modifier
            .fillMaxWidth()
            .height(52.dp),
        shape = RoundedCornerShape(12.dp),
        colors = ButtonDefaults.buttonColors(containerColor = Primary)
    ) {
        Icon(Icons.Default.Login, contentDescription = null, modifier = Modifier.size(20.dp))
        Spacer(modifier = Modifier.width(8.dp))
        Text("Login Sekarang", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
    }

    OutlinedButton(
        onClick = onCancel,
        modifier = Modifier
            .fillMaxWidth()
            .height(52.dp),
        shape = RoundedCornerShape(12.dp)
    ) {
        Text("Batal", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
    }

    Spacer(modifier = Modifier.height(8.dp))
}

@Composable
private fun SuccessContent(
    title: String,
    message: String,
    showHistoryButton: Boolean,
    onOpenHistory: () -> Unit,
    onDone: () -> Unit
) {
    Column(
        modifier = Modifier.fillMaxWidth(),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Box(
            modifier = Modifier
                .size(64.dp)
                .background(Success.copy(alpha = 0.1f), CircleShape),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Default.CheckCircle,
                contentDescription = null,
                tint = Success,
                modifier = Modifier.size(40.dp)
            )
        }

        Text(
            text = title,
            style = MaterialTheme.typography.titleLarge,
            fontWeight = FontWeight.Bold,
            textAlign = TextAlign.Center
        )

        Text(
            text = message,
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            textAlign = TextAlign.Center
        )

        Spacer(modifier = Modifier.height(8.dp))

        Button(
            onClick = onDone,
            modifier = Modifier
                .fillMaxWidth()
                .height(52.dp),
            shape = RoundedCornerShape(12.dp),
            colors = ButtonDefaults.buttonColors(containerColor = Primary)
        ) {
            Text("Selesai", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
        }

        if (showHistoryButton) {
            OutlinedButton(
                onClick = onOpenHistory,
                modifier = Modifier
                    .fillMaxWidth()
                    .height(52.dp),
                shape = RoundedCornerShape(12.dp)
            ) {
                Icon(Icons.Default.History, contentDescription = null, modifier = Modifier.size(20.dp))
                Spacer(modifier = Modifier.width(8.dp))
                Text(
                    text = "Lihat di Riwayat",
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.Bold
                )
            }
        }

        Spacer(modifier = Modifier.height(8.dp))
    }
}

@Composable
private fun ErrorContent(
    title: String,
    message: String,
    onScanAgain: () -> Unit,
    onCancel: () -> Unit
) {
    Column(
        modifier = Modifier.fillMaxWidth(),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Box(
            modifier = Modifier
                .size(64.dp)
                .background(Error.copy(alpha = 0.1f), CircleShape),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Default.ErrorOutline,
                contentDescription = null,
                tint = Error,
                modifier = Modifier.size(40.dp)
            )
        }

        Text(
            text = title,
            style = MaterialTheme.typography.titleLarge,
            fontWeight = FontWeight.Bold,
            textAlign = TextAlign.Center
        )

        Text(
            text = message,
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            textAlign = TextAlign.Center
        )

        Spacer(modifier = Modifier.height(8.dp))

        Button(
            onClick = onScanAgain,
            modifier = Modifier
                .fillMaxWidth()
                .height(52.dp),
            shape = RoundedCornerShape(12.dp),
            colors = ButtonDefaults.buttonColors(containerColor = Primary)
        ) {
            Icon(Icons.Default.QrCodeScanner, contentDescription = null, modifier = Modifier.size(20.dp))
            Spacer(modifier = Modifier.width(8.dp))
            Text("Scan Ulang", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
        }

        OutlinedButton(
            onClick = onCancel,
            modifier = Modifier
                .fillMaxWidth()
                .height(52.dp),
            shape = RoundedCornerShape(12.dp)
        ) {
            Text("Kembali", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
        }

        Spacer(modifier = Modifier.height(8.dp))
    }
}

// ============== Scan Frame ==============

@Composable
private fun ScanFrame(modifier: Modifier = Modifier) {
    val infiniteTransition = rememberInfiniteTransition(label = "scan")
    val scanLineOffset by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(2000, easing = LinearEasing),
            repeatMode = RepeatMode.Restart
        ),
        label = "scanLine"
    )

    Box(modifier = modifier.size(280.dp)) {
        val cornerSize = 40.dp
        val cornerWidth = 4.dp
        val cornerColor = Primary

        // Top-left corner
        Box(modifier = Modifier.align(Alignment.TopStart).size(cornerSize)) {
            Box(modifier = Modifier.fillMaxWidth().height(cornerWidth).background(cornerColor))
            Box(modifier = Modifier.fillMaxHeight().width(cornerWidth).background(cornerColor))
        }

        // Top-right corner
        Box(modifier = Modifier.align(Alignment.TopEnd).size(cornerSize)) {
            Box(modifier = Modifier.fillMaxWidth().height(cornerWidth).background(cornerColor))
            Box(
                modifier = Modifier.align(Alignment.TopEnd).fillMaxHeight().width(cornerWidth)
                    .background(cornerColor)
            )
        }

        // Bottom-left corner
        Box(modifier = Modifier.align(Alignment.BottomStart).size(cornerSize)) {
            Box(
                modifier = Modifier.align(Alignment.BottomStart).fillMaxWidth()
                    .height(cornerWidth).background(cornerColor)
            )
            Box(modifier = Modifier.fillMaxHeight().width(cornerWidth).background(cornerColor))
        }

        // Bottom-right corner
        Box(modifier = Modifier.align(Alignment.BottomEnd).size(cornerSize)) {
            Box(
                modifier = Modifier.align(Alignment.BottomEnd).fillMaxWidth()
                    .height(cornerWidth).background(cornerColor)
            )
            Box(
                modifier = Modifier.align(Alignment.BottomEnd).fillMaxHeight()
                    .width(cornerWidth).background(cornerColor)
            )
        }

        // Scanning line
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(2.dp)
                .offset(y = (280.dp * scanLineOffset))
                .background(
                    Brush.horizontalGradient(
                        colors = listOf(
                            Color.Transparent,
                            Primary,
                            Primary,
                            Color.Transparent
                        )
                    )
                )
        )
    }
}

// ============== Mode Toggle ==============

@Composable
private fun ModeToggle(
    mode: ScanMode,
    onModeChange: (ScanMode) -> Unit,
    modifier: Modifier = Modifier
) {
    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(50),
        color = Color.Black.copy(alpha = 0.6f)
    ) {
        Row(modifier = Modifier.padding(4.dp)) {
            val modes = listOf(
                ScanMode.BORROW to "Pinjam",
                ScanMode.RETURN to "Kembali",
                ScanMode.EXTEND to "Perpanjang"
            )

            modes.forEach { (scanMode, label) ->
                Surface(
                    modifier = Modifier.weight(1f),
                    shape = RoundedCornerShape(50),
                    color = if (mode == scanMode) Primary else Color.Transparent,
                    onClick = { onModeChange(scanMode) }
                ) {
                    Text(
                        text = label,
                        modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp),
                        style = MaterialTheme.typography.labelMedium,
                        fontWeight = FontWeight.Bold,
                        color = if (mode == scanMode) Color.White else Color.White.copy(alpha = 0.6f),
                        textAlign = TextAlign.Center
                    )
                }
            }
        }
    }
}
