{{--
    Every error page Laravel renders (404, 419, 500, 503, ...) extends this
    layout. It is styled inline on purpose: when the application has failed,
    the built assets may be what failed, so the page depends on nothing.
--}}
@php
    $code = (int) trim($__env->yieldContent('code'));

    $explanation = match (true) {
        $code === 404 => 'The page you were looking for is not here. It may have moved, or the link may be out of date.',
        $code === 403 => 'Your account is not allowed to open this page.',
        $code === 419 => 'This page sat open too long and its session expired. Go back and try again.',
        $code === 429 => 'Too many requests in a short time. Wait a moment, then try again.',
        $code === 503 => 'We are doing some quick maintenance. Please check back in a few minutes.',
        $code >= 500 => 'Something went wrong on our side. It is not anything you did. Please try again in a moment.',
        default => 'Something did not go as expected. Please try again.',
    };

    $isRetryable = $code >= 500 || in_array($code, [419, 429], true);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title') · {{ config('app.name') }}</title>
        <style>
            :root {
                color-scheme: light dark;
                --page: #f4f4f5;
                --card: #ffffff;
                --border: #e4e4e7;
                --text: #18181b;
                --muted: #71717a;
                --accent: #4f46e5;
                --accent-text: #ffffff;
                --badge: #fef2f2;
                --badge-text: #b91c1c;
            }

            @media (prefers-color-scheme: dark) {
                :root {
                    --page: #09090b;
                    --card: #18181b;
                    --border: #27272a;
                    --text: #fafafa;
                    --muted: #a1a1aa;
                    --accent: #6366f1;
                    --badge: #450a0a;
                    --badge-text: #fca5a5;
                }
            }

            * { box-sizing: border-box; }

            body {
                margin: 0;
                min-height: 100vh;
                display: grid;
                place-items: center;
                padding: 1.5rem;
                background: var(--page);
                color: var(--text);
                font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
                -webkit-font-smoothing: antialiased;
            }

            .card {
                width: 100%;
                max-width: 28rem;
                padding: 2.5rem 2rem;
                text-align: center;
                background: var(--card);
                border: 1px solid var(--border);
                border-radius: 1rem;
                box-shadow: 0 1px 2px rgb(0 0 0 / 0.04), 0 12px 32px rgb(0 0 0 / 0.08);
            }

            .icon {
                display: inline-grid;
                place-items: center;
                width: 3.5rem;
                height: 3.5rem;
                margin-bottom: 1.25rem;
                border-radius: 9999px;
                background: var(--badge);
                color: var(--badge-text);
            }

            .code {
                margin: 0 0 0.375rem;
                font-size: 0.8125rem;
                font-weight: 600;
                letter-spacing: 0.08em;
                text-transform: uppercase;
                color: var(--muted);
            }

            h1 {
                margin: 0 0 0.75rem;
                font-size: 1.5rem;
                line-height: 1.3;
                font-weight: 700;
                letter-spacing: -0.01em;
            }

            p.explanation {
                margin: 0 0 1.75rem;
                font-size: 0.975rem;
                line-height: 1.6;
                color: var(--muted);
            }

            .actions {
                display: flex;
                flex-wrap: wrap;
                gap: 0.75rem;
                justify-content: center;
            }

            .button {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-height: 2.75rem;
                padding: 0 1.25rem;
                border-radius: 0.625rem;
                border: 1px solid var(--border);
                background: transparent;
                color: var(--text);
                font: inherit;
                font-size: 0.9375rem;
                font-weight: 600;
                text-decoration: none;
                cursor: pointer;
            }

            .button.primary {
                border-color: var(--accent);
                background: var(--accent);
                color: var(--accent-text);
            }

            .button:focus-visible {
                outline: 2px solid var(--accent);
                outline-offset: 2px;
            }
        </style>
    </head>
    <body>
        <main class="card">
            <div class="icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
                </svg>
            </div>

            <p class="code">Error @yield('code')</p>
            <h1>@yield('message')</h1>
            <p class="explanation">{{ $explanation }}</p>

            <div class="actions">
                @if ($isRetryable)
                    {{-- No inline onclick: the Content-Security-Policy blocks inline handlers. --}}
                    <button type="button" class="button primary" data-reload>Try again</button>
                    <script nonce="{{ Vite::cspNonce() }}">
                        document.querySelector('[data-reload]')?.addEventListener('click', () => window.location.reload());
                    </script>
                @endif
                <a class="button{{ $isRetryable ? '' : ' primary' }}" href="{{ url('/') }}">Go to the home page</a>
            </div>
        </main>
    </body>
</html>
