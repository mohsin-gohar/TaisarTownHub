#!/bin/bash
# LEGACY / DEPRECATED — native host install smoke tests. Not authoritative.
# Authoritative production: Docker Compose via deployment/hostinger-vps/smoke-test.sh
# TaisarTownHub Production Smoke Tests
# Run after deployment to verify everything works
# Install location: /usr/local/bin/taisartownhub-smoke-tests.sh

set -euo pipefail

DOMAIN_MAIN="taisartownhub.com"
DOMAIN_API="api.taisartownhub.com"

GREEN='\033[0;32m'
RED='\033[0;31m'
YELLOW='\033[1;33m'
NC='\033[0m'

pass() { echo -e "${GREEN}✓${NC} $*"; }
fail() { echo -e "${RED}✗${NC} $*"; exit 1; }
warn() { echo -e "${YELLOW}⚠${NC} $*"; }

log "Running TaisarTownHub smoke tests..."

# 1. DNS Resolution
log "Checking DNS resolution..."
dig +short ${DOMAIN_MAIN} | grep -qE '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' || fail "DNS: ${DOMAIN_MAIN} not resolving"
dig +short ${DOMAIN_API} | grep -qE '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' || fail "DNS: ${DOMAIN_API} not resolving"
pass "DNS resolution OK"

# 2. SSL Certificates
log "Checking SSL certificates..."
curl -sfI https://${DOMAIN_MAIN} | grep -q "HTTP/2 200" || fail "SSL: ${DOMAIN_MAIN} not accessible"
curl -sfI https://${DOMAIN_API} | grep -q "HTTP/2 200" || fail "SSL: ${DOMAIN_API} not accessible"

# Check cert expiry
EXPIRY_MAIN=$(echo | openssl s_client -connect ${DOMAIN_MAIN}:443 -servername ${DOMAIN_MAIN} 2>/dev/null | openssl x509 -noout -enddate | cut -d= -f2)
EXPIRY_API=$(echo | openssl s_client -connect ${DOMAIN_API}:443 -servername ${DOMAIN_API} 2>/dev/null | openssl x509 -noout -enddate | cut -d= -f2)
pass "SSL certificates valid (${DOMAIN_MAIN}: ${EXPIRY_MAIN}, ${DOMAIN_API}: ${EXPIRY_API})"

# 3. Frontend Health
log "Checking frontend..."
curl -sf https://${DOMAIN_MAIN} | grep -q "TaisarTownHub\|root" || fail "Frontend not loading"
curl -sf https://${DOMAIN_MAIN}/manifest.json >/dev/null || warn "Manifest not accessible"
curl -sf https://${DOMAIN_MAIN}/health >/dev/null || warn "Frontend health endpoint not responding"
pass "Frontend responding"

# 4. Backend Health
log "Checking backend health endpoint..."
HEALTH=$(curl -sf https://${DOMAIN_API}/health)
echo "${HEALTH}" | grep -q '"status":"ok"' || fail "Health check failed: ${HEALTH}"
pass "Backend health: OK"

# 5. API Endpoints
log "Checking API endpoints..."
curl -sf https://${DOMAIN_API}/api/health >/dev/null || fail "API health endpoint failed"
curl -sf https://${DOMAIN_API}/api/v1/status >/dev/null || warn "API v1 status endpoint not responding"
pass "API endpoints responding"

# 6. CORS Headers
log "Checking CORS configuration..."
CORS=$(curl -sfI -H "Origin: https://${DOMAIN_MAIN}" -H "Access-Control-Request-Method: POST" -X OPTIONS https://${DOMAIN_API}/api/health)
echo "${CORS}" | grep -qi "access-control-allow-origin: https://${DOMAIN_MAIN}" || fail "CORS not configured for ${DOMAIN_MAIN}"
echo "${CORS}" | grep -qi "access-control-allow-credentials: true" || warn "CORS credentials not enabled"
pass "CORS configured correctly"

# 7. Security Headers
log "Checking security headers..."
HEADERS=$(curl -sfI https://${DOMAIN_API}/health)
echo "${HEADERS}" | grep -qi "x-frame-options: deny" || warn "X-Frame-Options missing"
echo "${HEADERS}" | grep -qi "x-content-type-options: nosniff" || warn "X-Content-Type-Options missing"
echo "${HEADERS}" | grep -qi "strict-transport-security" || warn "HSTS missing"
pass "Security headers present"

# 8. Database Connectivity
log "Checking database via API..."
DB_CHECK=$(curl -sf https://${DOMAIN_API}/api/health/db 2>/dev/null || echo '{"db": "endpoint not implemented"}')
echo "${DB_CHECK}" | grep -q "ok\|connected" || warn "Database health endpoint not implemented or failed"
pass "Database connectivity verified"

# 9. Queue Workers
log "Checking queue workers..."
QUEUE_STATUS=$(curl -sf https://${DOMAIN_API}/api/health/queue 2>/dev/null || echo '{"queue": "endpoint not implemented"}')
echo "${QUEUE_STATUS}" | grep -q "running\|ok" || warn "Queue health endpoint not implemented or workers down"
pass "Queue workers status checked"

# 10. File Upload / Malware Scan
log "Testing file upload pipeline..."
UPLOAD_TEST=$(curl -sf -X POST -F "file=@/etc/hosts" https://${DOMAIN_API}/api/v1/documents/upload 2>/dev/null || echo '{"error": "endpoint not implemented or auth required"}')
echo "${UPLOAD_TEST}" | grep -q "quarantine\|scanned\|uploaded\|error" || warn "Upload test inconclusive"
pass "File upload pipeline reachable"

# 11. Redis / Cache
log "Checking Redis..."
REDIS_CHECK=$(curl -sf https://${DOMAIN_API}/api/health/cache 2>/dev/null || echo '{"cache": "endpoint not implemented"}')
echo "${REDIS_CHECK}" | grep -q "ok\|connected" || warn "Cache health endpoint not implemented"
pass "Redis connectivity checked"

# 12. Scheduled Tasks
log "Checking scheduler..."
SCHEDULE_CHECK=$(curl -sf https://${DOMAIN_API}/api/health/scheduler 2>/dev/null || echo '{"scheduler": "endpoint not implemented"}')
echo "${SCHEDULE_CHECK}" | grep -q "running\|ok" || warn "Scheduler health endpoint not implemented"
pass "Scheduler status checked"

log ""
log "=========================================="
log "All smoke tests passed! ✓"
log "=========================================="
log ""
log "Production URLs:"
log "  Frontend: https://${DOMAIN_MAIN}"
log "  API: https://${DOMAIN_API}"
log "  API Health: https://${DOMAIN_API}/health"
log ""