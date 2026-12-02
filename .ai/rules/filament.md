---
paths:
  - 'app/Filament/**'
---

# Filament

## Each panel owns its own Filament namespace; both live under /dashboard, entered at /login
Two panels, named for whose they are rather than for a role:
- **platform** — the product team; root domain; classes under app/Filament/Platform/, `PlatformPanelProvider`
- **tenant** — one tenant's owners **and** staff; its subdomain; classes under app/Filament/Tenant/, `TenantPanelProvider`

They were first named for roles, with paths and folders to match, and were renamed because a tenant's panel is used by its staff as much as its owners — a role in a URL, a folder or a route name was wrong for half its users. Do not name a panel, a path or a folder after a role again.

The tenant panel was later renamed from a name that fitted one kind of business to `tenant` (`app/Filament/Tenant/`, `TenantPanelProvider`, `filament.tenant.*`), for the same reason: a name that fits one kind of customer is wrong for the rest. This is one common product, so its copy says "tenant" too — see `.ai/rules/lang.md`.

URLs, on either host: `/login` is the way in (`platform.login` on the root domain, `tenant.login` on a subdomain, both `PanelSignInController`), which sends someone signed out to the panel's own sign-in page at `/dashboard/login` and someone signed in straight to `/dashboard`. Every panel page lives under `/dashboard`. Filament keeps a panel's sign-in page under the panel's path, so `/login` is a redirect rather than the page itself: rendering the page at `/login` would need an empty panel path and a hand-prefixed slug on every page, and Filament's own `/` redirect would collide with the guest app's home. The unprefixed paths belong to the guest app (`/`, `/menus/{menu}`) and the welcome page (`/`).

The two panels share `/dashboard` and are told apart by host, which holds for one non-obvious reason: the tenant panel's sign-in route — and its logout, and its tenant redirect — carries **no domain**, because nobody has a tenant before signing in, so it answers on the root domain too. `PlatformPanelProvider` is therefore registered **before** `TenantPanelProvider` in `bootstrap/providers.php`, so the platform panel's root-domain routes are matched first; swap the order and the root domain's `/dashboard/login` becomes a tenant-less tenant sign-in. `PanelRoutingTest` pins it. A link to a tenant's panel is `Tenant::signInUrl()`, never `route('filament.tenant.auth.login')`, which has no host of its own.

App\Enums\FilamentPanel is the single source of truth for the Filament panel id (`platform`, `tenant` — route names are built from it), for the path, and for an installed panel's colour (`themeColor()`); the providers, the routes and User::canAccessPanel() all read it. Never hardcode a panel id or a panel path anywhere else.

Never put a page, resource or widget where both panels discover it. Shared behaviour goes in an abstract base under app/Filament/Auth/ (see OtpLogin) and each panel registers its own thin subclass.

## Built-in roles and permissions are guarded on the resource, not the policy
A role or permission whose name has an App\Enums case is built-in, because code refers to it by that name. What is withheld is narrow and deliberate:

- a built-in **role**: its permissions are fully editable, its name is not, and it may never be deleted
- a **permission**: never created, renamed or edited from the panel at all — the Permissions resource has only its list page, which shows what each permission allows and which roles hold it (declared in `App\Enums\Permission` and seeded; see `.ai/rules/enums.md`). A leftover one code no longer declares may be deleted once no role holds it
- any permission a role holds, or any role a user holds, may not be deleted until that link is undone

Those guards live in RoleResource/PermissionResource::canDelete() (and `disabled()` on the name field), NOT in the policy, because AppServiceProvider's Gate::before returns true for an admin before any policy method runs — a policy check would be skipped for exactly the people who can reach these pages. RoleObserver and PermissionObserver also throw on updating/deleting as a backstop, which is why neither resource offers a bulk delete.

Both panels run `strictAuthorization()`, so a resource whose policy lacks the method being asked about is refused rather than waved through. tests/Feature/PanelAuthorizationTest.php walks every registered resource and page in both panels and asserts an account holding nothing is refused, so a page added later cannot ship open.

## Panels work at every width; only the guest app is phone-only
**This reverses the earlier rule that panels are for laptops and larger.** The project owner's decision: both panels are installable PWAs and staff install them on a phone, a tablet or a PC, so every panel page has to work at every width. The guest app is the only phone-only surface (`.ai/rules/js.md`).

There was a `resources/views/filament/desktop-only.blade.php` hung on `BODY_START` in both providers, covering the panel below 1024px with "open this on a laptop". **It is deleted, and must not come back.** It made an installed panel on a phone open to a dead end, which is the exact case staff are in. `PanelResponsivenessTest` asserts neither panel serves a gate like it.

Most of what makes this work is Filament's own doing, not ours, and it is why removing the gate was not the cliff it looked like:
- the sidebar becomes a slide-over below `lg` on its own — `sidebarCollapsibleOnDesktop()` only governs wider screens;
- `->columns(n)` on a section and the `Grid` container breakpoints in "Forms stay compact" already collapse to one column;
- a table that does not fit scrolls inside its own container rather than pushing the page wide;
- `modalWidth(Width::Full)` and friends cap at the viewport.

What still deserves attention, in order:
- **Wide tables** are the weak point. They scroll, which is usable but not good. The answer when a table earns it is `->columnToggle()`, stacked/split columns, or a card layout below a breakpoint — not a second page.
- `visibleFrom()` / `hiddenFrom()` were previously banned outright. They are the tool for this now, but the old objection still holds where it applies: hiding a column costs information when a laptop window is merely dragged narrow, so hide on real breakpoints and prefer stacking to dropping.
- `ClockTimePicker`'s three columns are the narrowest custom component; check it first at ~360px when changing it.

Panels are served Filament's own compiled CSS, which carries its fi- classes and no general Tailwind utilities, so any styling of your own needs inline styles or a panel theme rather than utility classes. That constraint is sharper here: a responsive tweak cannot be a Tailwind utility on a panel page.

Panels are served Filament's own compiled CSS, which carries its fi- classes and no general Tailwind utilities, so any styling of your own needs inline styles or a panel theme rather than utility classes.

## Never bind roles or permissions with Filament's ->relationship()
A `Select::make('permissions')->multiple()->relationship(...)` writes the pivot table directly, which bypasses Spatie's `syncRoles()` / `syncPermissions()` and so never calls `forgetCachedPermissions()`. The registrar then answers every `can()` check for the rest of the request from the set that was there before the save.

Use plain `->options()` instead, and hand the ids to an action on the page: SetRolePermissions (roles) or SetUserRoles (users). Both go through Spatie, which flushes the cache. Edit pages fill the field back in `mutateFormDataBeforeFill()`.

This is about **Spatie roles and permissions specifically**, because of that cache — it is not a ban on `->relationship()`. An ordinary relationship has no cache behind it: `MenuItemForm`'s add-on groups repeater (bound to the item's links) and `MenuAddOnGroupForm`'s options repeater use `->relationship()` on purpose so a record and its rows are written in one save, and `ChargeForm`'s menus select does too — with its options overridden to this tenant's menus and a rule refusing any other id, because `charge_menu` has no tenant to check.

**A relationship repeater fills from a relation that is already loaded.** Filament reuses the record's loaded relation instead of querying it again, so a table that eager-loads that relation with a column list hands its edit form rows missing every other column. The add-on groups table loaded `options` with four columns for its preview, and editing a group filled every option's price as nothing and refused a blank quantity. Eager-load such a relation with all its columns, or preview through something else.

**A `->table()` repeater gives a row's schema one cell per top-level component, hidden fields included.** It does not know a `TranslatedFields::text()` field is really two inputs (English and Tamil); spread directly into a row's schema, they became two cells, and everything after them shifted one column right — the add-on group options table showed a price under "GST", a GST rate under "Default", and never drew "Available" at all. `TranslatedFields::textCell()` wraps the pair in a `Group` so they count as one component; `Group` adds no state-path segment of its own, so `inRepeaterRow`'s `'../../'` lookup still finds the switcher two levels up. Use `textCell()`, never a bare `text()`, for a translated name inside a `->table()` repeater's row schema.

A column that comes and goes with an answer needs both lists to read that answer: `->table(fn (Get $get) => ...)` and `->schema(fn (Get $get) => ...)`, leaving the column and its field out together. Hiding the field alone still draws its cell. The add-on group's Max qty column works this way, pinned by a test comparing header cells with row cells in the rendered HTML.

In a Livewire test, read the modal's HTML from the partial whose key *starts with* `action-modals`. It is `action-modals` when mounted and `action-modals.0` after an update, and `html()` holds no modal at all.

## Translated fields are one box and one switcher, not a box per language
Guest-facing text is stored one value per language (`.ai/rules/models.md`). Build the inputs with `App\Filament\Schemas\TranslatedFields::text()` / `::optionalText()` / `::textarea()`, and put `TranslatedFields::localeSwitcher()` once at the top of the form.

There is still an input per `App\Enums\Locale` case underneath — that is how every language reaches the save in one go — but only the switched-to one is on screen. A form with a name and a description was four boxes; it is two, and it no longer grows by a box per field per language.

This replaced two-inputs-side-by-side. That arrangement was defended here as "less machinery", and it was, but it doubled the height of every form and left half of each line to a language most tenants fill in later. Do not go back to it without saying so.

Four things the switcher costs, all handled inside `TranslatedFields` and none of them optional if you add a field type there:

- **The switcher itself is set with `formatStateUsing()`, not `default()`.** A default only applies to a form filled with *nothing*, so every edit form — and every modal handed data, which includes a create modal with one field prefilled — opened with neither language lit. That is not cosmetic: the switcher decides which box is on screen and which value the "required in English" rule reads. Formatting the state normalises whatever the form was opened with, `null` included, to **the language the panel is being worked in** — the top bar's choice, which `SetLocale` puts on every request, Livewire's included, because it is in the `web` group. A panel switched to Tamil opens every form on Tamil; one nobody has switched opens on English. It was English unconditionally for one change, and a Tamil panel had to move the switcher on every record.
- Hidden languages carry `->dehydratedWhenHidden()`. Without it, typing the Tamil and saving would blank the English.
- The "English is required" rule rides on **every** language's input, reading the English value out of the form state. Left only on the English input it would never fire, because that input is hidden at exactly the moment it needs to.
- The uniqueness rule does the same, for the same reason — though only the input for the language on screen runs its query, since every input asks the same question about the English value and the duplicate-query guard would otherwise stop the page. It is built on the English name, and it is the only thing that refuses a duplicate — the schema has no unique indexes — so a rule that skipped while Tamil was on screen would store one.

A translated field in each row of a repeater — an add-on group's options — passes `inRepeaterRow: true`. A relative `$get()` resolves inside the row, where there is no switcher, so without it every row showed the panel's language whatever the switcher said; the add-ons repeater before it did exactly that.

A field that is hidden but `dehydratedWhenHidden()` is **validated while hidden** too. Give its rules the same condition as its visibility, and save what the other answers mean rather than what the box holds. An add-on group's "Same option more than once" is hidden while its Maximum is 1, and saved as off then, whatever it was left at.

Table columns must still go through `TranslatedFields::sort()` / `::search()` — both answer in the panel's language, with English for anything untranslated — and every edit action still needs `->mutateRecordDataUsing(fn (array $data, Model $record) => XForm::fillTranslations($data, $record))` — Spatie hands back one language, and a form editing all of them needs the whole document.

One trap in the uniqueness rule, which cost an afternoon. It ignores the record being edited so a name does not clash with itself, and it used to take that record from the `$record` a schema injects. **A schema is handed whatever record surrounds it**: on a resource or a relation manager that is the row being edited, but an action modal on a page falls back to *that page's* record — a `Menu` — and `whereKeyNot($menu->getKey())` silently excluded the category that happened to share the id, letting a duplicate straight through. So `uniqueFallbackValue()` now applies the exclusion only when the record is of the same model as the query, and a form opened from a table of arrays is handed the row explicitly (`MenuCategoryForm::configure($schema, $menuId, $editing)`). The injected parameter is typed `mixed` for the same reason — a custom-data table's record is an `array`, and `?Model` would be a TypeError.

## The panel is worked in a language too, and its labels are methods
Both panels carry a language switcher in the top bar (`resources/views/filament/language-switcher.blade.php`, hung on `USER_MENU_BEFORE`) and both list `SetLocale` in their own middleware stack — a panel does not run the `web` group, so the middleware that reads the language cookie has to be named there as well.

**It is a Filament dropdown, not a `<select>`.** It was a select with a hand-written border, chevron and padding, which read as a form field parked among controls that were not; the project owner asked for a better one. The trigger names the language in use, each language is a `dropdown.list.item` with `type="submit" name="locale" value="…"`, and the current one carries a check — so the choice posts with no JavaScript. Two things it must keep: the dropdown is **not** teleported, because the panel has to stay inside the `<form>` for those buttons to submit it; and the current locale is normalised through `Locale::fromRequestValue()` before it is compared, so an unrecognised application locale still shows a language rather than nothing.

The form posts to the host it was rendered on, because a cross-host post loses the session: the tenant panel uses `preferences.language.update` with the tenant's slug, and the product team's panel uses the root-domain `panel.language.update`. Both hit the same controller.

**Labels must be methods, not static properties.** A `protected static ?string $modelLabel = 'menu'` is evaluated when the class loads, before the request has been served, so it cannot read anything request-scoped. Use `getModelLabel()`, `getPluralModelLabel()` and `getNavigationGroup()` returning `__('panel....')`.

The panel's own labels are English and stay English: `lang/en/panel.php` is the only file, and a `lang/ta/panel.php` was deleted deliberately (`.ai/rules/lang.md`). What the switcher still changes is the **tenant's** words — a menu, item or charge name comes out of a translated column and follows the chosen language, so a Tamil-reading manager reads their own menu in Tamil with the panel's labels in English around it. **Roles, permissions, accounts and tenants** are English for a second reason: code refers to those names.

## Neither panel has a global search bar
`->globalSearch(false)` on both providers. The project owner had the topbar's search box removed outright: it searched a handful of resources by name, every one of them two clicks away in the sidebar, and cost a permanent field across the top of every page to save nothing.

Turning it off on the panel is what removes the field — Filament draws it whenever **any** resource is globally searchable — so the six tenant resources' `getGloballySearchableAttributes()` went with it rather than sitting dead. `TranslatedFields::searchableAttributes()` stays: `TranslatedFields::search()` uses it for ordinary table search, which is untouched. `LocalizationTest` asserts neither panel serves a `fi-global-search`, and it replaced a test about searching menus in Tamil from the top bar.

Putting it back means re-adding both the panel call and the per-resource attributes — and the attributes are not optional, because Filament otherwise matches the raw `jsonb` document, where every row has an `en` key and the search term "en" matches everything.

## Both panels navigate as a SPA, and prefetch on hover
`->spa(hasPrefetching: true)` on both providers, so moving between pages is a Livewire visit with a progress bar across the top rather than a browser load, and hovering a link fetches its page before the click. Links inside a panel carry `wire:navigate.hover`; a form post — the language switcher, for one — is unaffected, and so is anything pointing off the panel's host (Filament compares hosts, so the product team's link into a tenant's subdomain stays a real browser visit).

Deployment runs `php artisan optimize` and `php artisan filament:optimize` (`composer deploy`), which cache Filament's components and Blade Icons. Never run those locally: a component cache stops new resources and pages being discovered until it is cleared.

## Both panels are installable, and neither works offline
The project owner asked for the panels to be PWAs. Both providers hang `resources/views/filament/progressive-web-app.blade.php` on `PanelsRenderHook::HEAD_END`. Filament's base layout renders that hook on every panel page, sign-in included, and sets no manifest or theme colour of its own. The view links the panel's manifest and registers its worker, both served by `PanelProgressiveWebAppController`.

- **Under `/dashboard`, never the root.** A tenant's subdomain also serves the guest app, whose worker is scoped to `/`. A panel worker at the root would replace it. Scoped to `/dashboard`, it takes only the panel's pages, and takes them off the guest worker, which would otherwise keep copies of them. The script is at `/dashboard/service-worker.js`, whose default scope (`/dashboard/`) misses `/dashboard` itself, so it is served with `Service-Worker-Allowed: /dashboard`.
- **The worker does nothing.** It has no fetch handler and no cache: a panel page is a signed-in Livewire page, and a stale copy is worse than the browser's offline page. Installing buys a window of its own, not offline use.
- **The tenant panel's sign-in page is not installable.** It has no tenant, so there is no app to name. A tenant's panel installs as "{name} Dashboard", apart from its guest app, which installs under the bare name.
- **A switched-off tenant's panel is still installable.** The panel does not check `is_active`, so neither does its manifest; only the guest app's does. An unknown subdomain is a 404.

Tests: `tests/Feature/PanelProgressiveWebAppTest.php`.

## No theming in the panel
A tenant chooses no colours and no light/dark default. `App\Enums\Appearance` has two cases and lives on the phone. Do not add a theme section back without asking.

The Settings page has three sections — **Contact**, **Tax** and **Opening hours** — and no others. Contact and Tax sit side by side; the week needs the full width and goes underneath.

- **Contact:** the email and three numbers a tenant is reached on — phone, alternate phone and landline.
- **Tax:** the GSTIN, then a **This is a union territory (UTGST, not SGST)** toggle (`is_union_territory`), because a tenant states where it is and nothing infers it from an address (`.ai/rules/enums.md`); it is `live()`, and the second rate's label follows it, reading SGST or UTGST. It was a three-way select over a `GstTreatment` enum until IGST was dropped — a bill here is always an intra-state supply, so what was left was a yes-or-no. Then **CGST** and **SGST** as separate percentages, because that is how GST is levied and how an invoice has to show it; the two are this tenant's default, and an item with a `tax_rate` of its own is halved at that instead. The two are `live(onBlur: true)` and a `Text` prime under them adds them up as they are typed, so nobody types the total as well. A **Use this one rate for everything, ignoring item codes** toggle (`tax_overrides_item_rates`, renamed from "Tax every item at this rate") makes the tenant's rate beat an item's own, and the two rate fields are **editable only while it is on** — with it off, every item takes its rate from the code picked on it, so a number typed there would not be what anything is taxed at. They stay `dehydrated()` while disabled, because the stored rate is still what a **charge** is taxed at; `prices_include_tax` says whether the menu's prices already carry it. `Settings::readableRates()` / `::storableRates()` are the only place a rate is converted, so the rounding is done once.
- **Opening hours:** seven rows, one per `App\Enums\Weekday`, each a day name, a **Closed** toggle and two `ClockTimePicker`s. The toggle is `live()` and the two times are hidden — and stop being required — on a day the tenant is closed, replaced by a quiet "Closed all day" so the row does not read as one that failed to render. Only the first row carries labels; the rest `hiddenLabel()` them, so it reads as a table rather than as 28 labelled fields. Each row is a **twelve**-column `Grid` — name 2, toggle 2, each time 4 — and it **must** call `->gridContainer()`: these are container-query breakpoints, and without it `@md` never matches, every day falls back to the two-column `default`, and the week renders as fourteen half-empty rows. That is exactly what happened, and the outer Contact/Tax grid on the same page had it right the whole time.

The hours are not `tenant_settings` columns: they are a `tenant_opening_hours` row per day, filled into the form's `hours` state by `readableHours()` and written back by `storeHours()`, which `updateOrCreate`s each day and blanks the times of a closed one. A tenant that has never opened this page has **no rows at all**, which reads as always open — never as permanently shut.

There was a **Trading** section, with one pair of opening times and an "Accepting orders" toggle. Both are gone: one pair of times could not say that a tenant shuts on Mondays, and a switch that had to be flipped by hand twice a day is what opening hours are for.

Charges are **not** a section of it any more: they are the Charges page (`App\Filament\Tenant\Resources\Charges\ChargeResource`), beside Settings in the navigation and behind the same `settings.manage` permission, because a tenant may levy any number and each is limited to some menus. Every rate and amount there is typed the way a person says it — "10" percent, "20" rupees — and stored the way the rest of the application stores its kind: rates in basis points, money in minor units. `ChargeForm::storeValue()` / `::fillValue()` are the only place that conversion happens, through `PricingFields`. A charge a tenant does not want is switched off rather than set to zero. (For a service charge that distinction is the point: the CCPA's 2022 guidelines make it voluntary.)

## Form fields carry no helper text
A label and a sensible input say what a field is. A paragraph under every one of them turned the item form into a page and a half of prose to fill in one line of prices, and an admin who fills that form daily reads none of it after the first time.

So: no `helperText()` on a form field, and no `->description()` on a form section. Where a field genuinely needs explaining, the fix is usually a better label, a `placeholder` that shows what happens if it is left empty (see the tax rate, which shows the tenant's own rate), or a `suffix`/`prefix` that names the unit.

Three things are deliberately **not** covered by this and stay: empty-state headings and descriptions, which is where a tenant with nothing set up needs telling what the page is for; the `modalDescription()` on a destructive action, because what a delete takes with it cannot be inferred from a button; and validation messages, which explain a refusal that has already happened.

A conditional table `description()` — one shown only while an action is unavailable — was tried on the items page to explain how to enable dragging, and taken out again. The rule is not "no permanent prose", it is **no prose**: a control that only appears once a filter is set is discoverable by using the filter, and a sentence saying so is a sentence to read every time you visit the page and do not need it.

## Every product team page follows one pattern
Standing instruction from the project owner (2026-12-02): every page of the **product team panel** looks and reads the same — same layout, same buttons, same type. **The tenant panel follows later**; until it is converted, do not copy these into it piecemeal. A new platform page must follow every point below.

**Set once, for the whole panel** — `App\Filament\PanelConventions::apply()`, from `PlatformPanelProvider`'s `bootUsing()`, so it holds only for the panel that calls it:
- **Save/Cancel** are sticky at the foot of the screen and end-aligned on every create, edit and settings page (`BasePage::stickyFormActions()` / `alignFormActionsEnd()`). Filament draws end alignment as `flex-row-reverse`, so the default order shows as Cancel, Save at the right edge; never reorder them in PHP. Do not redeclare `$formActionsAreSticky` / `$formActionsAlignment` on a page.
- The form buttons named `create`, `save` and `cancel` get their icons (plus, check, cross) by name. A page that sets its own still wins.
- **View, Edit and Delete are icon buttons named by a tooltip** wherever they appear — a table row or a page header (`ViewAction`/`EditAction`/`DeleteAction::configureUsing()`; View is gray). Do not add `->iconButton()->icon()->tooltip()` at a call site.
- **A form modal's buttons are end-aligned** like a page's; a confirmation keeps Filament's centred layout.

**Navigation** (project owner, 2026-12-02): Dashboard, then **Users** and **Tenants** ungrouped (`$navigationSort` 10, 20), then the **Access control** group (Roles, Permissions), then **Configuration** (Tenant types) last — the group order is `PlatformPanelProvider`'s `navigationGroups()`. Filament draws ungrouped items before any group, which is what puts the everyday two first. A new resource goes in a group unless it is used as often as those two; something set up once and rarely changed goes in Configuration.

**Per page:**
- **No view pages.** Standing instruction from the project owner (2026-12-02): no resource in this panel has a `view` page or an infolist, and no table has a `ViewAction`; clicking a row opens its edit page. A resource with no edit page (Permissions) shows everything worth reading on its list, and its rows open nothing. Do not add a view page back.
- **Layout.** A record with settings beside its content is a `RecordLayout` (`App\Filament\Schemas\RecordLayout::make(main: [...], aside: [...])`): main two-thirds for what the record *is*, aside for how it is set up — tenants (aside: status, limits) and accounts — the create page's aside asks where it belongs; the edit page's aside is **Status** (the Active toggle) and read-only **Details** (where it belongs, first signed in, created), because where it belongs cannot be changed (`.ai/rules/users.md`). Read-only facts in a form are `TextEntry` components, which a schema takes beside fields. A page whose content is one thing is single-column instead: the **role form** is the name, then the permissions full width with **vertical tabs** (categories down the left), because an aside holding one field read as empty. Sections are `->compact()` with an icon, no `description()`, no helper text; fields sit two to four to a row (`->columns(['default' => 1, 'lg' => n])`). Tuned for a laptop; below `lg` the aside stacks, which still satisfies "Panels work at every width" below.
- **Headings.** An edit page uses `App\Filament\Concerns\HeadsPageWithRecord`: the heading is the **record's name** (never "Edit …"), the subheading a one-line summary from the resource's static `recordSummary(Model $record)` — an account's email · where it belongs; a role's Built in/Custom · permissions · accounts; a permission's label · category; a tenant's host · type · state. A summary that counts reads counts loaded with the record (`getRecordRouteBindingEloquentQuery()->withCount(...)`) or the duplicate-query guard throws.
- **Create pages** are titled **"New …"** (`getTitle()`), the same words as the list page's `CreateAction` button, which carries `->label('New …')` and the plus icon.
- **Delete is shown only where it would succeed.** A header or row `DeleteAction` carries `->visible(fn ($record) => XResource::canDelete($record))` — the role edit page offered Delete on built-in roles and led to a 403 — or, where *why* matters, is disabled with the reason as its tooltip (tenant types). No bulk delete where deleting is a per-record question.
- **Nothing hidden leaves a gap.** When a section's content does not apply, say so in it with a gray `Text` rather than hiding the section (an account on the product team: "…they need no role").
- **A record is edited on its own page, never in a modal** (project owner, 2026-12-02), however few its fields: tenant types were a modal on their list and were moved to pages. A modal is for an action on a record (deleting, confirming) or for adding one from inside another form (the tenant form's "new type" option), and is sized to its form.

A form that fits the screen beats a column of full-width sections. Put related fields in a few `->compact()` sections and lay them side by side in a `Grid` with `->gridContainer()` and container breakpoints (`'@3xl' => 3`), so the same form sits side by side on a page and stacks in a modal — see `MenuForm`. The project owner found the menu's Edit tab, then four stacked sections, took far too much space.

Every icon-only action carries a `tooltip()` naming it; `iconButton()` alone leaves a pencil and a bin to be guessed at. On the menu page a row's actions are separate icon buttons, each with its tooltip and a colour for what it does. An `ActionGroup::buttonGroup()` strip was tried there first, and it drew misaligned icons and a solid red delete button (`.ai/rules/menus.md`).

A time of day is `App\Filament\Forms\Components\ClockTimePicker`: hour, minute and AM/PM columns in Filament's own dropdown, its state `HH:MM`.
- **Why not the alternatives:** Filament's `TimePicker` drew three small number boxes, and the browser's own picker looked different in every browser. The project owner asked for a clock picker.
- **Rule:** use it for any new time field.
- **Styling:** inline, from Filament's colour variables.

## Several choices are a multi-select dropdown
The project owner's standing instruction: a field that takes several values is `Select::make()->multiple()`, never a `CheckboxList` — **except roles and permissions** (below). Today that is:
- **An item's diet marks** (`menu_items.diets`), because most vegetarian items are vegan as well. A closure rule refuses a contradictory pair, naming the two — and it is wrapped as `->rule(fn (): Closure => ...)`, because Filament evaluates a closure handed to `rule()` to *produce* a rule and injects its parameters, so a bare `($attribute, $value, $fail)` rule fails with "`$attribute` was unresolvable".
- **A charge's menus.**

**Roles and permissions are checkboxes, Filament Shield's layout.** On 2026-12-02 the project owner found the access screens unfriendly and asked for Shield; Shield itself was turned down because it replaces this app's ~18 `subject.ability` permissions with ~150 generated per-resource ones and regenerates every policy. What was taken from it is the look:
- **A role's permissions** (`RoleForm`): a tab per `PermissionGroup` whose badge counts what is ticked, each a `CheckboxList` with `bulkToggleable()` and the permission's `description()` under its label. A category with nothing in it has no tab.
- **An account's roles**, in both panels: `App\Filament\Schemas\RoleFields::roles()`, a checkbox per role with `Role::description()`. The tenant panel passes `assignableWithinTenant: true`. On the product team's form the roles section is hidden while the account is on the product team, because Gate::before already grants them everything.

The state is the same array as before, so the actions that save it did not change.

## No number is negative, and none carries arrows
Every numeric field declares `minValue()` of 0 or more. Filament renders it as the input's `min`, and the server refuses on it.

Both panels also hang `resources/views/filament/number-inputs.blade.php` on `HEAD_END`:
- **Arrows:** inline CSS hides the browser's spin buttons.
- **Typing and pasting:** one listener on the page refuses `-`, `+` and `e`, typed or pasted.
- **Wheel:** it stops the mouse wheel turning a focused number.

The project owner asked for both. A new numeric field needs only its `minValue()`.

## Every table's search box is 24rem wide
Filament sizes a table's search field to its placeholder and offers no setting for its width, so `resources/views/filament/table-search.blade.php` sets `.fi-ta-search-field` to 24rem from 640px up, hung on `HEAD_END` in both panels like `number-inputs` (project owner, 2026-12-02). Below that the field already takes its row. `PanelTableSearchTest` checks both panels serve it.
