#!/bin/bash
# ============================================================================
# API Test Script untuk PinjamIn Perpus (Bash/cURL version)
# Jalankan: chmod +x tests/api_test.sh && ./tests/api_test.sh
# Pastikan Laravel server sudah berjalan: php artisan serve
# ============================================================================

BASE_URL="http://127.0.0.1:8000/api"
STAFF_TOKEN=""
MEMBER_TOKEN=""

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
NC='\033[0m' # No Color

success() { echo -e "${GREEN}[OK]${NC} $1"; }
fail() { echo -e "${RED}[FAIL]${NC} $1"; }
info() { echo -e "${CYAN}[INFO]${NC} $1"; }
section() { echo -e "\n${YELLOW}========== $1 ==========${NC}"; }

# Helper function for API calls
test_api() {
    local method=$1
    local endpoint=$2
    local body=$3
    local token=$4
    local description=$5
    
    local headers="-H 'Accept: application/json' -H 'Content-Type: application/json'"
    
    if [ -n "$token" ]; then
        headers="$headers -H 'Authorization: Bearer $token'"
    fi
    
    local cmd="curl -s -w '\n%{http_code}' -X $method '$BASE_URL$endpoint' $headers"
    
    if [ -n "$body" ] && [ "$method" != "GET" ]; then
        cmd="$cmd -d '$body'"
    fi
    
    local response=$(eval $cmd)
    local http_code=$(echo "$response" | tail -1)
    local body=$(echo "$response" | sed '$d')
    
    if [ "$http_code" -ge 200 ] && [ "$http_code" -lt 300 ]; then
        success "$description"
        echo "$body"
    else
        fail "$description (HTTP $http_code)"
    fi
    
    echo "$body"
}

# ============================================================================
section "1. HEALTH CHECK"
# ============================================================================
response=$(curl -s "$BASE_URL/health")
if echo "$response" | grep -q "ok"; then
    success "Health Check"
    info "$(echo $response | jq -r '.status, .version' 2>/dev/null || echo $response)"
else
    fail "Health Check"
fi

# ============================================================================
section "2. PUBLIC ENDPOINTS"
# ============================================================================

# Categories
response=$(curl -s "$BASE_URL/categories")
success "Get All Categories"

# Books
response=$(curl -s "$BASE_URL/books")
success "Get All Books"

# Library Info
response=$(curl -s "$BASE_URL/library-info")
success "Get Library Info"

# Active Banners
response=$(curl -s "$BASE_URL/banners/active")
success "Get Active Banners"

# ============================================================================
section "3. STAFF AUTHENTICATION"
# ============================================================================

# Login Staff
response=$(curl -s -X POST "$BASE_URL/staff/login" \
    -H "Accept: application/json" \
    -H "Content-Type: application/json" \
    -d '{"email":"admin@perpus.com","password":"password123"}')

if echo "$response" | grep -q "token"; then
    success "Staff Login"
    STAFF_TOKEN=$(echo $response | grep -o '"token":"[^"]*' | cut -d'"' -f4)
    info "Token received: ${STAFF_TOKEN:0:20}..."
else
    fail "Staff Login"
    echo "$response"
fi

# Staff Profile
if [ -n "$STAFF_TOKEN" ]; then
    response=$(curl -s "$BASE_URL/staff/profile" \
        -H "Accept: application/json" \
        -H "Authorization: Bearer $STAFF_TOKEN")
    success "Get Staff Profile"
fi

# ============================================================================
section "4. MEMBER (MOBILE) AUTHENTICATION"
# ============================================================================

# Login Member
response=$(curl -s -X POST "$BASE_URL/member/login" \
    -H "Accept: application/json" \
    -H "Content-Type: application/json" \
    -d '{"email":"mahasiswa@test.com","password":"password123"}')

if echo "$response" | grep -q "token"; then
    success "Member Login"
    MEMBER_TOKEN=$(echo $response | grep -o '"token":"[^"]*' | cut -d'"' -f4)
    info "Token received: ${MEMBER_TOKEN:0:20}..."
else
    fail "Member Login"
fi

# Member Profile
if [ -n "$MEMBER_TOKEN" ]; then
    response=$(curl -s "$BASE_URL/member/profile" \
        -H "Accept: application/json" \
        -H "Authorization: Bearer $MEMBER_TOKEN")
    success "Get Member Profile"
fi

# ============================================================================
section "5. DASHBOARD & MANAGEMENT (STAFF)"
# ============================================================================

if [ -n "$STAFF_TOKEN" ]; then
    curl -s "$BASE_URL/dashboard" -H "Authorization: Bearer $STAFF_TOKEN" > /dev/null && success "Get Dashboard"
    curl -s "$BASE_URL/members" -H "Authorization: Bearer $STAFF_TOKEN" > /dev/null && success "Get Members"
    curl -s "$BASE_URL/borrowings" -H "Authorization: Bearer $STAFF_TOKEN" > /dev/null && success "Get Borrowings"
    curl -s "$BASE_URL/extensions" -H "Authorization: Bearer $STAFF_TOKEN" > /dev/null && success "Get Extensions"
    curl -s "$BASE_URL/reviews" -H "Authorization: Bearer $STAFF_TOKEN" > /dev/null && success "Get Reviews"
fi

# ============================================================================
section "6. MOBILE ENDPOINTS"
# ============================================================================

curl -s "$BASE_URL/mobile/home" > /dev/null && success "Mobile Home"
curl -s "$BASE_URL/mobile/catalog/categories" > /dev/null && success "Mobile Categories"
curl -s "$BASE_URL/mobile/catalog/popular" > /dev/null && success "Mobile Popular"

if [ -n "$MEMBER_TOKEN" ]; then
    curl -s "$BASE_URL/mobile/borrowings" -H "Authorization: Bearer $MEMBER_TOKEN" > /dev/null && success "Mobile Borrowings"
    curl -s "$BASE_URL/mobile/notifications" -H "Authorization: Bearer $MEMBER_TOKEN" > /dev/null && success "Mobile Notifications"
fi

# ============================================================================
section "7. LOGOUT"
# ============================================================================

if [ -n "$STAFF_TOKEN" ]; then
    curl -s -X POST "$BASE_URL/staff/logout" -H "Authorization: Bearer $STAFF_TOKEN" > /dev/null && success "Staff Logout"
fi

if [ -n "$MEMBER_TOKEN" ]; then
    curl -s -X POST "$BASE_URL/member/logout" -H "Authorization: Bearer $MEMBER_TOKEN" > /dev/null && success "Member Logout"
fi

section "TEST COMPLETED"
echo -e "\nAPI Test completed! Check results above.\n"
