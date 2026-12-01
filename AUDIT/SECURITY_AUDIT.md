# Security Audit

## Authentication & Authorization

### Sanctum (Primary)
- Token-based authentication with `auth:sanctum` middleware
- Token expiration: 1440 minutes (24 hours)
- Token prefix: `tth_` (configurable)
- MFA enforcement via `EnsureMfaVerified` middleware
- Rate limiting: 10/min auth attempts per IP

### Clerk (Additive, Disabled by Default)
- JWT verification with JWKS caching
- Issuer, audience (azp), expiration, clock-skew validation
- No auto-merge by email
- No privilege escalation on sign-up
- Production guard: `CLERK_ALLOW_PRODUCTION=false`
- Webhook signature verification (Svix)

## Tenant Isolation

- AgencyContext middleware resolves tenant from user's OWN memberships
- `agency_id` set from trusted source, never from request body
- Cross-tenant access denied by default
- 30+ tenant isolation tests

## RBAC

- Role-based permissions with `hasPermission()` checks
- Super Admin from database role assignment only
- MFA required for privileged roles
- Backend authorization enforced server-side

## File Security

- Private documents outside public web root
- AES-256-GCM at-rest encryption for vault
- Malware scanning (ClamAV) with fail-closed in production
- Signed/authenticated download flows
- Cross-tenant file isolation

## CORS

- Exact origin allowlist (no wildcard)
- Credentials supported
- Preflight handling

## General Security

- SQL injection: parameterized queries via Eloquent
- XSS: output escaping in frontend
- CSRF: token-based API (no CSRF for API routes)
- Rate limiting: per-IP and per-user
- Password hashing: bcrypt with 12 rounds
- Secrets: gitignored .env files

## Known Limitations

1. Shared hosting: no ClamAV, no SMTP, no long-running workers
2. Malware scanning fail-closed disabled on shared hosting
3. Email uses log driver on shared hosting
