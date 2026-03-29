package com.pinjaminperpus.mobile_android

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.Composable
import androidx.compose.ui.tooling.preview.Preview
import androidx.core.content.ContextCompat
import androidx.core.view.WindowCompat
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.notification.FcmTokenManager
import com.pinjaminperpus.mobile_android.ui.navigation.PinjamInNavigation
import com.pinjaminperpus.mobile_android.ui.theme.PinjamInPerpusTheme
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {
    private val notificationPermissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        
        // Enable edge-to-edge display
        enableEdgeToEdge()
        WindowCompat.setDecorFitsSystemWindows(window, false)

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
                notificationPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            }
        }

        lifecycleScope.launch {
            FcmTokenManager.ensureTokenSynced(this@MainActivity)
            FcmTokenManager.subscribeToTopic("all_members")
        }
        
        setContent {
            PinjamInPerpusTheme {
                val authViewModel: AuthViewModel = viewModel()
                val openNotifications = intent?.getBooleanExtra("open_notifications", false) == true
                val notificationId = intent?.getIntExtra("notification_id", -1)?.takeIf { it > 0 }
                PinjamInNavigation(
                    authViewModel = authViewModel,
                    openNotificationsOnStart = openNotifications,
                    pendingNotificationId = notificationId
                )
            }
        }
    }
}