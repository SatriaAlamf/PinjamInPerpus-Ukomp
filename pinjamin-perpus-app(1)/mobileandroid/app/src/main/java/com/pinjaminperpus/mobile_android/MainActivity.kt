package com.pinjaminperpus.mobile_android

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.Composable
import androidx.compose.ui.tooling.preview.Preview
import androidx.core.view.WindowCompat
import androidx.lifecycle.viewmodel.compose.viewModel
import com.pinjaminperpus.mobile_android.ui.navigation.PinjamInNavigation
import com.pinjaminperpus.mobile_android.ui.theme.PinjamInPerpusTheme
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        
        // Enable edge-to-edge display
        enableEdgeToEdge()
        WindowCompat.setDecorFitsSystemWindows(window, false)
        
        setContent {
            PinjamInPerpusTheme {
                val authViewModel: AuthViewModel = viewModel()
                PinjamInNavigation(authViewModel = authViewModel)
            }
        }
    }
}