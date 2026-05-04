package com.pinjaminperpus.mobile_android.ui.navigation

import androidx.compose.animation.*
import androidx.compose.animation.core.tween
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Scaffold
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.pinjaminperpus.mobile_android.ui.components.BottomNavItem
import com.pinjaminperpus.mobile_android.ui.components.PinjamInBottomNavBar
import com.pinjaminperpus.mobile_android.ui.screens.catalog.CatalogScreen
import com.pinjaminperpus.mobile_android.ui.screens.detail.BookDetailScreen
import com.pinjaminperpus.mobile_android.ui.screens.fine.FinePaymentHistoryScreen
import com.pinjaminperpus.mobile_android.ui.screens.fine.FinePaymentScreen
import com.pinjaminperpus.mobile_android.ui.screens.history.HistoryScreen
import com.pinjaminperpus.mobile_android.ui.screens.home.HomeScreen
import com.pinjaminperpus.mobile_android.ui.screens.login.LoginScreen
import com.pinjaminperpus.mobile_android.ui.screens.notification.NotificationScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.AboutScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.EditProfileScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.HelpScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.ProfileScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.SettingsScreen
import com.pinjaminperpus.mobile_android.ui.screens.register.RegisterScreen
import com.pinjaminperpus.mobile_android.ui.screens.scanner.QRScannerScreen
import com.pinjaminperpus.mobile_android.ui.screens.scanner.ScanMode
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookDetailViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BorrowingViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.CatalogViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.HomeViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.NotificationViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.QrScannerViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.SettingsViewModel
import androidx.lifecycle.viewmodel.compose.viewModel

sealed class Screen(val route: String) {
    data object Login : Screen("login")
    data object Register : Screen("register")
    data object Home : Screen("home")
    data object Catalog : Screen("catalog")
    data object History : Screen("history")
    data object Profile : Screen("profile")
    data object EditProfile : Screen("edit_profile")
    data object Settings : Screen("settings")
    data object Help : Screen("help")
    data object About : Screen("about")
    data object BookDetail : Screen("book_detail/{bookId}") {
        fun createRoute(bookId: String) = "book_detail/$bookId"
    }
    data object Notification : Screen("notification")
    data object QRScanner : Screen("qr_scanner?mode={mode}") {
        fun createRoute(mode: ScanMode = ScanMode.BORROW) = "qr_scanner?mode=${mode.name}"
    }
    data object FinePayment : Screen("fine_payment?borrowingId={borrowingId}") {
        fun createRoute(borrowingId: Int? = null): String {
            return if (borrowingId != null && borrowingId > 0) {
                "fine_payment?borrowingId=$borrowingId"
            } else {
                "fine_payment?borrowingId=-1"
            }
        }
    }
    data object FinePaymentHistory : Screen("fine_payment_history")
}

@Composable
fun PinjamInNavigation(
    authViewModel: AuthViewModel,
    openNotificationsOnStart: Boolean = false,
    pendingNotificationId: Int? = null,
    navController: NavHostController = rememberNavController()
) {
    val isAuthenticated by authViewModel.isAuthenticated.collectAsState()
    val startDestination = remember { if (isAuthenticated) Screen.Home.route else Screen.Login.route }
    
    // Handle auth state changes for logout - navigate to login when no longer authenticated
    LaunchedEffect(isAuthenticated) {
        if (!isAuthenticated) {
            val currentRoute = navController.currentDestination?.route
            if (currentRoute != null && currentRoute != Screen.Login.route && currentRoute != Screen.Register.route) {
                navController.navigate(Screen.Login.route) {
                    popUpTo(0) { inclusive = true }
                }
            }
        }
    }

    LaunchedEffect(isAuthenticated, openNotificationsOnStart, pendingNotificationId) {
        if (isAuthenticated && openNotificationsOnStart) {
            navController.navigate(Screen.Notification.route)
        }
    }
    
    val navBackStackEntry by navController.currentBackStackEntryAsState()
    val currentRoute = navBackStackEntry?.destination?.route
    
    // Routes that should show bottom navigation
    val bottomNavRoutes = listOf(
        Screen.Home.route,
        Screen.Catalog.route,
        Screen.History.route,
        Screen.Profile.route
    )
    
    val showBottomNav = currentRoute in bottomNavRoutes
    
    Scaffold(
        bottomBar = {
            if (showBottomNav) {
                PinjamInBottomNavBar(
                    currentRoute = currentRoute ?: Screen.Home.route,
                    onItemClick = { item ->
                        val route = when (item) {
                            BottomNavItem.Home -> Screen.Home.route
                            BottomNavItem.Catalog -> Screen.Catalog.route
                            BottomNavItem.History -> Screen.History.route
                            BottomNavItem.Profile -> Screen.Profile.route
                        }
                        
                        navController.navigate(route) {
                            popUpTo(Screen.Home.route) {
                                saveState = true
                            }
                            launchSingleTop = true
                            restoreState = true
                        }
                    }
                )
            }
        }
    ) { innerPadding ->
        NavHost(
            navController = navController,
            startDestination = startDestination,
            modifier = Modifier.padding(bottom = if (showBottomNav) innerPadding.calculateBottomPadding() else 0.dp),
            enterTransition = {
                fadeIn(animationSpec = tween(300)) + slideInHorizontally(
                    initialOffsetX = { 100 },
                    animationSpec = tween(300)
                )
            },
            exitTransition = {
                fadeOut(animationSpec = tween(300)) + slideOutHorizontally(
                    targetOffsetX = { -100 },
                    animationSpec = tween(300)
                )
            },
            popEnterTransition = {
                fadeIn(animationSpec = tween(300)) + slideInHorizontally(
                    initialOffsetX = { -100 },
                    animationSpec = tween(300)
                )
            },
            popExitTransition = {
                fadeOut(animationSpec = tween(300)) + slideOutHorizontally(
                    targetOffsetX = { 100 },
                    animationSpec = tween(300)
                )
            }
        ) {
            // Login Screen
            composable(Screen.Login.route) {
                LoginScreen(
                    authViewModel = authViewModel,
                    onLoginSuccess = {
                        navController.navigate(Screen.Home.route) {
                            popUpTo(Screen.Login.route) { inclusive = true }
                        }
                    },
                    onRegisterClick = {
                        navController.navigate(Screen.Register.route)
                    },
                    onQrLoginClick = {
                        navController.navigate(Screen.QRScanner.createRoute(ScanMode.LOGIN))
                    }
                )
            }
            
            // Register Screen
            composable(Screen.Register.route) {
                RegisterScreen(
                    authViewModel = authViewModel,
                    onRegisterSuccess = {
                        navController.navigate(Screen.Login.route) {
                            popUpTo(Screen.Register.route) { inclusive = true }
                        }
                    },
                    onBackClick = {
                        navController.popBackStack()
                    },
                    onLoginClick = {
                        navController.popBackStack()
                    }
                )
            }
            
            // Home Screen
            composable(Screen.Home.route) {
                val homeViewModel: HomeViewModel = viewModel()
                HomeScreen(
                    authViewModel = authViewModel,
                    homeViewModel = homeViewModel,
                    onBookClick = { bookId ->
                        navController.navigate(Screen.BookDetail.createRoute(bookId))
                    },
                    onNotificationClick = {
                        navController.navigate(Screen.Notification.route)
                    },
                    onProfileClick = {
                        navController.navigate(Screen.Profile.route) {
                            popUpTo(Screen.Home.route) {
                                saveState = true
                            }
                            launchSingleTop = true
                            restoreState = true
                        }
                    },
                    onQrScanClick = {
                        navController.navigate(Screen.QRScanner.createRoute())
                    },
                    onSeeAllClick = {
                        navController.navigate(Screen.Catalog.route)
                    }
                )
            }
            
            // Catalog Screen
            composable(Screen.Catalog.route) {
                val catalogViewModel: CatalogViewModel = viewModel()
                CatalogScreen(
                    catalogViewModel = catalogViewModel,
                    onBookClick = { bookId ->
                        navController.navigate(Screen.BookDetail.createRoute(bookId))
                    },
                    onNotificationClick = {
                        navController.navigate(Screen.Notification.route)
                    },
                    onQrScanClick = {
                        navController.navigate(Screen.QRScanner.createRoute())
                    }
                )
            }
            
            // History Screen
            composable(Screen.History.route) {
                val borrowingViewModel: BorrowingViewModel = viewModel()
                HistoryScreen(
                    authViewModel = authViewModel,
                    borrowingViewModel = borrowingViewModel,
                    onNotificationClick = {
                        navController.navigate(Screen.Notification.route)
                    },
                    onReturnClick = { _ ->
                        navController.navigate(Screen.QRScanner.createRoute(ScanMode.RETURN))
                    },
                    onOpenFinePayment = { borrowingId ->
                        navController.navigate(Screen.FinePayment.createRoute(borrowingId))
                    },
                    onQrScanClick = {
                        navController.navigate(Screen.QRScanner.createRoute())
                    }
                )
            }
            
            // Profile Screen
            composable(Screen.Profile.route) {
                ProfileScreen(
                    authViewModel = authViewModel,
                    onNotificationClick = {
                        navController.navigate(Screen.Notification.route)
                    },
                    onLogoutClick = {
                        navController.navigate(Screen.Login.route) {
                            popUpTo(0) { inclusive = true }
                        }
                    },
                    onEditProfileClick = {
                        navController.navigate(Screen.EditProfile.route)
                    },
                    onSettingsClick = {
                        navController.navigate(Screen.Settings.route)
                    },
                    onAboutClick = {
                        navController.navigate(Screen.About.route)
                    },
                    onHelpClick = {
                        navController.navigate(Screen.Help.route)
                    },
                    onFinePaymentClick = {
                        navController.navigate(Screen.FinePayment.createRoute())
                    }
                )
            }

            composable(
                route = Screen.FinePayment.route,
                arguments = listOf(
                    navArgument("borrowingId") {
                        type = NavType.IntType
                        defaultValue = -1
                    }
                )
            ) { backStackEntry ->
                val borrowingIdArg = backStackEntry.arguments?.getInt("borrowingId") ?: -1
                val borrowingViewModel: BorrowingViewModel = viewModel()
                FinePaymentScreen(
                    borrowingViewModel = borrowingViewModel,
                    initialBorrowingId = borrowingIdArg.takeIf { it > 0 },
                    onBackClick = { navController.popBackStack() },
                    onOpenPaymentHistory = {
                        navController.navigate(Screen.FinePaymentHistory.route)
                    }
                )
            }

            composable(Screen.FinePaymentHistory.route) {
                val borrowingViewModel: BorrowingViewModel = viewModel()
                FinePaymentHistoryScreen(
                    borrowingViewModel = borrowingViewModel,
                    onBackClick = { navController.popBackStack() }
                )
            }
            
            // Edit Profile Screen
            composable(Screen.EditProfile.route) {
                EditProfileScreen(
                    authViewModel = authViewModel,
                    onBackClick = {
                        navController.popBackStack()
                    },
                    onSaveClick = {
                        navController.popBackStack()
                    }
                )
            }
            
            // Settings Screen
            composable(Screen.Settings.route) {
                val settingsViewModel: SettingsViewModel = viewModel()
                SettingsScreen(
                    settingsViewModel = settingsViewModel,
                    onBackClick = {
                        navController.popBackStack()
                    }
                )
            }
            
            // Help Screen
            composable(Screen.Help.route) {
                HelpScreen(
                    onBackClick = {
                        navController.popBackStack()
                    }
                )
            }
            
            // About Screen
            composable(Screen.About.route) {
                AboutScreen(
                    onBackClick = {
                        navController.popBackStack()
                    }
                )
            }
            
            // Book Detail Screen
            composable(
                route = Screen.BookDetail.route,
                arguments = listOf(
                    navArgument("bookId") { type = NavType.StringType }
                )
            ) { backStackEntry ->
                val bookId = backStackEntry.arguments?.getString("bookId") ?: ""
                val bookDetailViewModel: BookDetailViewModel = viewModel()
                BookDetailScreen(
                    bookId = bookId,
                    authViewModel = authViewModel,
                    bookDetailViewModel = bookDetailViewModel,
                    onBackClick = {
                        navController.popBackStack()
                    },
                    onBorrowSuccess = {
                        navController.navigate(Screen.History.route) {
                            popUpTo(Screen.Home.route)
                        }
                    }
                )
            }
            
            // Notification Screen
            composable(Screen.Notification.route) {
                val notificationViewModel: NotificationViewModel = viewModel()
                NotificationScreen(
                    notificationViewModel = notificationViewModel,
                    onBackClick = {
                        navController.popBackStack()
                    }
                )
            }
            
            // QR Scanner Screen
            composable(
                route = Screen.QRScanner.route,
                arguments = listOf(
                    navArgument("mode") {
                        type = NavType.StringType
                        defaultValue = ScanMode.BORROW.name
                    }
                )
            ) { backStackEntry ->
                val modeString = backStackEntry.arguments?.getString("mode") ?: ScanMode.BORROW.name
                var mode by remember { mutableStateOf(ScanMode.valueOf(modeString)) }
                val qrScannerViewModel: QrScannerViewModel = viewModel()
                val isProcessing by qrScannerViewModel.isProcessing.collectAsState()
                val scanResult by qrScannerViewModel.scanResult.collectAsState()
                val loginSuccess by qrScannerViewModel.loginSuccess.collectAsState()

                // Handle login success - navigate to home
                LaunchedEffect(loginSuccess) {
                    if (loginSuccess) {
                        qrScannerViewModel.clearLoginSuccess()
                        navController.navigate(Screen.Home.route) {
                            popUpTo(0) { inclusive = true }
                        }
                    }
                }

                QRScannerScreen(
                    mode = mode,
                    onBackClick = {
                        navController.popBackStack()
                    },
                    onModeChange = { newMode ->
                        mode = newMode
                    },
                    onOpenHistory = {
                        qrScannerViewModel.dismissResult()
                        navController.navigate(Screen.History.route) {
                            popUpTo(Screen.QRScanner.route) { inclusive = true }
                            launchSingleTop = true
                        }
                    },
                    onQrScanned = { qrData ->
                        qrScannerViewModel.processQrCode(qrData, mode)
                    },
                    isProcessing = isProcessing,
                    scanResult = scanResult,
                    onConfirmAction = {
                        qrScannerViewModel.confirmAction()
                    },
                    onDismissResult = {
                        qrScannerViewModel.dismissResult()
                    },
                    onResetScanner = {
                        qrScannerViewModel.resetScanner()
                    }
                )
            }
        }
    }
}
