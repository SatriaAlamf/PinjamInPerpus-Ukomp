# ============================================================================
# API Test Script untuk PinjamIn Perpus
# Jalankan: powershell -ExecutionPolicy Bypass -File tests/api_test.ps1
# Pastikan Laravel server sudah berjalan: php artisan serve
# ============================================================================

$baseUrl = "http://127.0.0.1:8000/api"
$staffToken = ""
$memberToken = ""

# Colors for output
function Write-Success { param($msg) Write-Host "[OK] $msg" -ForegroundColor Green }
function Write-Fail { param($msg) Write-Host "[FAIL] $msg" -ForegroundColor Red }
function Write-Info { param($msg) Write-Host "[INFO] $msg" -ForegroundColor Cyan }
function Write-Section { param($msg) Write-Host "`n========== $msg ==========" -ForegroundColor Yellow }

# Helper function for API calls
function Test-API {
    param(
        [string]$Method,
        [string]$Endpoint,
        [hashtable]$Body = @{},
        [string]$Token = "",
        [string]$Description
    )
    
    $headers = @{
        "Accept" = "application/json"
        "Content-Type" = "application/json"
    }
    
    if ($Token) {
        $headers["Authorization"] = "Bearer $Token"
    }
    
    try {
        $uri = "$baseUrl$Endpoint"
        $bodyJson = $Body | ConvertTo-Json
        
        if ($Method -eq "GET") {
            $response = Invoke-RestMethod -Uri $uri -Method $Method -Headers $headers -ErrorAction Stop
        } else {
            $response = Invoke-RestMethod -Uri $uri -Method $Method -Headers $headers -Body $bodyJson -ErrorAction Stop
        }
        
        Write-Success "$Description"
        return $response
    }
    catch {
        $statusCode = $_.Exception.Response.StatusCode.value__
        Write-Fail "$Description (HTTP $statusCode)"
        if ($_.ErrorDetails.Message) {
            $errorBody = $_.ErrorDetails.Message | ConvertFrom-Json
            Write-Host "   Error: $($errorBody.message)" -ForegroundColor DarkRed
        }
        return $null
    }
}

# ============================================================================
Write-Section "1. HEALTH CHECK"
# ============================================================================
$health = Test-API -Method "GET" -Endpoint "/health" -Description "Health Check"
if ($health) {
    Write-Info "Status: $($health.status), Version: $($health.version)"
}

# ============================================================================
Write-Section "2. PUBLIC ENDPOINTS"
# ============================================================================

# Categories
$categories = Test-API -Method "GET" -Endpoint "/categories" -Description "Get All Categories"
if ($categories) {
    Write-Info "Total categories: $($categories.data.Count)"
}

# Books
$books = Test-API -Method "GET" -Endpoint "/books" -Description "Get All Books"
if ($books) {
    Write-Info "Total books: $($books.data.data.Count)"
}

# Popular Books
Test-API -Method "GET" -Endpoint "/books/popular" -Description "Get Popular Books"

# New Arrivals
Test-API -Method "GET" -Endpoint "/books/new-arrivals" -Description "Get New Arrivals"

# Library Info
$libraryInfo = Test-API -Method "GET" -Endpoint "/library-info" -Description "Get Library Info"
if ($libraryInfo) {
    Write-Info "Library: $($libraryInfo.data.library_name)"
}

# Active Banners
Test-API -Method "GET" -Endpoint "/banners/active" -Description "Get Active Banners"

# ============================================================================
Write-Section "3. STAFF AUTHENTICATION"
# ============================================================================

# Login Staff
$loginBody = @{
    email = "admin@perpus.com"
    password = "password123"
}
$staffLogin = Test-API -Method "POST" -Endpoint "/staff/login" -Body $loginBody -Description "Staff Login"
if ($staffLogin) {
    $staffToken = $staffLogin.data.token
    Write-Info "Token received: $($staffToken.Substring(0, [Math]::Min(20, $staffToken.Length)))..."
}

# Staff Profile
if ($staffToken) {
    $staffProfile = Test-API -Method "GET" -Endpoint "/staff/profile" -Token $staffToken -Description "Get Staff Profile"
    if ($staffProfile) {
        Write-Info "Logged in as: $($staffProfile.data.name) ($($staffProfile.data.role))"
    }
}

# ============================================================================
Write-Section "4. MEMBER (MOBILE) AUTHENTICATION"
# ============================================================================

# Register Member (baru)
$registerBody = @{
    name = "Test User"
    email = "testuser@test.com"
    password = "password123"
    password_confirmation = "password123"
    phone = "081999888777"
    address = "Jl. Test No. 123, Jakarta"
    type = "Mahasiswa"
}
Test-API -Method "POST" -Endpoint "/member/register" -Body $registerBody -Description "Member Register (new)"

# Login Member (existing)
$memberLoginBody = @{
    email = "mahasiswa@test.com"
    password = "password123"
}
$memberLogin = Test-API -Method "POST" -Endpoint "/member/login" -Body $memberLoginBody -Description "Member Login"
if ($memberLogin) {
    $memberToken = $memberLogin.data.token
    Write-Info "Token received: $($memberToken.Substring(0, [Math]::Min(20, $memberToken.Length)))..."
}

# Member Profile
if ($memberToken) {
    $memberProfile = Test-API -Method "GET" -Endpoint "/member/profile" -Token $memberToken -Description "Get Member Profile"
    if ($memberProfile) {
        Write-Info "Logged in as: $($memberProfile.data.name) ($($memberProfile.data.type))"
    }
}

# ============================================================================
Write-Section "5. STAFF DASHBOARD & REPORTS"
# ============================================================================

if ($staffToken) {
    Test-API -Method "GET" -Endpoint "/dashboard" -Token $staffToken -Description "Get Dashboard Stats"
    Test-API -Method "GET" -Endpoint "/dashboard/borrowing-chart" -Token $staffToken -Description "Get Borrowing Chart"
    Test-API -Method "GET" -Endpoint "/dashboard/popular-books" -Token $staffToken -Description "Get Popular Books (Dashboard)"
    Test-API -Method "GET" -Endpoint "/dashboard/active-members" -Token $staffToken -Description "Get Active Members"
}

# ============================================================================
Write-Section "6. MEMBERS MANAGEMENT (STAFF)"
# ============================================================================

if ($staffToken) {
    $members = Test-API -Method "GET" -Endpoint "/members" -Token $staffToken -Description "Get All Members"
    if ($members) {
        Write-Info "Total members: $($members.data.total)"
    }
    
    Test-API -Method "GET" -Endpoint "/members/pending" -Token $staffToken -Description "Get Pending Members"
    Test-API -Method "GET" -Endpoint "/members/1" -Token $staffToken -Description "Get Member Detail"
}

# ============================================================================
Write-Section "7. BOOKS MANAGEMENT (STAFF)"
# ============================================================================

if ($staffToken) {
    # Create Book
    $newBook = @{
        title = "Test Book API"
        author = "Test Author"
        publisher = "Test Publisher"
        publish_year = 2024
        isbn = "9781234567890"
        category_id = 1
        stock = 10
        pages = 200
        description = "Buku test dari API"
    }
    $createdBook = Test-API -Method "POST" -Endpoint "/books" -Body $newBook -Token $staffToken -Description "Create New Book"
    
    if ($createdBook) {
        $bookId = $createdBook.data.id
        Write-Info "Created book ID: $bookId"
        
        # Update Book
        $updateBook = @{
            title = "Test Book API (Updated)"
            author = "Test Author"
            publisher = "Test Publisher"
            publish_year = 2024
            isbn = "9781234567890"
            category_id = 1
            stock = 15
            pages = 250
            description = "Buku test dari API - Updated"
        }
        Test-API -Method "PUT" -Endpoint "/books/$bookId" -Body $updateBook -Token $staffToken -Description "Update Book"
        
        # Delete Book
        Test-API -Method "DELETE" -Endpoint "/books/$bookId" -Token $staffToken -Description "Delete Book"
    }
}

# ============================================================================
Write-Section "8. CATEGORIES MANAGEMENT (STAFF)"
# ============================================================================

if ($staffToken) {
    # Create Category
    $newCategory = @{
        name = "Test Category"
        description = "Kategori untuk testing"
    }
    $createdCategory = Test-API -Method "POST" -Endpoint "/categories" -Body $newCategory -Token $staffToken -Description "Create New Category"
    
    if ($createdCategory) {
        $categoryId = $createdCategory.data.id
        Write-Info "Created category ID: $categoryId"
        
        # Update Category
        $updateCategory = @{
            name = "Test Category (Updated)"
            description = "Kategori untuk testing - Updated"
        }
        Test-API -Method "PUT" -Endpoint "/categories/$categoryId" -Body $updateCategory -Token $staffToken -Description "Update Category"
        
        # Delete Category
        Test-API -Method "DELETE" -Endpoint "/categories/$categoryId" -Token $staffToken -Description "Delete Category"
    }
}

# ============================================================================
Write-Section "9. BORROWINGS MANAGEMENT (STAFF)"
# ============================================================================

if ($staffToken) {
    $borrowings = Test-API -Method "GET" -Endpoint "/borrowings" -Token $staffToken -Description "Get All Borrowings"
    if ($borrowings) {
        Write-Info "Total borrowings: $($borrowings.data.total)"
    }
    
    Test-API -Method "GET" -Endpoint "/borrowings/active" -Token $staffToken -Description "Get Active Borrowings"
    Test-API -Method "GET" -Endpoint "/borrowings/overdue" -Token $staffToken -Description "Get Overdue Borrowings"
}

# ============================================================================
Write-Section "10. MOBILE API ENDPOINTS"
# ============================================================================

# Home
Test-API -Method "GET" -Endpoint "/mobile/home" -Description "Mobile Home"

# Catalog
Test-API -Method "GET" -Endpoint "/mobile/catalog/categories" -Description "Mobile Catalog Categories"
Test-API -Method "GET" -Endpoint "/mobile/catalog/popular" -Description "Mobile Popular Books"
Test-API -Method "GET" -Endpoint "/mobile/catalog/new-arrivals" -Description "Mobile New Arrivals"
Test-API -Method "GET" -Endpoint "/mobile/catalog/search?q=laskar" -Description "Mobile Search Books"

if ($memberToken) {
    # Authenticated mobile routes
    Test-API -Method "GET" -Endpoint "/mobile/borrowings" -Token $memberToken -Description "Mobile My Borrowings"
    Test-API -Method "GET" -Endpoint "/mobile/borrowings/active" -Token $memberToken -Description "Mobile Active Borrowings"
    Test-API -Method "GET" -Endpoint "/mobile/borrowings/history" -Token $memberToken -Description "Mobile Borrowing History"
    Test-API -Method "GET" -Endpoint "/mobile/borrowings/statistics" -Token $memberToken -Description "Mobile Borrowing Statistics"
    
    # Notifications
    Test-API -Method "GET" -Endpoint "/mobile/notifications" -Token $memberToken -Description "Mobile Notifications"
    Test-API -Method "GET" -Endpoint "/mobile/notifications/unread-count" -Token $memberToken -Description "Mobile Unread Count"
}

# ============================================================================
Write-Section "11. EXTENSION REQUESTS (STAFF)"
# ============================================================================

if ($staffToken) {
    Test-API -Method "GET" -Endpoint "/extensions" -Token $staffToken -Description "Get All Extensions"
    Test-API -Method "GET" -Endpoint "/extensions/pending" -Token $staffToken -Description "Get Pending Extensions"
}

# ============================================================================
Write-Section "12. REVIEWS MANAGEMENT (STAFF)"
# ============================================================================

if ($staffToken) {
    Test-API -Method "GET" -Endpoint "/reviews" -Token $staffToken -Description "Get All Reviews"
    Test-API -Method "GET" -Endpoint "/reviews/reported" -Token $staffToken -Description "Get Reported Reviews"
}

# ============================================================================
Write-Section "13. REPORTS (STAFF)"
# ============================================================================

if ($staffToken) {
    Test-API -Method "GET" -Endpoint "/reports/borrowings" -Token $staffToken -Description "Borrowings Report"
    Test-API -Method "GET" -Endpoint "/reports/members" -Token $staffToken -Description "Members Report"
    Test-API -Method "GET" -Endpoint "/reports/books" -Token $staffToken -Description "Books Report"
    Test-API -Method "GET" -Endpoint "/reports/fines" -Token $staffToken -Description "Fines Report"
    Test-API -Method "GET" -Endpoint "/reports/overdue" -Token $staffToken -Description "Overdue Report"
}

# ============================================================================
Write-Section "14. LOGOUT"
# ============================================================================

if ($staffToken) {
    Test-API -Method "POST" -Endpoint "/staff/logout" -Token $staffToken -Description "Staff Logout"
}

if ($memberToken) {
    Test-API -Method "POST" -Endpoint "/member/logout" -Token $memberToken -Description "Member Logout"
}

# ============================================================================
Write-Section "TEST COMPLETED"
# ============================================================================
Write-Host "`nAPI Test completed!" -ForegroundColor Green
Write-Host "Check the results above for any failures.`n"
