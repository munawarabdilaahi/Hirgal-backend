#!/usr/bin/env bash
set -euo pipefail

TARGET_URL="${1:-http://127.0.0.1:8000}"

echo "=========================================================="
echo " Hirgal Production / Staging Smoke Testing Suite"
echo " Target Base URL: $TARGET_URL"
echo "=========================================================="

FAILED=0

check_endpoint() {
    local name="$1"
    local endpoint="$2"
    local expected_code="$3"

    echo -n "Checking $name ($endpoint)... "
    HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$TARGET_URL$endpoint" || echo "000")

    if [ "$HTTP_CODE" -eq "$expected_code" ]; then
        echo "PASS ($HTTP_CODE)"
    else
        echo "FAIL (Expected $expected_code, got $HTTP_CODE)"
        FAILED=$((FAILED + 1))
    fi
}

# 1. Baseline Health Check
check_endpoint "Public Health Check" "/up" 200

# 2. API v1 Health Check
check_endpoint "API Health Endpoint" "/api/v1/health" 200

# 3. Security Headers Check
echo -n "Checking Security Headers on /up... "
HEADERS=$(curl -sI "$TARGET_URL/up")
if echo "$HEADERS" | grep -qi "X-Frame-Options: SAMEORIGIN" && \
   echo "$HEADERS" | grep -qi "X-Content-Type-Options: nosniff" && \
   echo "$HEADERS" | grep -qi "Referrer-Policy: strict-origin-when-cross-origin"; then
    echo "PASS"
else
    echo "FAIL (Missing one or more required security headers)"
    FAILED=$((FAILED + 1))
fi

# 4. Unauthenticated Access Protection
check_endpoint "Auth Guard on Users Index" "/api/v1/users" 401
check_endpoint "Auth Guard on Projects Index" "/api/v1/projects" 401
check_endpoint "Auth Guard on Tasks Index" "/api/v1/tasks" 401

# 5. Method Not Allowed Protection
echo -n "Checking Method Not Allowed Guard (POST /api/v1/health)... "
POST_HEALTH_CODE=$(curl -s -o /dev/null -w "%{http_code}" -X POST "$TARGET_URL/api/v1/health" || echo "000")
if [ "$POST_HEALTH_CODE" -eq 405 ]; then
    echo "PASS (405)"
else
    echo "FAIL (Expected 405, got $POST_HEALTH_CODE)"
    FAILED=$((FAILED + 1))
fi

echo "=========================================================="
if [ "$FAILED" -eq 0 ]; then
    echo "All smoke tests PASSED successfully."
    exit 0
else
    echo "Smoke tests FAILED with $FAILED failure(s)."
    exit 1
fi
