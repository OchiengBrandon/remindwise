# Architecture & Implementation Decisions

Each entry: date · context · decision · consequences. Newest at the bottom of each milestone section.

## M01 — Foundation

### D-001 · Starter kit ships Inertia 3 (spec says Inertia 2)
- **Context:** CLAUDE.md §2 names "Inertia 2 + React 19". The official Laravel 13 React starter kit (`laravel/react-starter-kit@dev-main`, Dec 2026) ships `inertiajs/inertia-laravel ^3` and `@inertiajs/react ^3`.
- **Decision:** Use Inertia 3 as shipped by the official kit. The spec's intent ("official Laravel React starter kit") wins over the pinned major.
- **Consequences:** Deferred props, partial reloads, prefetch and polling used by later specs are all available in v3.

### D-002 · Standard Vite + ESLint + Prettier + Vitest instead of the kit's `vite-plus`
- **Context:** The kit now uses the `vite-plus` (`vp`) meta-toolchain. CLAUDE.md §2 requires ESLint, Prettier, Vitest and `tsc --noEmit`.
- **Decision:** Replaced `vite-plus` with Vite 8, ESLint 9 (typescript-eslint, react, react-hooks), Prettier 3 (+ tailwind plugin) and Vitest 5 (jsdom + Testing Library). `npm run check` = tsc + eslint + prettier --check + vitest.

### D-003 · Self-hosted variable fonts (Inter, Geist) via @fontsource
- **Context:** The kit downloads fonts from fonts.bunny.net at build time. Spec 18 lets tenants pick Inter or Geist; cPanel builds run in CI, and privacy rules discourage third-party font CDNs.
- **Decision:** `@fontsource-variable/inter` and `@fontsource-variable/geist` bundled by Vite; the active family is a CSS variable (`--app-font`) set from the `branding.font_family` setting.

### D-004 · Starter-kit auth features kept: 2FA, passkeys, password confirmation. Registration & email verification removed
- **Context:** Remindwise users join through invitations (spec 01 §5) or are created by the platform/onboarding flow; public self-registration is not in the spec screens list.
- **Decision:** Ran the kit's feature installer with `2fa, passkeys, password-confirmation`. Invitation acceptance verifies email ownership, so Fortify email verification is not needed.

### D-005 · Pest 4 with PHPUnit 12; tests run on MySQL
- **Decision:** `pestphp/pest ^4` + `pest-plugin-laravel`. `phpunit.xml` defaults to MySQL `remindwise_test` (overridable via env) so behaviour matches production; parallel runs use `remindwise_test_N` databases. A `Smoke` test suite exists for the deploy pipeline (spec 24 §3.4). Architecture tests enforce strict types, no debug calls and no `env()` outside config.

### D-006 · Proxy-safe composer installs in cloud sessions
- **Context:** The Claude Code cloud egress proxy rejects GitHub zipball downloads.
- **Decision:** `scripts/composer-install.sh` tries a normal dist install, then falls back to git sources, seeds dist-only packages (phpstan) into composer's cache from git, and prunes `export-ignore` paths so `vendor/` matches dist archives. CI and production use plain `composer install`.

### D-007 · `.env.example` limited to bootstrap keys (+ APP_DEBUG)
- **Decision:** Only the keys allowed by CLAUDE.md §1 plus `APP_DEBUG` (framework error display, infra-level). Mail, branding, product name etc. are DB settings.

### D-008 · One PDF library for both runtime modes: spatie/laravel-pdf v2
- **Context:** CLAUDE.md §2 lists spatie/laravel-pdf (Browsershot) for vps and barryvdh/laravel-dompdf for shared.
- **Decision:** spatie/laravel-pdf v2 ships both a Browsershot and a DomPDF driver behind one builder, so `barryvdh/laravel-dompdf` is not needed. `App\Support\Pdf\PdfRenderer` is bound by `RuntimeServiceProvider` with the driver from `RuntimeMode` (`browsershot` on vps, `dompdf` on shared). DomPDF remote fetching stays disabled (SSRF).

### D-009 · Runtime mode resolution
- **Decision:** `config/queue.php`, `cache.php`, `broadcasting.php` and `laravel-pdf.php` derive their defaults from `REMINDWISE_RUNTIME_MODE` (explicit `QUEUE_CONNECTION`/`CACHE_STORE` still win so tests can use `sync`/`array`). `App\Support\Runtime\RuntimeMode` exposes the mapping; only providers/bindings read it. The frontend receives `runtime.live.transport` (reverb|polling) as a shared prop.
- Horizon runs three supervisors (critical; workflows+sms+email; default+integrations+imports+reports) in vps mode.
