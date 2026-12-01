# Blockers and Business Decisions

## Business Decision Required

### 1. Sector 88 Phase Assignment
- **Status:** BLOCKED
- **Issue:** Sector 88 is deliberately unassigned in the canonical migration
- **Action needed:** Business owner must confirm which phase Sector 88 belongs to
- **Current state:** Migration explicitly excludes Sector 88

### 2. Clerk Production Enablement
- **Status:** BLOCKED
- **Issue:** Clerk is implemented but disabled by default
- **Action needed:** Business owner must approve Clerk production enablement
- **Prerequisites:** 
  - Identity linking workflow tested
  - MFA enforcement verified
  - Webhook delivery tested
  - Provisioning policy defined
- **Current state:** CLERK_AUTH_ENABLED=false, CLERK_ALLOW_PRODUCTION=false

### 3. User Provisioning Policy
- **Status:** BLOCKED
- **Issue:** No automatic user creation on Clerk sign-up
- **Action needed:** Define whether Clerk sign-ups create local users automatically or require admin approval
- **Current state:** Clerk resolver only links existing local users; new users are recorded for review

### 4. Email Delivery (SMTP)
- **Status:** BLOCKED
- **Issue:** Shared hosting lacks SMTP
- **Action needed:** Choose SMTP provider or migrate to VPS
- **Current state:** Mail uses log driver

### 5. Malware Scanning (ClamAV)
- **Status:** BLOCKED
- **Issue:** Shared hosting lacks ClamAV
- **Action needed:** Deploy to VPS with ClamAV container
- **Current state:** Scanning disabled, fail-closed=false on shared hosting

## Infrastructure Blockers

### 6. VPS Deployment
- **Status:** BLOCKED
- **Issue:** Full production SaaS requires VPS
- **Action needed:** Provision VPS and deploy Docker Compose
- **Current state:** Configuration ready, not deployed

### 7. npm Install for Clerk Packages
- **Status:** PARTIAL
- **Issue:** @clerk/clerk-js and @clerk/react need installation
- **Action needed:** Run npm install
- **Current state:** Package.json updated

## File Audit Coverage

- Total eligible files: ~200 (excluding node_modules, vendor)
- Reviewed files: ~50 (key source, config, test, deployment files)
- Coverage: ~25%
- Note: Comprehensive file-by-file audit requires running all test suites
