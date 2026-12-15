package com.pinjaminperpus.mobile_android.ui.components

import android.Manifest
import android.content.pm.PackageManager
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageCapture
import androidx.camera.core.ImageCaptureException
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CameraAlt
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.LocalLifecycleOwner
import coil.compose.AsyncImage
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import java.io.File

/**
 * Pengambil foto kartu identitas (KTP / Kartu Pelajar / KTM) langsung dari
 * kamera perangkat.
 *
 * Komponen ini SENGAJA tidak mengunggah apa pun. Hasil jepretan hanya
 * disimpan sebagai berkas sementara di cache aplikasi dan diteruskan lewat
 * [onCaptured]; tidak ada API yang dipanggil dan tidak ada database yang
 * disentuh, sehingga pendaftaran tetap lolos walau foto belum diambil.
 */
@Composable
fun IdentityCardCapture(
    /** URI berkas hasil jepretan; null berarti belum ada foto. */
    capturedUri: Uri?,
    onCaptured: (Uri?) -> Unit,
    modifier: Modifier = Modifier,
    label: String = "Foto Kartu Identitas",
    hint: String = "KTP untuk Umum, Kartu Pelajar untuk Siswa, KTM untuk Mahasiswa."
) {
    val context = LocalContext.current

    var isCameraOpen by remember { mutableStateOf(false) }
    var cameraError by remember { mutableStateOf<String?>(null) }

    val permissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            isCameraOpen = true
        } else {
            cameraError = "Izin kamera ditolak. Foto kartu identitas boleh dilewati."
        }
    }

    Surface(
        modifier = modifier.fillMaxWidth(),
        shape = RoundedCornerShape(16.dp),
        color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.35f)
    ) {
        Column(
            modifier = Modifier.padding(14.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.Top
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = label,
                        style = MaterialTheme.typography.titleSmall,
                        fontWeight = FontWeight.SemiBold
                    )
                    Text(
                        text = hint,
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
                Surface(
                    shape = RoundedCornerShape(50),
                    color = Color(0xFFFFF7E6)
                ) {
                    Text(
                        text = "Opsional",
                        style = MaterialTheme.typography.labelSmall,
                        color = Color(0xFFB45309),
                        modifier = Modifier.padding(horizontal = 8.dp, vertical = 2.dp)
                    )
                }
            }

            if (isCameraOpen) {
                InlineCameraPreview(
                    onPhotoTaken = { uri ->
                        onCaptured(uri)
                        isCameraOpen = false
                    },
                    onCancel = { isCameraOpen = false },
                    onError = { message ->
                        cameraError = message
                        isCameraOpen = false
                    }
                )
            } else if (capturedUri != null) {
                AsyncImage(
                    model = capturedUri,
                    contentDescription = "Pratinjau kartu identitas",
                    contentScale = ContentScale.Fit,
                    modifier = Modifier
                        .fillMaxWidth()
                        .aspectRatio(16f / 10f)
                        .clip(RoundedCornerShape(12.dp))
                        .background(MaterialTheme.colorScheme.surface)
                )
                Row(
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Icon(
                        imageVector = Icons.Default.CheckCircle,
                        contentDescription = null,
                        tint = Primary,
                        modifier = Modifier.size(16.dp)
                    )
                    Text(
                        text = "Gambar siap",
                        style = MaterialTheme.typography.labelMedium,
                        color = Primary
                    )
                    TextButton(onClick = { onCaptured(null) }) {
                        Icon(
                            imageVector = Icons.Default.Delete,
                            contentDescription = null,
                            modifier = Modifier.size(16.dp)
                        )
                        Text("  Hapus")
                    }
                }
            } else {
                OutlinedButton(
                    onClick = {
                        cameraError = null
                        val granted = ContextCompat.checkSelfPermission(
                            context,
                            Manifest.permission.CAMERA
                        ) == PackageManager.PERMISSION_GRANTED

                        if (granted) {
                            isCameraOpen = true
                        } else {
                            permissionLauncher.launch(Manifest.permission.CAMERA)
                        }
                    }
                ) {
                    Icon(
                        imageVector = Icons.Default.CameraAlt,
                        contentDescription = null,
                        tint = Primary,
                        modifier = Modifier.size(18.dp)
                    )
                    Text("  Ambil Foto Kartu")
                }
            }

            cameraError?.let {
                Text(
                    text = it,
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.error
                )
            }

            Text(
                text = "Foto belum dikirim ke server. Pendaftaran tetap bisa dikirim tanpa foto.",
                style = MaterialTheme.typography.labelSmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}

/**
 * Pratinjau kamera + tombol jepret. Berkas hasil disimpan di cache
 * aplikasi supaya URI-nya bisa dipakai sebagai pratinjau.
 */
@Composable
private fun InlineCameraPreview(
    onPhotoTaken: (Uri) -> Unit,
    onCancel: () -> Unit,
    onError: (String) -> Unit
) {
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current

    val imageCapture = remember {
        ImageCapture.Builder()
            .setCaptureMode(ImageCapture.CAPTURE_MODE_MINIMIZE_LATENCY)
            .build()
    }
    // Callback takePicture memakai main executor: executor custom yang di-shutdown
    // saat composable dibuang menyebabkan RejectedExecutionException (crash)
    // bila callback hasil foto masih dalam penerbangan.

    Box(
        modifier = Modifier
            .fillMaxWidth()
            .aspectRatio(16f / 10f)
            .clip(RoundedCornerShape(12.dp))
            .background(Color.Black)
    ) {
        AndroidView(
            modifier = Modifier.fillMaxSize(),
            factory = { viewContext ->
                PreviewView(viewContext).apply {
                    scaleType = PreviewView.ScaleType.FILL_CENTER
                }
            },
            update = { previewView ->
                val cameraProviderFuture = ProcessCameraProvider.getInstance(context)
                cameraProviderFuture.addListener({
                    try {
                        val cameraProvider = cameraProviderFuture.get()
                        val preview = Preview.Builder().build().also {
                            it.setSurfaceProvider(previewView.surfaceProvider)
                        }

                        cameraProvider.unbindAll()
                        cameraProvider.bindToLifecycle(
                            lifecycleOwner,
                            CameraSelector.DEFAULT_BACK_CAMERA,
                            preview,
                            imageCapture
                        )
                    } catch (e: Exception) {
                        onError("Kamera tidak dapat dibuka: ${e.message}")
                    }
                }, ContextCompat.getMainExecutor(context))
            }
        )

        Row(
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .fillMaxWidth()
                .padding(8.dp),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Surface(
                shape = RoundedCornerShape(50),
                color = Primary
            ) {
                TextButton(
                    onClick = {
                        val file = File(
                            context.cacheDir,
                            "identity_${System.currentTimeMillis()}.jpg"
                        )
                        val options = ImageCapture.OutputFileOptions.Builder(file).build()

                        imageCapture.takePicture(
                            options,
                            ContextCompat.getMainExecutor(context),
                            object : ImageCapture.OnImageSavedCallback {
                                override fun onImageSaved(output: ImageCapture.OutputFileResults) {
                                    val uri = output.savedUri
                                        ?: Uri.fromFile(file)
                                    onPhotoTaken(uri)
                                }

                                override fun onError(exception: ImageCaptureException) {
                                    onError("Gagal mengambil gambar: ${exception.message}")
                                }
                            }
                        )
                    }
                ) {
                    Icon(
                        imageVector = Icons.Default.CameraAlt,
                        contentDescription = null,
                        tint = Color.White,
                        modifier = Modifier.size(18.dp)
                    )
                    Text("  Jepret", color = Color.White, fontWeight = FontWeight.SemiBold)
                }
            }

            OutlinedButton(onClick = onCancel) {
                Text("Batal", color = Color.White)
            }
        }
    }
}
