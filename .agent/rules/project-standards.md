# Guest Management — Mandatory Project Rules

## 1. Server Permissions & Laravel Cache (CRITICAL)
- Web server runs as `www-data` while SSH/IDE runs as `it`.
- **NEVER** run `php artisan config:cache`, `php artisan route:cache`, or `php artisan view:cache` from the CLI, as files created by `it` break `www-data` write permissions and trigger Cloudflare Error 520.
- Always run `php artisan optimize:clear` instead after editing config, routes, or Blade views.
- Never manually `mkdir` inside `storage/` without ensuring `www-data` group ownership (`2775`).

## 2. Filament v3 Styling & Dark/Light Theme Rules
- Filament v3 uses pre-compiled Tailwind CSS. **NEVER** rely on uncompiled Tailwind utility classes in custom Blade views (`table-mapping.blade.php`, `manage-settings.blade.php`, `scan.blade.php`, `theme-styles.blade.php`).
- Write explicit, self-contained `<style>` CSS rules for custom components.
- Filament attaches `.dark` to `<html>`, **NOT** `<body>`. Always target `html:not(.dark)` for Light Mode overrides and `html.dark` for Dark Mode overrides—**NEVER** use `body:not(.dark)`.

## 3. Hosting, Cloudflare & Asset URLs
- Hosted behind Cloudflare proxy (Flexible SSL mode).
- Always output relative `/storage/...` paths for uploaded media (`floor-plans`, `branding`) instead of `Storage::url()` full domains, and never add HTTPS redirect rules in Laravel.

## 4. Workflow, Testing & Cleanup
- Always present a concise Confirmation & Implementation Plan before modifying files, and ask before running destructive commands.
- Run `vendor/bin/pint --test` and `php artisan test --compact` for verification.
- Always terminate any spawned headless Chrome/browser subagent processes when visual verification finishes so background tasks do not hang.

## 5. Ownership Attribution
- Preserve `AAA-05` (`2026`) copyright footers, `<meta>` tags, `X-Developed-By: AAA-05` middleware header, and `LICENSE`/`NOTICE` metadata.