---
paths:
  - rector.php
---

# Rector Php

## Rector targets PHP 8.5 and keeps scopes as public scopeName() methods
rector.php names PHP 8.5 outright (withPhpVersion + php85 set) rather than reading composer.json. Laravel upgrade rules come from withComposerBased(laravel: true), so they follow composer.lock. ScopeNamedClassMethodToScopeAttributedClassMethodRector is skipped on purpose: scopes stay public `scopeName()` methods (a public #[Scope] method breaks Model::name() static calls, and .ai/rules refer to scopes by that name). The app is served by FrankenPHP in worker mode through Octane; Rector has no Octane or FrankenPHP set, so PHPStan's checkOctaneCompatibility is the guard, and Octane's Swoole-only APIs must not be used.

## PHPStan runs at level max with nothing ignored
On the project owner's instruction phpstan.neon is `level: max` with **no baseline, no `ignoreErrors`, no `@phpstan-ignore` and no inline `@var` overriding an inferred type**. A new error is fixed in code. It also enables checkOctaneCompatibility, checkModelAppends, checkUninitializedProperties and checkDynamicProperties; checkModelProperties is off (53 errors, mostly Larastan misreading generic builders). `tests/` is analysed too, at the same level. Pest documents a test closure's `$this` as its `TestCall`; `tests/PHPStan/PestTestCaseClosureThis.php` (registered under `services` in phpstan.neon) tells PHPStan it is `Tests\TestCase`, which is what Pest binds at runtime, and Pest's own `extension.neon` is included. Typed helpers in tests/Pest.php carry the rest — `componentOf()` / `tableOf()` / `tableRecords()` for a Livewire test's component, `actionModalHtml()`, `panelOf()`, `roleNamed()`, `settingsOf()`, `signInAs()` (helpers run outside the closure, where `test()` is Pest's proxy), `translationOf()`, `jsonInteger()`, `pendingArtisan()`. A test closure's `@param` docblock is ignored like any other closure's, so a dataset that hands a test typed values is a bound dataset with typed parameters, not a `Closure $setUp`. A matcher returns `Pest\Mixins\Expectation`, which has no typed `->not`: write `->and($x)->not->…` rather than chaining `->not` off a matcher.

How `mixed` is narrowed, so it stays consistent:

- **Form state, action arguments and `$data`** go through `App\Filament\Schemas\FormData` (`fields()`, `integer()`, `integerOrNull()`, `integers()`, `text()`, `strings()`), or Filament's typed `$get->string()` / `->integer()` / `->float()`. Never `(int) $data['x']` — casting `mixed` fails at max.
- **Money and rates typed into a form** go through `PricingFields::typedNumber()` / `storedInteger()`, which refuse a non-number rather than storing zero.
- **A model's key is `->id`, not `getKey()`**, wherever the type matters: Larastan types `id` as `int` and `getKey()` as `mixed`. Beware that an *unsaved* model's `id` is null at runtime whatever the type says (see the arrangement rows in .ai/rules/menus.md).
- **Config is read typed**: `config()->string()`, `->integer()`, `->boolean()`.
- **Aggregates** (`max()`, `sum()`, raw `selectRaw` columns, `getAttribute('x_count')`) come back `mixed`: check with `is_numeric()` before casting.
- **Closures passed as arguments cannot be typed by a docblock** — PHPStan ignores `@param` there. Type the parameter natively, move the body into a typed method (`MenuController::orderableItems()`), or narrow at runtime (`MenuArrangementTable::row()`).
- **`__()` is typed `string|array`**; where a string is needed, narrow it (`MenuArrangementTable::text()`). Both tools cache under storage/framework/cache/, which CI restores (see .ai/rules/workflows.md).
