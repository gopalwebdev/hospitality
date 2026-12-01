<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * The response headers every surface carries: both panels, the guest app and the welcome page.
 *
 * Registered globally rather than on the `web` group, because a Filament panel
 * does not run that group — the same reason `SetLocale` is listed on each
 * panel. A header set in one place cannot be forgotten on a page added later.
 *
 * The Content-Security-Policy is nonce-based. A fresh nonce is set on Vite
 * before the response renders; Vite's own tags, Livewire's, Filament's layout
 * and every inline <script> in resources/views carry it, so injected script
 * and inline event handlers are refused — there is no 'unsafe-inline' for
 * scripts anywhere. The one concession is 'unsafe-eval' on panel pages:
 * Alpine evaluates the x-data / x-on expressions Filament renders, and
 * Livewire runs @script blocks, through the Function constructor. The guest
 * app and the welcome page are React and get no 'unsafe-eval'. Styles keep
 * 'unsafe-inline' (style attributes are everywhere in Filament; a nonce on
 * style-src would switch that off).
 */
class AddSecurityHeaders
{
    /**
     * A year, which is the minimum any HSTS preload list accepts.
     */
    private const int STRICT_TRANSPORT_MAX_AGE = 31_536_000;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // A new nonce for every request. Under Octane the Vite instance
        // outlives the request, so it must never carry the last one over.
        Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set(
            config()->boolean('app.csp_report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy',
            $this->contentSecurityPolicy($request),
        );

        // SAMEORIGIN rather than DENY: the guest app embeds a tenant's uploaded
        // PDF in an iframe of its own origin (pages/guest/document.tsx), and
        // DENY would blank it. Nothing here is meant to be framed by anyone else.
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // An uploaded file is served back under the type it was stored with;
        // this stops a browser guessing something more dangerous from content.
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // A tenant's subdomain is its own name. Full URLs stay inside the
        // origin and only the origin leaves it.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Nothing in either surface asks for these, so nothing may.
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // Only over TLS: sending it over plain HTTP is meaningless, and in
        // local development it would pin a browser to https for the whole
        // .test domain long after the work is finished.
        if ($request->secure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age='.self::STRICT_TRANSPORT_MAX_AGE.'; includeSubDomains',
            );
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        $nonce = "'nonce-".Vite::cspNonce()."'";
        $dev = $this->viteDevServer();
        $uploads = $this->uploadsOrigin();
        $isPanel = str_starts_with((string) $request->route()?->getName(), 'filament.');

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", $nonce, $isPanel ? "'unsafe-eval'" : null, $dev['http']],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.bunny.net', $dev['http']],
            'font-src' => ["'self'", 'data:', 'https://fonts.bunny.net', $dev['http']],
            // Uploads on a bucket are previewed and uploaded straight to it.
            'img-src' => ["'self'", 'data:', 'blob:', $uploads, $dev['http']],
            'connect-src' => ["'self'", $uploads, $dev['http'], $dev['ws']],
            // The guest app shows a tenant's PDF in an iframe of its own origin.
            'frame-src' => ["'self'", 'blob:', $uploads],
            'media-src' => ["'self'", $uploads],
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'self'"],
        ];

        $policy = [];

        foreach ($directives as $directive => $sources) {
            $policy[] = $directive.' '.implode(' ', array_filter($sources));
        }

        if ($request->secure()) {
            $policy[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $policy);
    }

    /**
     * The Vite dev server's origin, while `npm run dev` is running locally.
     *
     * @return array{http: string|null, ws: string|null}
     */
    private function viteDevServer(): array
    {
        if (! app()->isLocal() || ! Vite::isRunningHot()) {
            return ['http' => null, 'ws' => null];
        }

        $hot = trim((string) @file_get_contents(public_path('hot')));
        $origin = $this->originOf($hot);

        return [
            'http' => $origin,
            'ws' => $origin === null ? null : (string) preg_replace('/^http/', 'ws', $origin),
        ];
    }

    /**
     * The bucket tenant uploads live on, when they are not on this server.
     */
    private function uploadsOrigin(): ?string
    {
        $disk = config('filesystems.disks.'.config()->string('filesystems.uploads'));

        if (! is_array($disk) || ($disk['driver'] ?? null) !== 's3') {
            return null;
        }

        foreach (['url', 'endpoint'] as $key) {
            $origin = is_string($disk[$key] ?? null) ? $this->originOf($disk[$key]) : null;

            if ($origin !== null) {
                return $origin;
            }
        }

        $bucket = $disk['bucket'] ?? null;
        $region = $disk['region'] ?? null;

        return is_string($bucket) && is_string($region) && $bucket !== '' && $region !== ''
            ? "https://{$bucket}.s3.{$region}.amazonaws.com"
            : null;
    }

    private function originOf(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
