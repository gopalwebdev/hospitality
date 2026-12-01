{{--
    The sign-in page's own look, shared by both panels through OtpLogin.

    Inline because a panel is served Filament's compiled CSS only, with no
    general utilities to lean on (see filament/brand.blade.php). It sits inside
    the page's Livewire component, so it exists only while the sign-in page is
    on screen and leaves every other simple page alone. Colours are the panel's
    own primary, so each panel tints its sign-in page to match.
--}}
<style>
    .fi-simple-layout {
        background:
            radial-gradient(56rem 28rem at 50% -8rem, color-mix(in oklab, var(--primary-500) 16%, transparent), transparent 70%),
            var(--gray-50);
    }

    .dark .fi-simple-layout {
        background:
            radial-gradient(56rem 28rem at 50% -8rem, color-mix(in oklab, var(--primary-500) 14%, transparent), transparent 70%),
            var(--gray-950);
    }

    .fi-simple-main {
        margin-block: 2rem;
        padding: 2.25rem 1.5rem;
        box-shadow:
            0 0 0 1px color-mix(in oklab, var(--gray-950) 6%, transparent),
            0 1px 2px rgb(0 0 0 / 0.04),
            0 24px 48px -24px rgb(0 0 0 / 0.18);
    }

    .dark .fi-simple-main {
        box-shadow:
            0 0 0 1px rgb(255 255 255 / 0.08),
            0 24px 48px -24px rgb(0 0 0 / 0.6);
    }

    @media (min-width: 640px) {
        .fi-simple-main {
            margin-block: 4rem;
            padding: 2.75rem 2.5rem;
        }
    }

    .fi-simple-header-heading {
        font-size: 1.5rem;
        line-height: 2rem;
        font-weight: 600;
    }

    .fi-simple-header-subheading {
        line-height: 1.375rem;
    }

    .fi-otp-address {
        font-weight: 600;
        color: var(--gray-950);
        word-break: break-all;
    }

    .dark .fi-otp-address {
        color: var(--color-white, #fff);
    }

    .fi-otp-note {
        margin: 0;
        text-align: center;
        font-size: 0.8125rem;
        line-height: 1.25rem;
        color: var(--gray-500);
    }

    .dark .fi-otp-note {
        color: var(--gray-400);
    }

    /* The code boxes, centred and a touch larger than Filament's default. */
    .fi-simple-main .fi-one-time-code-input-ctn {
        margin-inline: auto;
    }

    @media (min-width: 400px) {
        .fi-simple-main .fi-one-time-code-input-ctn {
            gap: 0.625rem;
        }

        .fi-simple-main .fi-one-time-code-input-ctn > .fi-one-time-code-input-digit {
            width: 2.875rem;
            height: 3.25rem;
            font-size: 1.25rem;
            font-weight: 600;
        }
    }

    /* Field errors under the code boxes read centred with them. */
    .fi-simple-main .fi-fo-field:has(.fi-one-time-code-input-ctn) .fi-fo-field-wrp-error-message {
        text-align: center;
    }
</style>
