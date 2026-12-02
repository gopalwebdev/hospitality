---
paths:
  - 'app/Filament/Platform/Resources/Users/**'
  - 'app/Filament/Tenant/Resources/Users/**'
  - app/Actions/Tenants/AddUserToTenant.php
---

# Users

## Where an account belongs is settled once, at creation, and the edit form never shows it
An account is **either a tenant's or the product team's**, chosen once on the create page and never changed from the panel (project owner, 2026-12-02). The create form's aside asks it as one `ToggleButtons` on `is_admin` — **A tenant** (the default) or **Product team** — and shows the Tenant select, required, only for a tenant's account. An account in neither can no longer be created from the panel.

The **edit form has no tenant field and no product team toggle at all**: `UserForm::configure()` adds the aside only when the schema's operation is `create`, and the edit page's summary line (`UserResource::recordSummary()`) says where the account belongs. Moving an account between tenants would carry its roles across with it (roles are per account — see .ai/rules/tenants.md), and moving one to the product team would hand the whole platform to a single tenant's owner. For the same reason EditUser no longer syncs a roster: nothing on the form can change it. Because nobody can change `is_admin` after creation, nobody can take their own product team access away either.

`UserObserver` still throws a LogicException on saving when `is_admin` is true and `tenant_id` is not null — the backstop for anything that goes around the panel. The product team belong to no tenant at all, and their Roles section says they need no role instead of listing checkboxes.

## One email belongs to one tenant only
Project owner, 2026-12-02. An account is on at most one tenant's roster. A tenant panel's **Add someone** refuses an address that already has an account anywhere — at another tenant or on the product team — instead of joining it (`AddUserToTenant` is the single check, matched case-insensitively with `User::scopeWithEmail()`; the tenant `CreateUser` shows its error under the email field). It used to join the existing account, which let one tenant's owner reach another tenant's staff. The guards for someone on several rosters (`User::staffsSeveralTenants()`, `SetTenantUserRoles`) stay as a backstop for data written around the panel.

## Only the product team change an email
The email is how an account signs in, so nobody changes their own, and a tenant's owner cannot change anyone's: the tenant panel's email field is read-only once the account exists. The product team change any account's email from its edit page, and `EditUser` then sends `EmailChangedNotification` to the **old** address. A self-service change confirmed by a code to the new address was built and removed on the project owner's instruction — do not bring it back without asking.

The **Profile** page (`App\Filament\Auth\EditProfile`, `->profile(..., isSimple: false)` on both panels, in the user menu) changes the person's own **name** only; the email shows there, locked. It has no password fields, because accounts have no passwords.

## An account can be blocked
`users.is_active` (default true). A blocked account is sent no sign-in code — the sign-in page says "This account is blocked" — and `User::canAccessPanel()` refuses it, which also ends a session already signed in. An **Active** toggle on the account edit page of either panel blocks and unblocks; it is locked on your own account, because blocking yourself leaves nobody to lift it. Both users tables show it, and the product team's filters on it.
