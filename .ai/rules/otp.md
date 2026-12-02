---
paths:
  - 'app/Actions/OneTimePasswords/**'
  - 'app/Filament/Auth/**'
  - 'app/Filament/*/Auth/**'
---

# Otp

## Sign-in codes are emailed inline
SendOneTimePassword sends `SignInCodeNotification` **inline**: it is a plain `Notification`, not a `ShouldQueue` one, so the mail goes out on the request that asked for the code. The project owner had the queue taken out altogether (`.ai/rules/config.md`) — a code waiting on a worker nobody is running is a sign-in that never happens, which is exactly how it failed. A code that arrives after it expires is useless, so do not put this back behind a queue without a worker running in every environment.

All mail, not only sign-in codes: local sends to Herd's mail server over SMTP (read it with `herd mail:latest`), and because sending is inline, asking for a code fails outright when that server is not running; staging and production set `MAIL_MAILER=brevo`, Brevo's HTTP API (`symfony/brevo-mailer`, registered in `AppServiceProvider::configureMailTransports()`, key in `BREVO_API_KEY`) — the key is never committed, and `MAIL_FROM_ADDRESS` must be a sender verified in Brevo. Brevo refuses calls from IPs not authorised on the account (`Unauthorized IP address`), so a new server needs its IP allowed there, or the restriction turned off.

When the mail service refuses a code (a `TransportExceptionInterface`, Brevo's unauthorised IP among them), `SendOneTimePassword` retires the code nobody received and rethrows; `OtpLogin::issueCode()` reports it and the page says "Our email service did not accept the message" — under the address field on step one, as a toast on a resend — instead of failing the request.

`otp.log_codes` additionally writes the code in the clear to the `otp` log channel. It defaults to **off** and is off in `.env` too, at the project owner's instruction: codes are not to be written to a log. Enabling it anywhere real is a credential leak. Tests turn it on through the `captureIssuedCodes()` helper in tests/Pest.php, which reads the codes out of a file of its own.

Only a bcrypt hash of the code is stored. Issuing a new code retires any outstanding one for that user, and each code tolerates `otp.max_attempts` wrong guesses before it burns.

## The panel says when an address has no account — deliberately
`requestCode()` refuses an address with no usable account, with a validation error, before any code is issued. This is a knowing trade: it tells an attacker which addresses are real, and it is accepted because these are two small internal panels where the UX of "there is no account for that email address" beats silence.

Do not "fix" this back to a uniform response without asking. If this ever fronts public sign-up, revisit it.

## A code goes only to an active account of the panel it is asked from
Before any code is issued, `OtpLogin::issueCode()` checks three things, in this order: the address has an account; that account may use **this** panel (`mayUseThisPanel()`); it is not blocked (`users.is_active`). The first two failing read the same — "There is no account for that email address" — and a blocked account is told it is blocked. `findUser()`, which signs in, asks all three again.

On a tenant's subdomain the panel is narrowed to **that tenant**: `Tenant\Auth\Login` takes the subdomain's `{tenant}` in `mount()` (Livewire passes route parameters by name; tests pass `['tenant' => 't1']`) into a `#[Locked]` `tenantId`, and only an account on that tenant's roster — or the product team, who open every tenant's panel from the platform's "Open dashboard" — is sent a code. Before this, an account of any tenant was sent a code on every subdomain and only refused after signing in.

## No limits and no waiting on asking for a code
On the project owner's instruction, nothing on the sign-in page — or on the code that confirms a new account (`CreateUser`) — is rate limited or makes anyone wait. `ThrottleOneTimePasswordRequests`, `OtpRequestOutcome`, the `otp.max_sends` / `resend_cooldown` / `send_window` settings, Filament's own `rateLimit(5)` on the login page, the resend countdown and every "Hold on" message were all removed. "Resend code" is always offered on step two and each new code retires the last. Do not bring back a cooldown, a per-address allowance or a countdown without asking.

What still guards a six-digit code against guessing is per code, not per request: `otp.max_attempts` wrong tries burn it and `otp.ttl` minutes expire it. Neither holds anyone up — a burnt or expired code is replaced at once with "Resend code". Keep `max_attempts`: with requests unlimited, it is the only brute-force guard left.

## The sign-in page's shape
`OtpLogin` is two steps in one component. Step one is the address and a "Continue" button. Step two hides the address field and names the address in the subheading; the address the code went to is held in the `#[Locked]` `codeSentTo` property, and `authenticate()` signs in that address only, never whatever `data.email` claims. The code is Filament's `OneTimeCodeInput` (one box per digit, paste and OS autofill, `submitOnCompletion()`), so typing the last digit signs in. Its `extraAlpineAttributes()` add a `paste` handler on the boxes, so a pasted code fills them from the first whichever box has focus, with spaces or text around it stripped, and put the cursor back in the first box whenever the code is cleared. A wrong code is cleared on the server, so the next try starts empty from box one. Both panels' sign-in pages, every tenant's included, are thin subclasses of `OtpLogin`, so this is one behaviour; `OtpLoginTest` runs these checks against both through the `sign-in pages` dataset. Errors are inline under the field; the only toasts are a resend's outcome. The look — tinted background, card, larger code boxes — is `resources/views/filament/auth/sign-in-styles.blade.php`, inline CSS rendered inside the page so it touches no other page. The primary button row is keyed per step so Livewire redraws it rather than patching one step's button into the other's.

## Only the code that was issued signs anyone in, in every environment
On the project owner's instruction there is **no master code and no bypass**: a hard-coded `020198` that signed anybody in, and a local-only branch that accepted any code at all, were both removed. `VerifyOneTimePassword` checks the newest outstanding code and nothing else, locally included — read a local code with `herd mail:latest`. Do not bring back a master code, an environment-driven bypass or a "just for staging" variant. Tests pin that `020198` is refused and that a wrong code is refused on a local machine.
