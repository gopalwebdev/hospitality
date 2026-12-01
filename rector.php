<?php

declare(strict_types=1);

use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\CodeQuality\Rector\Isset_\IssetOnPropertyObjectToPropertyExistsRector;
use Rector\Config\RectorConfig;
use Rector\Php74\Rector\Closure\ClosureToArrowFunctionRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use Rector\ValueObject\PhpVersion;
use RectorLaravel\Rector\ClassMethod\MakeModelAttributesAndScopesProtectedRector;
use RectorLaravel\Rector\ClassMethod\ScopeNamedClassMethodToScopeAttributedClassMethodRector;
use RectorLaravel\Rector\FuncCall\AppToResolveRector;
use RectorLaravel\Set\LaravelSetList;

/*
 * Rector runs in CI as a check (`composer refactor:check`, a dry run that fails
 * on any pending change) and locally as a fixer (`composer refactor`). Every
 * set below either applies cleanly today or guards against a pattern coming
 * back; anything that would churn the codebase for taste alone is left out.
 *
 * This application is served by FrankenPHP in worker mode, through Laravel
 * Octane: a worker boots once and serves many requests from the same process.
 * Rector has no Octane or FrankenPHP rule set, so it is PHPStan that enforces
 * it (`checkOctaneCompatibility` in phpstan.neon). Nothing configured here may
 * introduce request state into a singleton or a static property, and nothing
 * may reach for Octane's Swoole-only APIs, which FrankenPHP does not provide;
 * see "Code must be safe under Octane" in .ai/rules/app.md. The worker script
 * Octane generates (public/frankenphp-worker.php) is gitignored and outside
 * the paths below, and must stay that way: it is regenerated, not edited.
 */
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    // Kept inside the project, so CI can carry it between runs
    // (.github/workflows/ci.yml). storage/framework/cache is gitignored.
    ->withCache(__DIR__.'/storage/framework/cache/rector', FileCacheStorage::class)
    ->withParallel()

    // PHP 8.5, named outright rather than read from composer.json, so the
    // target is visible here and cannot drift if the constraint is loosened.
    ->withPhpVersion(PhpVersion::PHP_85)
    ->withPhpSets(php85: true)

    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        earlyReturn: true,
        instanceOf: true,
        privatization: true,
        carbon: true,
        rectorPreset: true,
    )

    // The upgrade sets for the installed Laravel version, picked from
    // composer.lock, so a framework upgrade brings its own rules with it.
    ->withComposerBased(laravel: true)
    ->withSets([
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
        LaravelSetList::LARAVEL_IF_HELPERS,
        LaravelSetList::LARAVEL_ELOQUENT_MAGIC_METHOD_TO_QUERY_BUILDER,
        // Generic Builder types on scopes and relation closures, which is
        // what lets Larastan check what flows through them.
        LaravelSetList::LARAVEL_TYPE_DECLARATIONS,
        LaravelSetList::LARAVEL_TESTING,
        LaravelSetList::LARAVEL_FACADE_ALIASES_TO_FULL_NAMES,
        LaravelSetList::LARAVEL_CONTAINER_STRING_TO_FULLY_QUALIFIED_NAME,
        LaravelSetList::LARAVEL_ARRAYACCESS_TO_METHOD_CALL,
        LaravelSetList::LARAVEL_ARRAY_STR_FUNCTION_TO_STATIC_CALL,
    ])
    ->withImportNames(importShortClasses: false)
    ->withSkip([
        // Migrations are a historical record; rewriting old ones to today's
        // idiom makes diffs that say nothing about what the schema does.
        __DIR__.'/database/migrations/*',

        // Cache directories, should a run ever be pointed at the whole tree.
        __DIR__.'/storage/*',

        // This application resolves out of the container with app(), which is
        // what the framework's own skeleton and every file here already uses.
        AppToResolveRector::class,

        // The Laravel skeleton does not declare strict types, and neither does
        // this application. Turning it on is a decision to take deliberately,
        // not a refactor to have applied on the way past.
        SafeDeclareStrictTypesRector::class,

        // Query scopes here are written public on purpose, so that they read
        // the same way from a test as they do from the model.
        MakeModelAttributesAndScopesProtectedRector::class,

        // Scopes stay `scopeName()` methods. A #[Scope] method is meant to be
        // protected (a public one breaks Model::name() static calls), which
        // collides with the rule above, and .ai/rules names scopes by their
        // scopeName() form throughout.
        ScopeNamedClassMethodToScopeAttributedClassMethodRector::class,

        // Pest rebinds the closures it is handed so that $this is the test
        // case or the expectation. An arrow function captures $this where it
        // was written instead, which at file scope is nothing at all.
        ClosureToArrowFunctionRector::class => [
            __DIR__.'/tests',
        ],

        // isset() is the only safe test for a typed property that has never
        // been assigned — comparing it to null raises an Error instead. It is
        // also what the framework itself uses for these properties.
        IssetOnPropertyObjectToPropertyExistsRector::class,
    ]);
