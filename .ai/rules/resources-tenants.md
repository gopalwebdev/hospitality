---
paths:
  - 'app/Filament/Platform/Resources/Tenants/**'
  - 'app/Filament/Platform/Resources/TenantTypes/**'
---

# Resources Tenants

## Onboarding a tenant leads into creating its owner
TenantForm is a `RecordLayout` (`.ai/rules/filament.md`): the **main column** reads top to bottom as one sequence — Identity, Address, Platform contact — and the **aside** holds how the tenant is run — Status (open for business, type) and Limits. Sections are `->compact()` with no descriptions and no helper text; fields sit two to four to a row. The project owner found the earlier single column of full-width sections wasted most of a laptop screen. (Before that, a two-column grid of *equal* sections put the address beside the name, which read as two unrelated starting points — the main/aside split avoids that, because the aside is settings, not a second starting point.)

**The subdomain is suggested from the name only while creating.** It is the address every printed QR code points at, so renaming a tenant on its edit page must never move it — it used to, silently. `TenantManagementTest` pins this.

Identity includes the tenant's **type**, `tenant_type_id`: an **optional** searchable select over the `tenant_types` rows, placeholder "No type", with `createOptionForm(TenantTypeForm::components())` so a missing type is added without leaving the form. It stays editable. The table shows it as a badge ("No type" when empty) and filters on it.

## Tenant types are their own module
The **Tenant types** pages (`TenantTypeResource`: list, create and edit pages like every product team resource — a modal on the list was built first and replaced, because a row opens its edit page throughout this panel) lists each type's name, the kinds of location it offers, what a new location starts as, and **how many tenants are of it**. Its form is `TenantTypeForm`: a unique name, `location_kinds` as multiple `ToggleButtons` (required), and `default_location_kind` limited to the kinds ticked. `TenantTypePolicy` is `tenant.manage` throughout. A type in use cannot be deleted — the delete button is disabled with the reason as its tooltip; see `.ai/rules/enums.md` for the three layers that refuse it. No bulk delete.

CreateTenant does not return to the list. A tenant with nobody on its roster cannot be opened by anyone, so it redirects to `UserResource::getUrl('create', ['tenant_id' => ..., 'role' => 'owner'])` and CreateUser's `fillForm()` reads those two query parameters back. The account is deliberately made on the Users page rather than inline here, because that page holds the one-time code confirmation that authorises opening an account at all — creating an owner from the tenant form would go around it.

UsersRelationManager hangs the roster under the tenant's own record, read-only: an account is platform-wide, so creating, moving and deleting one belong to the Users resource, and roster membership itself is changed from the tenant's own panel.

## The tenant pages are Filament's own UI and nothing else
Standing instruction from the project owner: the platform panel's pages are built from Filament's own components only — no stylesheet, render hook or Blade partial of our own. A scoped "Material" restyle (notched labels on the field border, tonal section avatars, chips, an avatar in the heading) was built for these pages and **deleted** on that instruction. Do not bring it back; get the effect from a Filament component, or leave it. (The language switcher, `number-inputs`, `table-search` and the brand view are the exceptions, each panel-wide.)

What the pages do with Filament alone, and the traps in it:
- **Type is a select, not `ToggleButtons`.** It used to be three grouped buttons over a fixed enum; now that types are rows anyone on the product team can add, a list that grows belongs in a select.
- **Each phone is a code and a number in one `Grid`** (`TenantForm::phone()`) with `['default' => 1, 'lg' => 5]`, the code spanning 2 and the number 3, and the two phones sit side by side. Both codes default to India — the secondary one also on an existing record saved without a secondary number (`afterStateHydrated`), though it is still stored only alongside a number; the number's placeholder shows how many digits it takes. The state paths are unchanged, because a `Grid` adds none.
- **Save/Cancel are sticky and end-aligned**, like every product team page — set panel-wide by `PanelConventions` (`.ai/rules/filament.md`), not on these pages.
- **The edit page has no header buttons** (project owner, 2026-12-02). Its heading is the tenant's name and its summary line, from `TenantResource::recordSummary()` through `HeadsPageWithRecord`, is `host · type · state` with the **host a link opening the tenant's site in a new tab** (`Tenant::storefrontUrl()`, the `guest.home` route) — an `HtmlString` whose parts are escaped. Opening the tenant's dashboard and deleting the tenant are on its row in the tenants table, where the subdomain links to the site the same way.
- **The roster** (`UsersRelationManager`) shows what matters about each person: name with the email under it (searches both), **role** as a badge coloured by `Role::color()`, **status** Active/Blocked, **first signed in** (`email_verified_at`, set by the first code used; "Never" otherwise) and **added**; it filters on role and status, and the whole row opens the account. There is no "Belongs here" column — one email belongs to one tenant only, so it was always true.
