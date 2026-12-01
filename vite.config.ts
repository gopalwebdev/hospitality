import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { relative, resolve } from 'node:path';
import { brotliCompressSync, constants, gzipSync } from 'node:zlib';
import type { Plugin } from 'vite';
import { defineConfig, lazyPlugins } from 'vite-plus';

/**
 * Every regular file under a build directory, walked from the top down.
 *
 * Only ever reads what Vite itself just wrote: symbolic links are skipped
 * rather than followed, and a path that would resolve outside the build
 * directory is refused, so nothing outside it can be read or rewritten.
 */
function builtFiles(root: string, directory: string = root): string[] {
    return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const path = resolve(directory, entry.name);
        const fromRoot = relative(root, path);

        if (fromRoot.startsWith('..') || resolve(root, fromRoot) !== path) {
            return [];
        }

        if (entry.isSymbolicLink()) {
            return [];
        }

        return entry.isDirectory()
            ? builtFiles(root, path)
            : entry.isFile()
              ? [path]
              : [];
    });
}

/**
 * A Brotli and a gzip copy beside every built text asset.
 *
 * Compressed once, at build time and at Brotli's highest quality, rather than
 * by the server on every request. Whatever serves /build — nginx with
 * `brotli_static` and `gzip_static`, or the CDN in front of Laravel Cloud —
 * hands each browser the copy its Accept-Encoding asks for. Node's own zlib
 * does both, so this needs no dependency.
 */
function precompress(): Plugin {
    return {
        name: 'precompress-built-assets',
        apply: 'build',
        writeBundle(options) {
            if (options.dir === undefined) {
                return;
            }

            for (const file of builtFiles(resolve(options.dir))) {
                if (!/\.(?:css|html|js|json|mjs|svg|txt)$/.test(file)) {
                    continue;
                }

                const source = readFileSync(file);

                // Below a kilobyte a compressed copy saves less than it costs.
                if (source.length < 1024) {
                    continue;
                }

                writeFileSync(
                    `${file}.br`,
                    brotliCompressSync(source, {
                        params: {
                            [constants.BROTLI_PARAM_QUALITY]:
                                constants.BROTLI_MAX_QUALITY,
                            [constants.BROTLI_PARAM_SIZE_HINT]: source.length,
                        },
                    }),
                );

                writeFileSync(
                    `${file}.gz`,
                    gzipSync(source, { level: constants.Z_BEST_COMPRESSION }),
                );
            }
        },
    };
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            // One entry per app. Inertia loads the page component as its own
            // chunk on top of these, so a guest downloads the guest entry and
            // one page, and never a byte of the welcome page or of Filament.
            input: [
                'resources/css/app.css',
                'resources/js/app.tsx',
                'resources/js/guest.tsx',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        // ssr: false at the plugin's own level — config/inertia.php's
        // ssr.enabled only tells the PHP HttpGateway not to dispatch to an
        // SSR renderer for the response it builds; it says nothing to Vite.
        // Left at the plugin's default, @inertiajs/vite looks for an
        // resources/js/ssr.tsx-shaped entry on every dev boot and, finding
        // none, still opens the /__inertia_ssr dev endpoint and warms an SSR
        // module graph that this app never uses — real work, on every
        // `npm run dev`, for a server nothing ever asks. See .ai/rules/js.md.
        inertia({ ssr: false }),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
        precompress(),
    ]),
    build: {
        rollupOptions: {
            checks: {
                // Rolldown warns when plugin hooks dominate a build, and here
                // they always will: the bundling itself is Rust and takes
                // well under a second, so the honest split is ~98% plugins on
                // any machine. The time is real work nothing can skip —
                // wayfinder's buildStart shells out to `php artisan
                // wayfinder:generate`, and babel runs the React Compiler over
                // every component — and the figure is a share rather than a
                // budget, so it cannot fall as the build gets faster. A check
                // that can only ever fire is noise: it turned every Laravel
                // Cloud deploy into "Finished with warnings" and would have
                // hidden a warning worth reading.
                pluginTimings: false,
            },
        },
    },
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    test: {
        // Tests live outside resources/js/pages so Inertia never mistakes one
        // for a page component.
        include: ['resources/js/tests/**/*.test.{ts,tsx}'],
        environment: 'happy-dom',
        setupFiles: ['resources/js/tests/setup.ts'],
        restoreMocks: true,
        // On GitHub Actions: annotate failures in place and write a JUnit
        // report for the CI summary, but no "Vitest Test Report" of its own —
        // the run has one summary, written by the `report` job, and it lists
        // failures only when there are some (.ai/rules/workflows.md).
        reporters: process.env.GITHUB_ACTIONS
            ? [
                  'default',
                  ['github-actions', { jobSummary: { enabled: false } }],
                  [
                      'junit',
                      {
                          outputFile: `${process.env.RUNNER_TEMP ?? '.'}/frontend-junit.xml`,
                      },
                  ],
              ]
            : ['default'],
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            // Generated by Laravel Boost; keep them exactly as the tool emits them.
            '.agents/**',
            '.ai/**',
            '.claude/**',
            '.cursor/**',
            '.junie/**',
            '.mcp.json',
            'AGENTS.md',
            'CLAUDE.md',
            'boost.json',
            '.github/**',
            'composer.json',
            // Build output and vendor-published assets are not ours to format.
            'public/**',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            entryPoint: 'resources/css/app.css',
        },
    },
});
