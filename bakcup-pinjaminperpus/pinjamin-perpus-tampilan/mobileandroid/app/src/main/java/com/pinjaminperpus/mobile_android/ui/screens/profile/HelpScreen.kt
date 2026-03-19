package com.pinjaminperpus.mobile_android.ui.screens.profile

import androidx.compose.animation.animateContentSize
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.Chat
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.pinjaminperpus.mobile_android.ui.theme.*

data class FAQ(
    val question: String,
    val answer: String,
    val icon: ImageVector
)

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun HelpScreen(
    onBackClick: () -> Unit
) {
    val faqs = remember {
        listOf(
            FAQ(
                question = "Bagaimana cara meminjam buku?",
                answer = "Untuk meminjam buku, pilih buku yang ingin dipinjam dari katalog atau home, lalu tekan tombol 'Pinjam Buku'. Anda juga bisa menggunakan fitur scan QR Code untuk peminjaman langsung di perpustakaan.",
                icon = Icons.Default.Book
            ),
            FAQ(
                question = "Berapa lama durasi peminjaman?",
                answer = "Durasi peminjaman standar adalah 14 hari. Anda dapat memperpanjang peminjaman maksimal 1 kali selama 7 hari tambahan melalui menu Riwayat.",
                icon = Icons.Default.Schedule
            ),
            FAQ(
                question = "Bagaimana cara mengembalikan buku?",
                answer = "Bawa buku ke perpustakaan dan scan QR Code di meja pengembalian, atau minta bantuan petugas untuk proses pengembalian manual.",
                icon = Icons.Default.AssignmentReturn
            ),
            FAQ(
                question = "Apakah ada denda keterlambatan?",
                answer = "Ya, denda keterlambatan sebesar Rp 1.000 per hari per buku. Maksimal denda adalah Rp 50.000 per buku. Denda dapat dibayarkan langsung di perpustakaan.",
                icon = Icons.Default.Payment
            ),
            FAQ(
                question = "Berapa buku maksimal yang bisa dipinjam?",
                answer = "Setiap anggota dapat meminjam maksimal 5 buku secara bersamaan. Pastikan tidak ada keterlambatan atau denda yang belum dibayar.",
                icon = Icons.Default.LibraryBooks
            ),
            FAQ(
                question = "Bagaimana cara memperpanjang peminjaman?",
                answer = "Buka menu Riwayat, pilih buku yang ingin diperpanjang, lalu tekan tombol 'Perpanjang'. Perpanjangan hanya bisa dilakukan jika tidak ada antrean untuk buku tersebut.",
                icon = Icons.Default.Update
            ),
            FAQ(
                question = "Bagaimana cara mendaftar sebagai anggota?",
                answer = "Untuk mendaftar, kunjungi perpustakaan dengan membawa KTP/Kartu Pelajar. Isi formulir pendaftaran dan Anda akan menerima kartu anggota digital di aplikasi ini.",
                icon = Icons.Default.PersonAdd
            ),
            FAQ(
                question = "Apakah bisa reservasi buku?",
                answer = "Ya, jika buku yang Anda inginkan sedang dipinjam orang lain, Anda dapat melakukan reservasi. Anda akan diberi notifikasi ketika buku tersedia.",
                icon = Icons.Default.EventNote
            )
        )
    }
    
    Scaffold(
        topBar = {
            TopAppBar(
                title = {
                    Text(
                        text = "Bantuan & FAQ",
                        fontWeight = FontWeight.Bold
                    )
                },
                navigationIcon = {
                    IconButton(onClick = onBackClick) {
                        Icon(
                            imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                            contentDescription = "Back"
                        )
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = MaterialTheme.colorScheme.background
                )
            )
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
                .verticalScroll(rememberScrollState())
        ) {
            // Header Card
            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(16.dp),
                shape = RoundedCornerShape(16.dp),
                colors = CardDefaults.cardColors(
                    containerColor = Primary.copy(alpha = 0.1f)
                )
            ) {
                Row(
                    modifier = Modifier.padding(20.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(16.dp)
                ) {
                    Icon(
                        imageVector = Icons.Default.HelpCenter,
                        contentDescription = null,
                        tint = Primary,
                        modifier = Modifier.size(48.dp)
                    )
                    Column {
                        Text(
                            text = "Butuh Bantuan?",
                            style = MaterialTheme.typography.titleLarge,
                            fontWeight = FontWeight.Bold
                        )
                        Text(
                            text = "Temukan jawaban dari pertanyaan yang sering diajukan",
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                }
            }
            
            // FAQ Section
            Text(
                text = "PERTANYAAN UMUM",
                style = MaterialTheme.typography.labelMedium,
                fontWeight = FontWeight.Bold,
                color = Primary,
                modifier = Modifier.padding(horizontal = 20.dp, vertical = 8.dp),
                letterSpacing = 1.sp
            )
            
            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp),
                shape = RoundedCornerShape(16.dp),
                colors = CardDefaults.cardColors(
                    containerColor = MaterialTheme.colorScheme.surface
                ),
                elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
            ) {
                Column {
                    faqs.forEachIndexed { index, faq ->
                        FAQItem(faq = faq)
                        if (index < faqs.lastIndex) {
                            HorizontalDivider(modifier = Modifier.padding(horizontal = 16.dp))
                        }
                    }
                }
            }
            
            Spacer(modifier = Modifier.height(24.dp))
            
            // Contact Section
            Text(
                text = "HUBUNGI KAMI",
                style = MaterialTheme.typography.labelMedium,
                fontWeight = FontWeight.Bold,
                color = Primary,
                modifier = Modifier.padding(horizontal = 20.dp, vertical = 8.dp),
                letterSpacing = 1.sp
            )
            
            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp),
                shape = RoundedCornerShape(16.dp),
                colors = CardDefaults.cardColors(
                    containerColor = MaterialTheme.colorScheme.surface
                ),
                elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
            ) {
                Column {
                    ContactItem(
                        icon = Icons.Default.Email,
                        title = "Email",
                        value = "support@pinjaminperpus.com"
                    )
                    HorizontalDivider(modifier = Modifier.padding(horizontal = 16.dp))
                    ContactItem(
                        icon = Icons.Default.Phone,
                        title = "Telepon",
                        value = "(021) 1234-5678"
                    )
                    HorizontalDivider(modifier = Modifier.padding(horizontal = 16.dp))
                    ContactItem(
                        icon = Icons.AutoMirrored.Filled.Chat,
                        title = "Live Chat",
                        value = "Senin - Jumat, 08:00 - 17:00"
                    )
                }
            }
            
            Spacer(modifier = Modifier.height(32.dp))
        }
    }
}

@Composable
private fun FAQItem(faq: FAQ) {
    var expanded by remember { mutableStateOf(false) }
    
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .clickable { expanded = !expanded }
            .animateContentSize()
            .padding(16.dp)
    ) {
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Icon(
                imageVector = faq.icon,
                contentDescription = null,
                tint = Primary,
                modifier = Modifier.size(24.dp)
            )
            
            Text(
                text = faq.question,
                modifier = Modifier.weight(1f),
                style = MaterialTheme.typography.bodyLarge,
                fontWeight = FontWeight.SemiBold
            )
            
            Icon(
                imageVector = if (expanded) Icons.Default.ExpandLess else Icons.Default.ExpandMore,
                contentDescription = if (expanded) "Collapse" else "Expand",
                tint = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
        
        if (expanded) {
            Spacer(modifier = Modifier.height(12.dp))
            Text(
                text = faq.answer,
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                modifier = Modifier.padding(start = 36.dp),
                lineHeight = 22.sp
            )
        }
    }
}

@Composable
private fun ContactItem(
    icon: ImageVector,
    title: String,
    value: String
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clickable { /* Open contact */ }
            .padding(16.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(16.dp)
    ) {
        Icon(
            imageVector = icon,
            contentDescription = null,
            tint = Primary,
            modifier = Modifier.size(24.dp)
        )
        
        Column {
            Text(
                text = title,
                style = MaterialTheme.typography.bodyLarge,
                fontWeight = FontWeight.SemiBold
            )
            Text(
                text = value,
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
        }
    }
}
