package com.pinjaminperpus.mobile_android.ui.navigation

import androidx.compose.animation.*
import androidx.compose.animation.core.tween
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.Spacer
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.pinjaminperpus.mobile_android.ui.components.BottomNavItem
import com.pinjaminperpus.mobile_android.ui.components.PinjamInBottomNavBar
import com.pinjaminperpus.mobile_android.ui.screens.auth.ForgotPasswordScreen
import com.pinjaminperpus.mobile_android.ui.screens.auth.ResetPasswordScreen
import com.pinjaminperpus.mobile_android.ui.screens.auth.VerifyEmailScreen
import com.pinjaminperpus.mobile_android.ui.screens.auth.VerifyResetOtpScreen
import com.pinjaminperpus.mobile_android.ui.screens.catalog.CatalogScreen
import com.pinjaminperpus.mobile_android.ui.screens.detail.BookDetailScreen
import com.pinjaminperpus.mobile_android.ui.screens.fine.FinePaymentHistoryScreen
import com.pinjaminperpus.mobile_android.ui.screens.fine.FinePaymentScreen
import com.pinjaminperpus.mobile_android.ui.screens.activity.ActivityDetailScreen
import com.pinjaminperpus.mobile_android.ui.screens.activity.ActivityScreen
import com.pinjaminperpus.mobile_android.ui.screens.home.HomeScreen
import com.pinjaminperpus.mobile_android.ui.screens.login.LoginScreen
import com.pinjaminperpus.mobile_android.ui.screens.notification.NotificationScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.AboutScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.EditProfileScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.HelpScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.ManageRelationshipsScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.NotificationPreferencesScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.ProfileScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.SecurityScreen
import com.pinjaminperpus.mobile_android.ui.screens.profile.SettingsScreen
import com.pinjaminperpus.mobile_android.ui.screens.membership.MembershipApplicationScreen
import com.pinjaminperpus.mobile_android.ui.screens.register.RegisterScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.PrivacySettingsScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.PublicProfileScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.SocialEditProfileScreen
import com.pinjaminperpus.mobile_android.ui.viewmodel.ModerationStatusViewModel
import com.pinjaminperpus.mobile_android.ui.screens.social.ModerationStatusScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.BookPickerScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.CollectionScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.ReadingListDetailScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.ReadingListsScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.SocialSearchScreen
import com.pinjaminperpus.mobile_android.ui.screens.social.SocialUserListScreen
import com.pinjaminperpus.mobile_android.ui.screens.scanner.QRScannerScreen
import com.pinjaminperpus.mobile_android.ui.screens.scanner.ScanMode
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthGate
import com.pinjaminperpus.mobile_android.ui.viewmodel.AuthViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BookDetailViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.BorrowingViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.CatalogViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.HomeViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.NotificationViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.QrScannerViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.SettingsViewModel
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialSessionStore
import com.pinjaminperpus.mobile_android.ui.viewmodel.SocialListKind
import androidx.lifecycle.viewmodel.compose.viewModel

sealed class Screen(val route: String) {
    data object Login : Screen("login")
    data object Register : Screen("register")
    data object VerifyEmail : Screen("verify_email/{email}") {
        fun createRoute(email: String) = "verify_email/${android.net.Uri.encode(email)}"
    }
    data object ForgotPassword : Screen("forgot_password")
    data object VerifyResetOtp : Screen("verify_reset_otp/{email}") {
        fun createRoute(email: String) = "verify_reset_otp/${android.net.Uri.encode(email)}"
    }
    data object ResetPassword : Screen("reset_password/{email}/{resetToken}") {
        fun createRoute(email: String, resetToken: String) =
            "reset_password/${android.net.Uri.encode(email)}/${android.net.Uri.encode(resetToken)}"
    }
    data object Home : Screen("home")
    data object Catalog : Screen("catalog")

    /** Katalog yang langsung terbuka pada satu kategori, satu urutan, atau satu rak Beranda. */
    data object CatalogByCategory : Screen(
        "catalog?categoryId={categoryId}&categoryName={categoryName}&sort={sort}&mode={mode}"
    ) {
        fun createRoute(
            categoryId: Int = 0,
            categoryName: String = "",
            sort: String = "",
            mode: String = ""
        ): String {
            val encodedName = java.net.URLEncoder.encode(categoryName, "UTF-8")
            return "catalog?categoryId=$categoryId&categoryName=$encodedName&sort=$sort&mode=$mode"
        }
    }
    data object History : Screen("history")
    data object ActivityDetail : Screen("activity_detail/{borrowingId}?fineId={fineId}") {
        fun createRoute(borrowingId: Int, fineId: Int? = null): String =
            "activity_detail/$borrowingId?fineId=${fineId ?: -1}"
    }
    data object Profile : Screen("profile")
    data object EditProfile : Screen("edit_profile")
    data object Settings : Screen("settings")
    /** R14: pengajuan keanggotaan perpustakaan dari aplikasi. */
    data object MembershipApplication : Screen("membership_application")
    data object Help : Screen("help")
    data object About : Screen("about")
    data object BookDetail : Screen("book_detail/{bookId}") {
        fun createRoute(bookId: String) = "book_detail/$bookId"
    }
    data object Notification : Screen("notification")
    data object QRScanner : Screen("qr_scanner?mode={mode}&expectedBookId={expectedBookId}&bookTitle={bookTitle}") {
        fun createRoute(
            mode: ScanMode = ScanMode.CHECK_BOOK,
            expectedBookId: Int? = null,
            bookTitle: String? = null
        ): String {
            val title = bookTitle?.let { android.net.Uri.encode(it) } ?: ""
            return "qr_scanner?mode=${mode.name}&expectedBookId=${expectedBookId ?: -1}&bookTitle=$title"
        }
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

    // ==================== SOCIAL READING (PHASE 1) ====================
    data object SocialRelationships : Screen("social/relationships")
    data object NotificationPreferences : Screen("settings/notifications")
    data object SecuritySettings : Screen("settings/security")
    data object SocialEditProfile : Screen("social/profile/edit")
    data object SocialPrivacy : Screen("social/privacy")
    data object SocialModeration : Screen("social/moderation")
    data object SocialSearch : Screen("social/search")
    data object SocialCollection : Screen("social/collection")
    data object SocialLists : Screen("social/lists")
    data object ReadingListDetail : Screen("social/lists/{listKey}") {
        fun createRoute(key: String) = "social/lists/${android.net.Uri.encode(key)}"
    }
    data object ReadingListAddBooks : Screen("social/lists/{listKey}/add-books") {
        fun createRoute(key: String) = "social/lists/${android.net.Uri.encode(key)}/add-books"
    }
    data object SocialFollowRequests : Screen("social/requests")
    data object SocialBlockedUsers : Screen("social/blocks")
    data object SocialMutedUsers : Screen("social/mutes")
    data object PublicProfile : Screen("social/u/{username}") {
        fun createRoute(username: String) = "social/u/${android.net.Uri.encode(username)}"
    }
    data object SocialFollowers : Screen("social/followers/{username}?own={own}") {
        fun createRoute(username: String, own: Boolean = false) =
            "social/followers/${android.net.Uri.encode(username)}?own=$own"
    }
    data object SocialFollowing : Screen("social/following/{username}?own={own}") {
        fun createRoute(username: String, own: Boolean = false) =
            "social/following/${android.net.Uri.encode(username)}?own=$own"
    }
}

@Composable
fun PinjamInNavigation(
    authViewModel: AuthViewModel,
    openNotificationsOnStart: Boolean = false,
    pendingNotificationId: Int? = null,
    navController: NavHostController = rememberNavController()
) {
    val authGate by authViewModel.authGate.collectAsState()
    val isAuthenticated by authViewModel.isAuthenticated.collectAsState()

    // ==================== GERBANG SESI ====================
    // Aplikasi hanya boleh masuk Beranda setelah token tersimpan dipastikan
    // masih berlaku. Sebelum itu tampilkan layar tunggu, bukan Beranda.
    if (authGate == AuthGate.CHECKING) {
        SessionCheckScreen()
        return
    }

    val startDestination = when (authGate) {
        AuthGate.AUTHENTICATED -> Screen.Home.route
        else -> Screen.Login.route
    }
    
    // Handle auth state changes for logout - navigate to login when no longer authenticated
    val authRoutes = setOf(
        Screen.Login.route,
        Screen.Register.route,
        Screen.ForgotPassword.route,
        Screen.VerifyEmail.route,
        Screen.VerifyResetOtp.route,
        Screen.ResetPassword.route
    )

    LaunchedEffect(isAuthenticated) {
        if (!isAuthenticated) {
            val currentRoute = navController.currentDestination?.route
            if (currentRoute != null && currentRoute !in authRoutes) {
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
        Screen.Notification.route,
        Screen.History.route,
        Screen.Profile.route
    )
    
    val showBottomNav = currentRoute in bottomNavRoutes

    // Tombol "Scan buku" hanya di lima tab utama. Halaman detail buku dan semua
    // sub-halaman lain tidak menampilkannya agar konten tidak tertutup.
    val showScanFab = isAuthenticated && showBottomNav

    // ViewModel notifikasi di-hosting di level Nav agar badge navbar
    // dan layar Notifikasi berbagi state yang sama.
    val notificationViewModel: NotificationViewModel = viewModel()

    Scaffold(
        floatingActionButton = {
            androidx.compose.animation.AnimatedVisibility(
                visible = showScanFab,
                enter = androidx.compose.animation.fadeIn() +
                    androidx.compose.animation.scaleIn(initialScale = 0.85f),
                exit = androidx.compose.animation.fadeOut() +
                    androidx.compose.animation.scaleOut(targetScale = 0.85f)
            ) {
                com.pinjaminperpus.mobile_android.ui.components.ScanBookFab(
                    onClick = {
                        navController.navigate(
                            Screen.QRScanner.createRoute(mode = ScanMode.CHECK_BOOK)
                        ) {
                            launchSingleTop = true
                        }
                    }
                )
            }
        },
        bottomBar = {
            if (showBottomNav) {
                PinjamInBottomNavBar(
                    currentRoute = currentRoute ?: Screen.Home.route,
                    unreadNotificationCount = notificationViewModel.unreadCount.collectAsState().value,
                    onItemClick = { item ->
                        val route = when (item) {
                            BottomNavItem.Home -> Screen.Home.route
                            BottomNavItem.Explore -> Screen.Catalog.route
                            BottomNavItem.Notifications -> Screen.Notification.route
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
                    onForgotPasswordClick = {
                        navController.navigate(Screen.ForgotPassword.route)
                    },
                    onVerificationRequired = { email ->
                        navController.navigate(Screen.VerifyEmail.createRoute(email))
                    }
                )
            }

            // Register Screen
            composable(Screen.Register.route) {
                RegisterScreen(
                    authViewModel = authViewModel,
                    onRegisterSuccess = { email ->
                        navController.navigate(Screen.VerifyEmail.createRoute(email))
                    },
                    onBackClick = {
                        navController.popBackStack()
                    },
                    onLoginClick = {
                        navController.popBackStack()
                    }
                )
            }

            // Verify Email OTP Screen
            composable(
                route = Screen.VerifyEmail.route,
                arguments = listOf(
                    navArgument("email") {
                        type = NavType.StringType
                    }
                )
            ) { backStackEntry ->
                val emailArg = backStackEntry.arguments?.getString("email").orEmpty()
                val email = android.net.Uri.decode(emailArg)
                VerifyEmailScreen(
                    email = email,
                    authViewModel = authViewModel,
                    onVerificationSuccess = {
                        navController.navigate(Screen.Home.route) {
                            popUpTo(Screen.Login.route) { inclusive = true }
                        }
                    },
                    onBackClick = {
                        navController.popBackStack()
                    }
                )
            }

            // Forgot Password Screen
            composable(Screen.ForgotPassword.route) {
                ForgotPasswordScreen(
                    authViewModel = authViewModel,
                    onOtpSent = { email ->
                        navController.navigate(Screen.VerifyResetOtp.createRoute(email))
                    },
                    onBackClick = {
                        navController.popBackStack()
                    }
                )
            }

            // Verify Reset Password OTP Screen
            composable(
                route = Screen.VerifyResetOtp.route,
                arguments = listOf(
                    navArgument("email") {
                        type = NavType.StringType
                    }
                )
            ) { backStackEntry ->
                val emailArg = backStackEntry.arguments?.getString("email").orEmpty()
                val email = android.net.Uri.decode(emailArg)
                VerifyResetOtpScreen(
                    email = email,
                    authViewModel = authViewModel,
                    onOtpVerified = { resetToken ->
                        navController.navigate(Screen.ResetPassword.createRoute(email, resetToken))
                    },
                    onBackClick = {
                        navController.popBackStack()
                    }
                )
            }

            // Reset Password Screen
            composable(
                route = Screen.ResetPassword.route,
                arguments = listOf(
                    navArgument("email") {
                        type = NavType.StringType
                    },
                    navArgument("resetToken") {
                        type = NavType.StringType
                    }
                )
            ) { backStackEntry ->
                val emailArg = backStackEntry.arguments?.getString("email").orEmpty()
                val email = android.net.Uri.decode(emailArg)
                val tokenArg = backStackEntry.arguments?.getString("resetToken").orEmpty()
                val resetToken = android.net.Uri.decode(tokenArg)
                ResetPasswordScreen(
                    email = email,
                    resetToken = resetToken,
                    authViewModel = authViewModel,
                    onResetSuccess = {
                        navController.navigate(Screen.Login.route) {
                            popUpTo(Screen.Login.route) { inclusive = true }
                        }
                    },
                    onBackClick = {
                        navController.popBackStack()
                    }
                )
            }
            
            // Home Screen — desain "Home 393×852" (banner, grid kategori, 4 rak buku)
            composable(Screen.Home.route) {
                HomeScreen(
                    onBookClick = { bookId ->
                        navController.navigate(Screen.BookDetail.createRoute(bookId.toString()))
                    },
                    onNotificationClick = { navController.navigate(Screen.Notification.route) },
                    onProfileClick = {
                        navController.navigate(Screen.Profile.route) {
                            popUpTo(Screen.Home.route) { saveState = true }
                            launchSingleTop = true
                            restoreState = true
                        }
                    },
                    onSearchClick = { navController.navigate(Screen.Catalog.route) },
                    onOpenReaderSearch = { navController.navigate(Screen.SocialSearch.route) },
                    onSeeAllClick = { navController.navigate(Screen.Catalog.route) },
                    onForYouSeeAll = {
                        navController.navigate(Screen.CatalogByCategory.createRoute(mode = "for-you"))
                    },
                    onNewArrivalsSeeAll = {
                        navController.navigate(Screen.CatalogByCategory.createRoute(sort = "NEWEST"))
                    },
                    onPopularSeeAll = {
                        navController.navigate(Screen.CatalogByCategory.createRoute(sort = "MOST_BORROWED"))
                    },
                    onCategoryClick = { category ->
                        navController.navigate(
                            Screen.CatalogByCategory.createRoute(category.id, category.name)
                        )
                    },
                    onOpenCollection = { navController.navigate(Screen.SocialCollection.route) },
                    onOpenCategoryGrid = { navController.navigate(Screen.Catalog.route) }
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
                    onOpenReader = { username ->
                        navController.navigate(Screen.PublicProfile.createRoute(username))
                    },
                    onNotificationClick = {
                        navController.navigate(Screen.Notification.route)
                    },
                    onQrScanClick = {
                        navController.navigate(Screen.QRScanner.createRoute())
                    },
                    onOpenCollection = { slug ->
                        navController.navigate(Screen.ReadingListDetail.createRoute(slug))
                    }
                )
            }

            // Katalog dengan kategori terpilih (dari grid kategori Beranda)
            composable(
                route = Screen.CatalogByCategory.route,
                arguments = listOf(
                    androidx.navigation.navArgument("categoryId") { type = androidx.navigation.NavType.IntType; defaultValue = 0 },
                    androidx.navigation.navArgument("categoryName") { type = androidx.navigation.NavType.StringType; defaultValue = "" },
                    androidx.navigation.navArgument("sort") { type = androidx.navigation.NavType.StringType; defaultValue = "" },
                    androidx.navigation.navArgument("mode") { type = androidx.navigation.NavType.StringType; defaultValue = "" }
                )
            ) { backStackEntry ->
                val catalogViewModel: CatalogViewModel = viewModel()
                val categoryId = backStackEntry.arguments?.getInt("categoryId") ?: 0
                val categoryName = backStackEntry.arguments?.getString("categoryName").orEmpty()
                val sortKey = backStackEntry.arguments?.getString("sort").orEmpty()
                val mode = backStackEntry.arguments?.getString("mode").orEmpty()
                CatalogScreen(
                    catalogViewModel = catalogViewModel,
                    onBookClick = { bookId ->
                        navController.navigate(Screen.BookDetail.createRoute(bookId))
                    },
                    onOpenReader = { username ->
                        navController.navigate(Screen.PublicProfile.createRoute(username))
                    },
                    onNotificationClick = {
                        navController.navigate(Screen.Notification.route)
                    },
                    onQrScanClick = {
                        navController.navigate(Screen.QRScanner.createRoute())
                    },
                    onOpenCollection = { slug ->
                        navController.navigate(Screen.ReadingListDetail.createRoute(slug))
                    },
                    initialCategoryId = categoryId.takeIf { it > 0 },
                    initialCategoryName = categoryName.takeIf { it.isNotBlank() },
                    initialSortKey = sortKey.takeIf { it.isNotBlank() },
                    initialMode = mode.takeIf { it.isNotBlank() }
                )
            }
            
            // Aktivitas Screen (dulu: Riwayat)
            composable(Screen.History.route) {
                val borrowingViewModel: BorrowingViewModel = viewModel()
                ActivityScreen(
                    authViewModel = authViewModel,
                    borrowingViewModel = borrowingViewModel,
                    unreadNotifications = notificationViewModel.unreadCount.collectAsState().value,
                    onNotificationClick = {
                        navController.navigate(Screen.Notification.route)
                    },
                    onOpenDetail = { borrowingId ->
                        navController.navigate(Screen.ActivityDetail.createRoute(borrowingId))
                    },
                    onOpenFinePayment = { borrowingId ->
                        navController.navigate(Screen.FinePayment.createRoute(borrowingId))
                    },
                    onOpenMembership = {
                        navController.navigate(Screen.Profile.route) {
                            popUpTo(Screen.Home.route) { saveState = true }
                            launchSingleTop = true
                            restoreState = true
                        }
                    },
                    onQrScanClick = {
                        navController.navigate(Screen.QRScanner.createRoute())
                    }
                )
            }

            // Detail satu transaksi Aktivitas (peminjaman / denda)
            composable(
                route = Screen.ActivityDetail.route,
                arguments = listOf(
                    navArgument("borrowingId") { type = NavType.IntType },
                    navArgument("fineId") { type = NavType.IntType; defaultValue = -1 }
                )
            ) { backStackEntry ->
                val borrowingId = backStackEntry.arguments?.getInt("borrowingId") ?: 0
                val fineId = backStackEntry.arguments?.getInt("fineId")?.takeIf { it > 0 }
                val borrowingViewModel: BorrowingViewModel = viewModel()
                ActivityDetailScreen(
                    borrowingId = borrowingId,
                    fineId = fineId,
                    borrowingViewModel = borrowingViewModel,
                    onBack = { navController.popBackStack() },
                    onOpenFinePayment = { id ->
                        navController.navigate(Screen.FinePayment.createRoute(id))
                    }
                )
            }
            
            // Profile Screen — desain "Profil Saya" (profil sosial + 3 tab)
            composable(Screen.Profile.route) {
                ProfileScreen(
                    onOpenSettings = { navController.navigate(Screen.Settings.route) },
                    onEditProfile = { navController.navigate(Screen.SocialEditProfile.route) },
                    onOpenFollowers = { username ->
                        navController.navigate(Screen.SocialFollowers.createRoute(username, own = true))
                    },
                    onOpenFollowing = { username ->
                        navController.navigate(Screen.SocialFollowing.createRoute(username, own = true))
                    },
                    onOpenBook = { bookId ->
                        navController.navigate(Screen.BookDetail.createRoute(bookId.toString()))
                    },
                    onOpenLists = { navController.navigate(Screen.SocialLists.route) },
                    onOpenList = { slug -> navController.navigate(Screen.ReadingListDetail.createRoute(slug)) },
                    onOpenExplore = { navController.navigate(Screen.Catalog.route) },
                    onOpenModeration = { navController.navigate(Screen.SocialModeration.route) },
                    onOpenSearch = { navController.navigate(Screen.SocialSearch.route) }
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
                SettingsScreen(
                    onBackClick = { navController.popBackStack() },
                    onEditProfile = { navController.navigate(Screen.SocialEditProfile.route) },
                    onManageRelationships = { navController.navigate(Screen.SocialRelationships.route) },
                    onNotifications = { navController.navigate(Screen.NotificationPreferences.route) },
                    onSecurity = { navController.navigate(Screen.SecuritySettings.route) },
                    onMembership = { navController.navigate(Screen.MembershipApplication.route) },
                    onAbout = { navController.navigate(Screen.About.route) },
                    onLogout = {
                        authViewModel.logout()
                        navController.navigate(Screen.Login.route) {
                            popUpTo(0) { inclusive = true }
                        }
                    }
                )
            }

            composable(Screen.MembershipApplication.route) {
                MembershipApplicationScreen(
                    onBackClick = { navController.popBackStack() }
                )
            }

            composable(Screen.SocialRelationships.route) {
                ManageRelationshipsScreen(
                    onBack = { navController.popBackStack() },
                    onOpenFollowers = {
                        navController.navigate(
                            Screen.SocialFollowers.createRoute(
                                SocialSessionStore.username ?: "me",
                                own = true
                            )
                        )
                    }
                )
            }

            composable(Screen.NotificationPreferences.route) {
                NotificationPreferencesScreen(onBack = { navController.popBackStack() })
            }

            composable(Screen.SecuritySettings.route) {
                SecurityScreen(
                    onBack = { navController.popBackStack() },
                    authViewModel = authViewModel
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

            // ==================== SOCIAL READING (PHASE 1) ====================
            composable(Screen.SocialCollection.route) {
                CollectionScreen(
                    onBack = { navController.popBackStack() },
                    onOpenBook = { bookId ->
                        navController.navigate(Screen.BookDetail.createRoute(bookId.toString()))
                    }
                )
            }

            composable(Screen.SocialLists.route) {
                ReadingListsScreen(
                    onBack = { navController.popBackStack() },
                    onOpenList = { key ->
                        navController.navigate(Screen.ReadingListDetail.createRoute(key))
                    }
                )
            }

            composable(
                route = Screen.ReadingListDetail.route,
                arguments = listOf(navArgument("listKey") { type = NavType.StringType })
            ) { backStackEntry ->
                val key = backStackEntry.arguments?.getString("listKey") ?: ""
                ReadingListDetailScreen(
                    listKey = key,
                    onBack = { navController.popBackStack() },
                    onOpenBook = { bookId ->
                        navController.navigate(Screen.BookDetail.createRoute(bookId.toString()))
                    },
                    onAddBooks = {
                        navController.navigate(Screen.ReadingListAddBooks.createRoute(key))
                    }
                )
            }

            composable(
                route = Screen.ReadingListAddBooks.route,
                arguments = listOf(navArgument("listKey") { type = NavType.StringType })
            ) { backStackEntry ->
                val key = backStackEntry.arguments?.getString("listKey") ?: ""
                BookPickerScreen(
                    listKey = key,
                    onBack = { navController.popBackStack() }
                )
            }

            // Pencarian pembaca — terbuka untuk akun tamu maupun anggota aktif.
            composable(Screen.SocialSearch.route) {
                SocialSearchScreen(
                    onBack = { navController.popBackStack() },
                    onOpenProfile = { username ->
                        navController.navigate(Screen.PublicProfile.createRoute(username))
                    },
                    onOpenMembership = {
                        navController.navigate(Screen.Profile.route) {
                            popUpTo(Screen.Home.route) { saveState = true }
                            launchSingleTop = true
                            restoreState = true
                        }
                    }
                )
            }

            composable(Screen.SocialEditProfile.route) {
                SocialEditProfileScreen(onBack = { navController.popBackStack() })
            }

            composable(Screen.SocialModeration.route) {
                val moderationViewModel: ModerationStatusViewModel = viewModel(
                    factory = ModerationStatusViewModel.factory(LocalContext.current.applicationContext as android.app.Application)
                )

                ModerationStatusScreen(
                    viewModel = moderationViewModel,
                    onBack = { navController.popBackStack() }
                )
            }

            composable(Screen.SocialPrivacy.route) {
                PrivacySettingsScreen(onBack = { navController.popBackStack() })
            }

            composable(Screen.SocialFollowRequests.route) {
                SocialUserListScreen(
                    kind = SocialListKind.REQUESTS,
                    username = "me",
                    title = "Permintaan Mengikuti",
                    showRemoveFollower = false,
                    onBack = { navController.popBackStack() },
                    onOpenProfile = { username ->
                        navController.navigate(Screen.PublicProfile.createRoute(username))
                    }
                )
            }

            composable(Screen.SocialBlockedUsers.route) {
                SocialUserListScreen(
                    kind = SocialListKind.BLOCKS,
                    username = "me",
                    title = "Pengguna Diblokir",
                    showRemoveFollower = false,
                    onBack = { navController.popBackStack() },
                    onOpenProfile = { username ->
                        navController.navigate(Screen.PublicProfile.createRoute(username))
                    }
                )
            }

            composable(Screen.SocialMutedUsers.route) {
                SocialUserListScreen(
                    kind = SocialListKind.MUTES,
                    username = "me",
                    title = "Pengguna Di-mute",
                    showRemoveFollower = false,
                    onBack = { navController.popBackStack() },
                    onOpenProfile = { username ->
                        navController.navigate(Screen.PublicProfile.createRoute(username))
                    }
                )
            }

            composable(
                route = Screen.PublicProfile.route,
                arguments = listOf(navArgument("username") { type = NavType.StringType })
            ) { backStackEntry ->
                val username = backStackEntry.arguments?.getString("username") ?: ""
                PublicProfileScreen(
                    username = username,
                    onBack = { navController.popBackStack() },
                    onEditProfile = { navController.navigate(Screen.SocialEditProfile.route) },
                    onFollowers = { owner ->
                        navController.navigate(Screen.SocialFollowers.createRoute(owner))
                    },
                    onFollowing = { owner ->
                        navController.navigate(Screen.SocialFollowing.createRoute(owner))
                    },
                    onBlocked = { navController.popBackStack() },
                    onOpenBook = { bookId ->
                        navController.navigate(Screen.BookDetail.createRoute(bookId.toString()))
                    }
                )
            }

            composable(
                route = Screen.SocialFollowers.route,
                arguments = listOf(
                    navArgument("username") { type = NavType.StringType },
                    navArgument("own") { type = NavType.BoolType; defaultValue = false }
                )
            ) { backStackEntry ->
                val username = backStackEntry.arguments?.getString("username") ?: ""
                val own = backStackEntry.arguments?.getBoolean("own") ?: false
                SocialUserListScreen(
                    kind = SocialListKind.FOLLOWERS,
                    username = username,
                    title = "Pengikut",
                    showRemoveFollower = own,
                    onBack = { navController.popBackStack() },
                    onOpenProfile = { target ->
                        navController.navigate(Screen.PublicProfile.createRoute(target))
                    }
                )
            }

            composable(
                route = Screen.SocialFollowing.route,
                arguments = listOf(
                    navArgument("username") { type = NavType.StringType },
                    navArgument("own") { type = NavType.BoolType; defaultValue = false }
                )
            ) { backStackEntry ->
                val username = backStackEntry.arguments?.getString("username") ?: ""
                SocialUserListScreen(
                    kind = SocialListKind.FOLLOWING,
                    username = username,
                    title = "Mengikuti",
                    showRemoveFollower = false,
                    onBack = { navController.popBackStack() },
                    onOpenProfile = { target ->
                        navController.navigate(Screen.PublicProfile.createRoute(target))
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
                    },
                    onOpenLogin = {
                        navController.navigate(Screen.Login.route)
                    },
                    onOpenMembership = {
                        navController.navigate(Screen.Profile.route) {
                            launchSingleTop = true
                        }
                    },
                    onOpenReaderProfile = { username ->
                        navController.navigate(Screen.PublicProfile.createRoute(username))
                    },
                    onOpenBook = { id ->
                        navController.navigate(Screen.BookDetail.createRoute(id.toString()))
                    },
                    onAuthorClick = {
                        navController.navigate(Screen.Catalog.route) {
                            popUpTo(Screen.Home.route) { saveState = true }
                            launchSingleTop = true
                            restoreState = true
                        }
                    },
                    onRequestBorrowScan = { bookIdToScan, title ->
                        // Peminjaman wajib lewat scan QR eksemplar agar unit fisik
                        // yang diambil tercatat di transaksi.
                        navController.navigate(
                            Screen.QRScanner.createRoute(
                                mode = ScanMode.REQUEST_BORROW,
                                expectedBookId = bookIdToScan,
                                bookTitle = title
                            )
                        )
                    }
                )
            }

            // Notification Screen
            composable(Screen.Notification.route) {
                NotificationScreen(
                    notificationViewModel = notificationViewModel,
                    onBackClick = {
                        navController.popBackStack()
                    },
                    showBack = false,
                    onOpenSettings = {
                        navController.navigate(Screen.NotificationPreferences.route)
                    },
                    pendingNotificationId = pendingNotificationId,
                    onOpenDeepLink = { link ->
                        when {
                            // Permintaan follow dari notifikasi komunitas.
                            link.startsWith("pinjamin://profiles/me/followers") -> {
                                navController.navigate(Screen.SocialFollowRequests.route)
                            }

                            link.startsWith("pinjamin://profiles/") -> {
                                val username = link.removePrefix("pinjamin://profiles/")
                                    .substringBefore('/')
                                if (username.isNotBlank() && username != "me") {
                                    navController.navigate(Screen.PublicProfile.createRoute(username))
                                }
                            }

                            // Backend mengirim dua bentuk: `book/{id}` (sirkulasi)
                            // dan `books/{id}/comments/{id}` (komunitas).
                            link.startsWith("pinjamin://books/") || link.startsWith("pinjamin://book/") -> {
                                val bookId = link
                                    .removePrefix("pinjamin://books/")
                                    .removePrefix("pinjamin://book/")
                                    .substringBefore('/')
                                    .toIntOrNull()
                                if (bookId != null) {
                                    navController.navigate(Screen.BookDetail.createRoute(bookId.toString()))
                                }
                            }

                            link.startsWith("pinjamin://borrowing/") -> {
                                navController.navigate(Screen.History.route) {
                                    popUpTo(Screen.Home.route) { saveState = true }
                                    launchSingleTop = true
                                    restoreState = true
                                }
                            }

                            link.startsWith("pinjamin://lists/") -> {
                                val slug = link.removePrefix("pinjamin://lists/").trim('/')
                                if (slug.isNotBlank()) {
                                    navController.navigate(Screen.ReadingListDetail.createRoute(slug))
                                }
                            }
                        }
                    }
                )
            }
            
            // QR Scanner Screen
            composable(
                route = Screen.QRScanner.route,
                arguments = listOf(
                    navArgument("mode") {
                        type = NavType.StringType
                        defaultValue = ScanMode.CHECK_BOOK.name
                    },
                    navArgument("expectedBookId") {
                        type = NavType.IntType
                        defaultValue = -1
                    },
                    navArgument("bookTitle") {
                        type = NavType.StringType
                        defaultValue = ""
                    }
                )
            ) { backStackEntry ->
                val modeString = backStackEntry.arguments?.getString("mode") ?: ScanMode.CHECK_BOOK.name
                val expectedBookId = backStackEntry.arguments?.getInt("expectedBookId") ?: -1
                val lockedBookTitle = backStackEntry.arguments?.getString("bookTitle")?.takeIf { it.isNotBlank() }
                // AND-NAV01: versi lama bisa mengirim ?mode=LOGIN / EXTEND → fallback tanpa crash
                var mode by remember {
                    mutableStateOf(runCatching { ScanMode.valueOf(modeString) }.getOrDefault(ScanMode.CHECK_BOOK))
                }
                val qrScannerViewModel: QrScannerViewModel = viewModel()
                LaunchedEffect(expectedBookId) {
                    qrScannerViewModel.setExpectedBook(expectedBookId.takeIf { it > 0 })
                }
                val isProcessing by qrScannerViewModel.isProcessing.collectAsState()
                val scanResult by qrScannerViewModel.scanResult.collectAsState()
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
                    onOpenBook = { bookId ->
                        qrScannerViewModel.dismissResult()
                        navController.popBackStack()
                        navController.navigate(Screen.BookDetail.createRoute(bookId.toString()))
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
                    },
                    lockedBookTitle = if (expectedBookId > 0) lockedBookTitle ?: "" else null
                )
            }
        }
    }
}

/**
 * Layar tunggu selama sesi tersimpan diverifikasi (token → GET profile).
 *
 * Tanpa layar ini, NavHost sempat dibuat dengan start destination yang salah
 * (Beranda walau belum login) lalu terpaksa berpindah-pindah rute.
 */
@Composable
private fun SessionCheckScreen() {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .padding(32.dp),
        contentAlignment = Alignment.Center
    ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.Center
        ) {
            Text(
                text = "PinjamIn Perpus",
                style = MaterialTheme.typography.headlineSmall,
                fontWeight = FontWeight.Bold,
                color = MaterialTheme.colorScheme.primary
            )
            Text(
                text = "Memeriksa sesi…",
                fontSize = 13.sp,
                color = MaterialTheme.colorScheme.onSurfaceVariant
            )
            Spacer(Modifier.height(20.dp))
            CircularProgressIndicator(
                modifier = Modifier.height(28.dp),
                color = MaterialTheme.colorScheme.primary
            )
        }
    }
}
