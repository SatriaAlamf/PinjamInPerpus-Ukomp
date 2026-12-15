package com.pinjaminperpus.mobile_android.ui.screens.membership

import android.app.DatePickerDialog
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.data.remote.WilayahItem
import com.pinjaminperpus.mobile_android.data.remote.response.MembershipApplicationStatus
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import com.pinjaminperpus.mobile_android.ui.theme.Secondary
import com.pinjaminperpus.mobile_android.ui.viewmodel.MembershipApplicationViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.MembershipFormPayload
import java.util.Calendar

/**
 * R14 — layar pengajuan keanggotaan di aplikasi.
 *
 * Alur: akun (guest) mengisi data → pengajuan masuk dashboard staff dengan
 * status pending → anggota datang membawa identitas ASLI → petugas memverifikasi.
 * Tidak ada unggah foto KTP.
 */
@Composable
fun MembershipApplicationScreen(
    onBackClick: () -> Unit,
    viewModel: MembershipApplicationViewModel = viewModel()
) {
    val context = LocalContext.current
    val state by viewModel.state.collectAsState()
    val snackbar = remember { SnackbarHostState() }

    var membershipTypeId by remember { mutableStateOf(0) }
    var fullName by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var address by remember { mutableStateOf("") }
    var identityType by remember { mutableStateOf("KTP") }
    var nik by remember { mutableStateOf("") }
    var identityNumber by remember { mutableStateOf("") }
    var dateOfBirth by remember { mutableStateOf("") }
    var gender by remember { mutableStateOf("") }
    var postalCode by remember { mutableStateOf("") }
    var nisn by remember { mutableStateOf("") }
    var institutionName by remember { mutableStateOf("") }

    var manualRegion by remember { mutableStateOf(false) }
    var province by remember { mutableStateOf<WilayahItem?>(null) }
    var city by remember { mutableStateOf<WilayahItem?>(null) }
    var district by remember { mutableStateOf<WilayahItem?>(null) }
    var village by remember { mutableStateOf<WilayahItem?>(null) }
    var manualProvince by remember { mutableStateOf("") }
    var manualCity by remember { mutableStateOf("") }
    var manualDistrict by remember { mutableStateOf("") }
    var manualVillage by remember { mutableStateOf("") }

    LaunchedEffect(Unit) { viewModel.refresh() }

    LaunchedEffect(state.error, state.successMessage) {
        val message = state.successMessage ?: state.error
        if (message != null) {
            snackbar.showSnackbar(message)
            viewModel.clearMessages()
        }
    }

    val requiresNik = identityType == "KTP" || identityType == "KIA"
    val typeName = state.types.firstOrNull { it.id == membershipTypeId }?.name.orEmpty()
    val isStudent = typeName.contains("Pelajar", ignoreCase = true) || typeName.contains("Siswa", ignoreCase = true)
    val isCollege = typeName.contains("Mahasiswa", ignoreCase = true)
    val application = state.application
    val canSubmitNew = application == null || application.status == "rejected" || application.status == "revision_required"

    Box(
        Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
    ) {
        Column(Modifier.fillMaxSize()) {
            Row(
                Modifier
                    .fillMaxWidth()
                    .height(56.dp)
                    .padding(horizontal = 4.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(onClick = onBackClick) {
                    Icon(
                        Icons.AutoMirrored.Filled.ArrowBack,
                        contentDescription = "Kembali",
                        tint = MaterialTheme.colorScheme.onBackground
                    )
                }
                Text(
                    "Pengajuan Keanggotaan",
                    fontSize = 18.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = MaterialTheme.colorScheme.onBackground
                )
            }

            Column(
                Modifier
                    .weight(1f)
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 16.dp)
            ) {
                if (application != null) {
                    StatusCard(application)
                    Spacer(Modifier.height(12.dp))
                }

                if (!canSubmitNew) {
                    Text(
                        "Pengajuan Anda sedang diproses. Data tidak perlu dikirim ulang.",
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        fontSize = 13.sp
                    )
                } else {
                    Text(
                        "Isi data sesuai identitas. Setelah dikirim, datang ke perpustakaan membawa dokumen asli untuk diverifikasi petugas.",
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        fontSize = 13.sp
                    )
                    Spacer(Modifier.height(16.dp))

                    PickerField(
                        label = "Jenis anggota",
                        value = typeName.ifEmpty { "Pilih jenis anggota" },
                        options = state.types.map { it.name },
                        onSelect = { name ->
                            membershipTypeId = state.types.firstOrNull { it.name == name }?.id ?: 0
                        }
                    )

                    FormField("Nama lengkap", fullName) { fullName = it }
                    FormField("Nomor telepon", phone, KeyboardType.Phone) { phone = it }

                    // Tanggal lahir: date picker, bukan input teks bebas.
                    OutlinedButton(
                        onClick = {
                            val calendar = Calendar.getInstance()
                            DatePickerDialog(
                                context,
                                { _, year, month, day ->
                                    dateOfBirth = "%04d-%02d-%02d".format(year, month + 1, day)
                                },
                                calendar.get(Calendar.YEAR),
                                calendar.get(Calendar.MONTH),
                                calendar.get(Calendar.DAY_OF_MONTH)
                            ).apply { datePicker.maxDate = System.currentTimeMillis() }.show()
                        },
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(top = 8.dp)
                    ) {
                        Text(dateOfBirth.ifEmpty { "Pilih tanggal lahir" })
                    }

                    PickerField(
                        label = "Jenis kelamin",
                        value = when (gender) {
                            "L" -> "Laki-laki"
                            "P" -> "Perempuan"
                            else -> "Pilih jenis kelamin"
                        },
                        options = listOf("Laki-laki", "Perempuan"),
                        onSelect = { gender = if (it == "Laki-laki") "L" else "P" }
                    )

                    PickerField(
                        label = "Jenis identitas",
                        value = identityType,
                        options = listOf("KTP", "KIA", "KTM", "Kartu Pelajar", "SIM", "Paspor"),
                        onSelect = { identityType = it }
                    )

                    if (requiresNik) {
                        FormField("NIK (sesuai KTP/KIA)", nik, KeyboardType.Number) { value ->
                            nik = value.filter { it.isDigit() }.take(16)
                        }
                    } else {
                        FormField("Nomor dokumen identitas", identityNumber) { identityNumber = it }
                    }

                    if (isStudent) {
                        FormField("NISN (10 digit)", nisn, KeyboardType.Number) { value ->
                            nisn = value.filter { it.isDigit() }.take(10)
                        }
                        FormField("Nama sekolah", institutionName) { institutionName = it }
                    } else if (isCollege) {
                        FormField("NIM", identityNumber) { identityNumber = it }
                        FormField("Nama universitas", institutionName) { institutionName = it }
                    }

                    Spacer(Modifier.height(12.dp))
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(
                            "Alamat wilayah",
                            fontWeight = FontWeight.SemiBold,
                            color = MaterialTheme.colorScheme.onBackground
                        )
                        Spacer(Modifier.weight(1f))
                        TextButton(onClick = { manualRegion = !manualRegion }) {
                            Text(if (manualRegion) "Pakai pilihan" else "Isi manual", color = Primary)
                        }
                    }

                    if (manualRegion || state.regionError != null) {
                        if (state.regionError != null) {
                            Text(state.regionError!!, color = Secondary, fontSize = 12.sp)
                            Spacer(Modifier.height(4.dp))
                        }
                        FormField("Provinsi", manualProvince) { manualProvince = it }
                        FormField("Kota/kabupaten", manualCity) { manualCity = it }
                        FormField("Kecamatan", manualDistrict) { manualDistrict = it }
                        FormField("Kelurahan/desa", manualVillage) { manualVillage = it }
                    } else {
                        RegionPicker(
                            label = "Provinsi",
                            selected = province?.name,
                            items = state.provinces,
                            onSelect = { item ->
                                province = item
                                city = null; district = null; village = null
                                viewModel.loadCities(item.code)
                            }
                        )
                        RegionPicker(
                            label = "Kota/kabupaten",
                            selected = city?.name,
                            items = state.cities,
                            enabled = province != null,
                            onSelect = { item ->
                                city = item
                                district = null; village = null
                                viewModel.loadDistricts(item.code)
                            }
                        )
                        RegionPicker(
                            label = "Kecamatan",
                            selected = district?.name,
                            items = state.districts,
                            enabled = city != null,
                            onSelect = { item ->
                                district = item
                                village = null
                                viewModel.loadVillages(item.code)
                            }
                        )
                        RegionPicker(
                            label = "Kelurahan/desa",
                            selected = village?.name,
                            items = state.villages,
                            enabled = district != null,
                            onSelect = { village = it }
                        )
                        if (state.loadingRegion) {
                            Text("Memuat data wilayah...", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }

                    FormField("Kode pos (5 digit)", postalCode, KeyboardType.Number) { value ->
                        postalCode = value.filter { it.isDigit() }.take(5)
                    }

                    OutlinedTextField(
                        value = address,
                        onValueChange = { address = it },
                        label = { Text("Alamat lengkap (jalan, nomor, RT/RW)") },
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(top = 8.dp),
                        minLines = 3
                    )

                    Spacer(Modifier.height(20.dp))
                    Button(
                        onClick = {
                            viewModel.submit(
                                MembershipFormPayload(
                                    membershipTypeId = membershipTypeId,
                                    fullName = fullName.trim(),
                                    phone = phone.trim(),
                                    address = address.trim(),
                                    identityType = identityType,
                                    identityNumber = identityNumber.trim().ifEmpty { null },
                                    nik = if (requiresNik) nik else nik.ifEmpty { null },
                                    dateOfBirth = dateOfBirth,
                                    gender = gender.ifEmpty { null },
                                    provinceCode = if (manualRegion) null else province?.code,
                                    provinceName = if (manualRegion) manualProvince.trim() else province?.name.orEmpty(),
                                    cityCode = if (manualRegion) null else city?.code,
                                    cityName = if (manualRegion) manualCity.trim() else city?.name.orEmpty(),
                                    districtCode = if (manualRegion) null else district?.code,
                                    districtName = if (manualRegion) manualDistrict.trim() else district?.name.orEmpty(),
                                    villageCode = if (manualRegion) null else village?.code,
                                    villageName = if (manualRegion) manualVillage.trim() else village?.name.orEmpty(),
                                    postalCode = postalCode.trim().ifEmpty { null },
                                    nisn = if (isStudent) nisn.trim().ifEmpty { null } else null,
                                    institutionName = institutionName.trim().ifEmpty { null }
                                )
                            )
                        },
                        enabled = !state.submitting,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        if (state.submitting) {
                            CircularProgressIndicator(Modifier.size(18.dp), color = MaterialTheme.colorScheme.onPrimary, strokeWidth = 2.dp)
                        } else {
                            Text("Kirim pengajuan")
                        }
                    }
                    Spacer(Modifier.height(28.dp))
                }
            }

            SnackbarHost(snackbar)
        }
    }
}

@Composable
private fun StatusCard(application: MembershipApplicationStatus) {
    val (title, detail) = when (application.status) {
        "pending", "under_review" -> "Menunggu verifikasi" to
            "Pengajuan diterima. Datang ke perpustakaan membawa identitas asli agar petugas dapat memverifikasi."
        "revision_required" -> "Perlu perbaikan" to
            (application.revisionNotes ?: "Petugas meminta perbaikan data. Perbarui lalu kirim ulang.")
        "rejected" -> "Pengajuan ditolak" to
            (application.rejectionReason ?: "Pengajuan tidak disetujui.")
        "approved" -> "Anggota aktif" to "Keanggotaan Anda sudah aktif dan bisa meminjam buku."
        else -> application.status to ""
    }

    Column(
        Modifier
            .fillMaxWidth()
            .background(MaterialTheme.colorScheme.surfaceVariant, RoundedCornerShape(12.dp))
            .padding(14.dp)
    ) {
        Text(title, fontWeight = FontWeight.SemiBold, color = MaterialTheme.colorScheme.onSurface)
        if (detail.isNotEmpty()) {
            Text(detail, fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun FormField(
    label: String,
    value: String,
    keyboardType: KeyboardType = KeyboardType.Text,
    onValueChange: (String) -> Unit
) {
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        label = { Text(label) },
        keyboardOptions = androidx.compose.foundation.text.KeyboardOptions(keyboardType = keyboardType),
        modifier = Modifier
            .fillMaxWidth()
            .padding(top = 8.dp)
    )
}

@Composable
private fun PickerField(
    label: String,
    value: String,
    options: List<String>,
    onSelect: (String) -> Unit
) {
    var expanded by remember { mutableStateOf(false) }

    Box(Modifier.fillMaxWidth()) {
        OutlinedButton(
            onClick = { expanded = true },
            modifier = Modifier
                .fillMaxWidth()
                .padding(top = 8.dp)
        ) {
            Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.Start) {
                Text(label, fontSize = 11.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(value, color = MaterialTheme.colorScheme.onBackground)
            }
        }
        DropdownMenu(expanded = expanded, onDismissRequest = { expanded = false }) {
            options.forEach { option ->
                DropdownMenuItem(
                    text = { Text(option) },
                    onClick = {
                        expanded = false
                        onSelect(option)
                    }
                )
            }
        }
    }
}

@Composable
private fun RegionPicker(
    label: String,
    selected: String?,
    items: List<WilayahItem>,
    enabled: Boolean = true,
    onSelect: (WilayahItem) -> Unit
) {
    Box(Modifier.fillMaxWidth()) {
        var expanded by remember { mutableStateOf(false) }

        OutlinedButton(
            onClick = { expanded = true },
            enabled = enabled,
            modifier = Modifier
                .fillMaxWidth()
                .padding(top = 8.dp)
        ) {
            Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.Start) {
                Text(label, fontSize = 11.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(selected ?: "Pilih $label", color = MaterialTheme.colorScheme.onBackground)
            }
        }

        DropdownMenu(expanded = expanded, onDismissRequest = { expanded = false }) {
            items.forEach { item ->
                DropdownMenuItem(
                    text = { Text(item.name) },
                    onClick = {
                        expanded = false
                        onSelect(item)
                    }
                )
            }
        }
    }
}
