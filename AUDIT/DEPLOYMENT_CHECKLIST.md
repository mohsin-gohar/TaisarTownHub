# Deployment Checklist

## Hostinger Shared Hosting (Current Production)

- [x] Frontend static build deployed
- [x] Backend Laravel app extracted
- [x] .env created with production settings
- [x] APP_KEY generated
- [x] Database migrations run (60 migrations)
- [x] EnterpriseSeeder seeded
- [x] Super admin created
- [x] API front controller deployed to public_html/api
- [x] Storage symlink created
- [x] Route prefix fixed (apiPrefix: '')
- [x] Git deploy protection for api/ directory
- [ ] Email delivery (requires SMTP)
- [ ] Malware scanning (requires ClamAV)
- [ ] Clerk production enablement (business decision)

## VPS (Full Production SaaS)

- [ ] Docker Compose configuration verified
- [ ] MySQL 8.4 container
- [ ] Redis 7 container
- [ ] ClamAV container
- [ ] Nginx reverse proxy
- [ ] PHP-FPM backend (scalable)
- [ ] Queue worker
- [ ] Scheduler
- [ ] SSL/TLS certificates
- [ ] Environment variables configured
- [ ] Backup script scheduled
- [ ] Restore drill tested
- [ ] Health checks verified
- [ ] Smoke tests passed

## Post-Deployment Verification

1. `curl https://domain/api/health` → 200 healthy
2. `curl https://domain/` → 200 with correct title
3. Login with super admin credentials
4. Register new agency
5. Create property listing
6. Verify tenant isolation (Agency A cannot access Agency B data)
7. Run backup script
8. Run restore drill on disposable database
