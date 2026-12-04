# RBAC Permission Matrix - TaisarTownHub

Source of truth server-side: `backend/app/Support/Permissions.php`, `backend/app/Support/RolePermissions.php`, `backend/app/Http/Controllers/Api/AuthorizesApi.php`, `backend/app/Models/User.php`. Frontend `frontend/src/domain/permissions.ts` is advisory only. No secrets.

## Security invariants

- `is_platform=true` permissions and `admin.*` cannot be granted to agency roles (`Permissions::agencyAssignable`, `AgencyStaffController`, `Permissions::isPlatform`).
- `Permissions::LEGACY_ALIASES` exposes legacy aliases; effective grants include `legacy.*`. Unknown role -> no permissions; frontend unknown -> `operator`, backend no grants; no privilege.
- Agency `X-Agency-Id` + active membership; `agency_id` from `AgencyContext`, never request body; cross-agency -> empty perms/404/403.
- `admin.manage_users` not sufficient for Super Admin; `isSuperAdmin` required to create/modify Super Admin (fixed `ZT-01`). `admin.manage_subscriptions` + `role==super_admin` for quota. `admin.manage_agencies` for agency verification. `admin.manage_platform_settings`, `admin.manage_users` excluded for `admin`.
- MFA `EnsureMfaVerified` + `MfaVerification` token-scoped; admin/manager policy `security.mfa_required_for_admins`; MFA cannot be disabled without password+code; suspended/inactive/rejected blocked; suspension revokes tokens+MFA.

## Permission catalog (`Permissions::CATALOG`)

| Permission | Label | Group | Platform-only |
|---|---|---|---|
| `agency.view` | View agency profile | agency | no |
| `agency.update` | Update agency profile | agency | no |
| `agency.manage_staff` | Manage staff & roles | agency | no |
| `agency.manage_settings` | Manage agency settings | agency | no |
| `agency.subscribe` | Manage subscription & billing | agency | no |
| `properties.view` | View properties | properties | no |
| `properties.create` | Create properties | properties | no |
| `properties.update` | Update properties | properties | no |
| `properties.delete` | Delete properties | properties | no |
| `properties.publish` | Submit listings for approval | properties | no |
| `properties.approve` | Approve / reject listings | properties | yes |
| `properties.assign` | Assign properties to agents | properties | no |
| `properties.feature` | Request featured listings | properties | no |
| `documents.view` | View documents | documents | no |
| `documents.upload` | Upload documents | documents | no |
| `documents.update` | Edit document details | documents | no |
| `documents.download` | Download documents | documents | no |
| `documents.delete` | Delete documents | documents | no |
| `documents.restore` | Restore deleted documents | documents | no |
| `documents.manage_permissions` | Manage document sharing | documents | no |
| `documents.view_sensitive` | View sensitive documents (CNIC/registry) | documents | no |
| `crm.view` | View leads & inquiries | crm | no |
| `crm.create_lead` | Create leads | crm | no |
| `crm.update_lead` | Update leads | crm | no |
| `crm.assign_lead` | Assign leads to agents | crm | no |
| `crm.delete_lead` | Delete leads | crm | no |
| `crm.export` | Export CRM data | crm | no |
| `finance.view` | View financial records | finance | no |
| `finance.create_transaction` | Create transactions | finance | no |
| `finance.update_transaction` | Update / void transactions | finance | no |
| `finance.manage_payments` | Record & manage payments | finance | no |
| `finance.view_reports` | View financial reports | finance | no |
| `admin.manage_agencies` | Manage agencies & verification | admin | yes |
| `admin.manage_promotions` | Manage featured agency placements | admin | yes |
| `admin.manage_users` | Manage platform users | admin | yes |
| `admin.manage_roles` | Manage roles & permissions | admin | yes |
| `admin.manage_subscriptions` | Manage plans & subscriptions | admin | yes |
| `admin.view_audit_logs` | View audit logs | admin | yes |
| `admin.manage_platform_settings` | Manage platform settings | admin | yes |
| `admin.view_reports` | View platform analytics | admin | yes |
| `admin.view_security_events` | View security events | admin | yes |
| `admin.support_tickets` | Handle support tickets | admin | yes |
| `legacy.view_reports` | (legacy) view_reports | legacy | no |
| `legacy.view_properties` | (legacy) view_properties | legacy | no |
| `legacy.create_properties` | (legacy) create_properties | legacy | no |
| `legacy.edit_properties` | (legacy) edit_properties | legacy | no |
| `legacy.delete_properties` | (legacy) delete_properties | legacy | no |
| `legacy.view_private_documents` | (legacy) view_private_documents | legacy | no |
| `legacy.upload_documents` | (legacy) upload_documents | legacy | no |
| `legacy.verify_documents` | (legacy) verify_documents | legacy | no |
| `legacy.manage_sellers` | (legacy) manage_sellers | legacy | no |
| `legacy.manage_buyers` | (legacy) manage_buyers | legacy | no |
| `legacy.submit_buyer` | (legacy) submit_buyer | legacy | no |
| `legacy.view_transactions` | (legacy) view_transactions | legacy | no |
| `legacy.create_transactions` | (legacy) create_transactions | legacy | no |
| `legacy.update_transactions` | (legacy) update_transactions | legacy | no |
| `legacy.cancel_transactions` | (legacy) cancel_transactions | legacy | no |
| `legacy.view_commissions` | (legacy) view_commissions | legacy | no |
| `legacy.manage_payments` | (legacy) manage_payments | legacy | no |
| `legacy.view_inquiries` | (legacy) view_inquiries | legacy | no |
| `legacy.manage_projects` | (legacy) manage_projects | legacy | no |
| `legacy.manage_media` | (legacy) manage_media | legacy | no |
| `legacy.upload_media` | (legacy) upload_media | legacy | no |
| `legacy.view_my_deals` | (legacy) view_my_deals | legacy | no |
| `legacy.view_my_commission` | (legacy) view_my_commission | legacy | no |

## Legacy platform roles (`RolePermissions::MATRIX`)

### `super_admin`

`view_reports`, `view_properties`, `create_properties`, `edit_properties`, `delete_properties`, `view_sensitive_cnic`, `view_private_documents`, `upload_documents`, `verify_documents`, `manage_sellers`, `manage_buyers`, `manage_dealers`, `submit_buyer`, `view_transactions`, `view_my_deals`, `create_transactions`, `update_transactions`, `cancel_transactions`, `void_transactions`, `approve_transactions`, `manage_payments`, `view_commissions`, `view_my_commission`, `pay_commissions`, `view_inquiries`, `manage_projects`, `manage_media`, `upload_media`, `edit_cms`, `manage_users`

### `admin`

`view_reports`, `view_properties`, `create_properties`, `edit_properties`, `delete_properties`, `view_sensitive_cnic`, `view_private_documents`, `upload_documents`, `verify_documents`, `manage_sellers`, `manage_buyers`, `submit_buyer`, `view_transactions`, `view_my_deals`, `create_transactions`, `update_transactions`, `cancel_transactions`, `approve_transactions`, `manage_payments`, `view_commissions`, `view_my_commission`, `view_inquiries`, `manage_projects`, `manage_media`, `upload_media`, `edit_cms`

### `manager`

`view_reports`, `view_properties`, `create_properties`, `edit_properties`, `view_private_documents`, `upload_documents`, `verify_documents`, `manage_sellers`, `manage_buyers`, `submit_buyer`, `view_transactions`, `view_my_deals`, `create_transactions`, `update_transactions`, `cancel_transactions`, `view_inquiries`, `manage_projects`, `manage_media`, `upload_media`

### `dealer`

`view_properties`, `submit_buyer`, `view_my_deals`, `view_my_commission`

### `operator`

`view_reports`, `view_properties`, `create_properties`, `edit_properties`, `upload_media`, `upload_documents`

## Enterprise platform roles (`Permissions::platformRoleGrants`)

### `super_admin`

ALL `Permissions::CATALOG` keys (65).

### `admin`

ALL except `admin.manage_platform_settings`, `admin.manage_users` (63).

### `moderator`

`properties.approve`, `properties.view`, `properties.update`, `admin.view_audit_logs`, `admin.view_reports`, `admin.view_security_events`, `crm.view`, `documents.view`, `legacy.verify_documents`, `legacy.view_inquiries`, `legacy.view_properties`, `legacy.edit_properties`, `legacy.view_reports`

### `manager`

`properties.approve`, `properties.view`, `properties.create`, `properties.update`, `properties.delete`, `admin.view_audit_logs`, `admin.view_reports`, `crm.view`, `documents.view`, `documents.upload`, `documents.view_sensitive`, `finance.view`, `finance.view_reports`, `legacy.verify_documents`, `legacy.view_inquiries`, `legacy.manage_projects`, `legacy.manage_media`, `legacy.upload_media`, `legacy.upload_documents`, `legacy.view_private_documents`, `legacy.view_transactions`

### `operator`

`admin.support_tickets`, `agency.view`, `properties.view`, `properties.create`, `properties.update`, `documents.upload`, `legacy.upload_media`, `legacy.upload_documents`, `legacy.view_reports`, `legacy.view_properties`, `legacy.create_properties`, `legacy.edit_properties`

### `support`

`admin.support_tickets`, `legacy.view_reports`, `agency.view`

## Agency roles (`Permissions::AGENCY_ROLE_GRANTS` + legacy aliases)

### `agency_owner`  Agency Owner

**Base grants:** `agency.view`, `agency.update`, `agency.manage_staff`, `agency.manage_settings`, `agency.subscribe`, `properties.view`, `properties.create`, `properties.update`, `properties.delete`, `properties.publish`, `properties.assign`, `properties.feature`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `documents.delete`, `documents.restore`, `documents.manage_permissions`, `documents.view_sensitive`, `crm.view`, `crm.create_lead`, `crm.update_lead`, `crm.assign_lead`, `crm.delete_lead`, `crm.export`, `finance.view`, `finance.create_transaction`, `finance.update_transaction`, `finance.manage_payments`, `finance.view_reports`, `legacy.manage_sellers`, `legacy.manage_buyers`, `legacy.submit_buyer`, `legacy.manage_media`, `legacy.upload_media`

**Effective incl. legacy aliases:** `agency.view`, `agency.update`, `agency.manage_staff`, `agency.manage_settings`, `agency.subscribe`, `properties.view`, `properties.create`, `properties.update`, `properties.delete`, `properties.publish`, `properties.assign`, `properties.feature`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `documents.delete`, `documents.restore`, `documents.manage_permissions`, `documents.view_sensitive`, `crm.view`, `crm.create_lead`, `crm.update_lead`, `crm.assign_lead`, `crm.delete_lead`, `crm.export`, `finance.view`, `finance.create_transaction`, `finance.update_transaction`, `finance.manage_payments`, `finance.view_reports`, `legacy.manage_sellers`, `legacy.manage_buyers`, `legacy.submit_buyer`, `legacy.manage_media`, `legacy.upload_media`, `legacy.view_reports`, `legacy.view_properties`, `legacy.create_properties`, `legacy.edit_properties`, `legacy.delete_properties`, `legacy.view_private_documents`, `legacy.upload_documents`, `legacy.verify_documents`, `legacy.view_inquiries`, `legacy.view_transactions`, `legacy.view_commissions`, `legacy.create_transactions`, `legacy.update_transactions`, `legacy.cancel_transactions`, `legacy.manage_payments`

### `agency_manager`  Agency Manager

**Base grants:** `agency.view`, `agency.update`, `agency.manage_staff`, `properties.view`, `properties.create`, `properties.update`, `properties.delete`, `properties.publish`, `properties.assign`, `properties.feature`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `documents.delete`, `documents.restore`, `documents.manage_permissions`, `documents.view_sensitive`, `crm.view`, `crm.create_lead`, `crm.update_lead`, `crm.assign_lead`, `crm.delete_lead`, `crm.export`, `finance.view`, `finance.create_transaction`, `finance.update_transaction`, `finance.manage_payments`, `finance.view_reports`, `legacy.manage_sellers`, `legacy.manage_buyers`, `legacy.submit_buyer`, `legacy.manage_media`, `legacy.upload_media`

**Effective incl. legacy aliases:** `agency.view`, `agency.update`, `agency.manage_staff`, `properties.view`, `properties.create`, `properties.update`, `properties.delete`, `properties.publish`, `properties.assign`, `properties.feature`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `documents.delete`, `documents.restore`, `documents.manage_permissions`, `documents.view_sensitive`, `crm.view`, `crm.create_lead`, `crm.update_lead`, `crm.assign_lead`, `crm.delete_lead`, `crm.export`, `finance.view`, `finance.create_transaction`, `finance.update_transaction`, `finance.manage_payments`, `finance.view_reports`, `legacy.manage_sellers`, `legacy.manage_buyers`, `legacy.submit_buyer`, `legacy.manage_media`, `legacy.upload_media`, `legacy.view_reports`, `legacy.view_properties`, `legacy.create_properties`, `legacy.edit_properties`, `legacy.delete_properties`, `legacy.view_private_documents`, `legacy.upload_documents`, `legacy.verify_documents`, `legacy.view_inquiries`, `legacy.view_transactions`, `legacy.view_commissions`, `legacy.create_transactions`, `legacy.update_transactions`, `legacy.cancel_transactions`, `legacy.manage_payments`

### `property_manager`  Property Manager

**Base grants:** `agency.view`, `properties.view`, `properties.create`, `properties.update`, `properties.delete`, `properties.publish`, `properties.assign`, `properties.feature`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `documents.delete`, `documents.restore`, `documents.view_sensitive`, `crm.view`, `crm.create_lead`, `crm.update_lead`, `legacy.upload_media`

**Effective incl. legacy aliases:** `agency.view`, `properties.view`, `properties.create`, `properties.update`, `properties.delete`, `properties.publish`, `properties.assign`, `properties.feature`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `documents.delete`, `documents.restore`, `documents.view_sensitive`, `crm.view`, `crm.create_lead`, `crm.update_lead`, `legacy.upload_media`, `legacy.view_reports`, `legacy.view_properties`, `legacy.create_properties`, `legacy.edit_properties`, `legacy.delete_properties`, `legacy.view_private_documents`, `legacy.upload_documents`, `legacy.view_inquiries`

### `agent`  Agent

**Base grants:** `agency.view`, `properties.view`, `properties.create`, `properties.update`, `properties.publish`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `crm.view`, `crm.create_lead`, `crm.update_lead`, `legacy.submit_buyer`, `legacy.view_my_deals`, `legacy.view_my_commission`

**Effective incl. legacy aliases:** `agency.view`, `properties.view`, `properties.create`, `properties.update`, `properties.publish`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `crm.view`, `crm.create_lead`, `crm.update_lead`, `legacy.submit_buyer`, `legacy.view_my_deals`, `legacy.view_my_commission`, `legacy.view_reports`, `legacy.view_properties`, `legacy.create_properties`, `legacy.edit_properties`, `legacy.view_private_documents`, `legacy.upload_documents`, `legacy.view_inquiries`

### `document_manager`  Document Manager

**Base grants:** `agency.view`, `properties.view`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `documents.delete`, `documents.restore`, `documents.manage_permissions`, `documents.view_sensitive`, `legacy.upload_media`, `legacy.verify_documents`

**Effective incl. legacy aliases:** `agency.view`, `properties.view`, `documents.view`, `documents.upload`, `documents.update`, `documents.download`, `documents.delete`, `documents.restore`, `documents.manage_permissions`, `documents.view_sensitive`, `legacy.upload_media`, `legacy.verify_documents`, `legacy.view_reports`, `legacy.view_properties`, `legacy.view_private_documents`, `legacy.upload_documents`

### `accountant`  Accountant

**Base grants:** `agency.view`, `properties.view`, `documents.view`, `documents.upload`, `documents.download`, `finance.view`, `finance.create_transaction`, `finance.update_transaction`, `finance.manage_payments`, `finance.view_reports`, `legacy.view_commissions`

**Effective incl. legacy aliases:** `agency.view`, `properties.view`, `documents.view`, `documents.upload`, `documents.download`, `finance.view`, `finance.create_transaction`, `finance.update_transaction`, `finance.manage_payments`, `finance.view_reports`, `legacy.view_commissions`, `legacy.view_reports`, `legacy.view_properties`, `legacy.view_private_documents`, `legacy.upload_documents`, `legacy.view_transactions`, `legacy.create_transactions`, `legacy.update_transactions`, `legacy.cancel_transactions`, `legacy.manage_payments`

### `viewer`  Viewer

**Base grants:** `agency.view`, `properties.view`, `documents.view`, `crm.view`

**Effective incl. legacy aliases:** `agency.view`, `properties.view`, `documents.view`, `crm.view`, `legacy.view_reports`, `legacy.view_properties`, `legacy.view_private_documents`, `legacy.view_inquiries`

## Role resolution

- `users.role`: `super_admin`, `admin`, `manager`, `dealer`, `operator`, plus platform `moderator`, `support`, `agent`, etc.; `authenticationBlockedReason` rejects `suspended`, `inactive`, `rejected`. `pending` user can log in only to see approval; `workspaceAccess.allowed` gate.
- `isPlatformUser`: `admin.manage_agencies` OR role in `super_admin/admin/manager/moderator/support/operator` AND no memberships. Agency membership never promotes to platform. `agency_permissions` + member `permissions` cannot add platform keys.
- `AgencyMember.role_id` -> `roles` scope `agency` or platform? `resolveAgencyRole` agency roles + system; `role_agency_owner`, `role_agency_manager`, `role_property_manager`, `role_agent`, `role_document_manager`, `role_accountant`, `role_viewer`. `agency_owner` alias.
- Frontend `Role`: `super_admin`, `admin`, `manager`, `dealer`, `operator`, `visitor`; `authorize()` explicit `permissions` union + scope; **not** security boundary.

## Dealer/Operator notes

`dealer` legacy: `view_properties`, `submit_buyer`, `view_my_deals`, `view_my_commission`. Agency `agent`/`dealer`: agency.view + limited props + documents + CRM + legacy; cannot manage staff/finance/admin unless granted. `operator`: view/edit props + uploads + reports; no finance/manage_users; `unknown` no admin. `manager`: ops no unmasked CNIC/financial trust/deletion; no `admin.*`. `admin`: no `admin.manage_users`, no `admin.manage_platform_settings`; no `pay_commissions`/`void` unless enterprise platform grants. `agency_owner`/`agency_manager` not platform `super_admin`.

