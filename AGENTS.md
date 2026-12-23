# Repository Guidelines

## Project Structure & Module Organization
- `clubcompete_prd.md` captures the product definition; keep it current when scope or terminology shifts.
- Bootstrap the WordPress plugin from `src/photo-competition-manager.php`, loading discrete modules from `src/includes/`.
- Group admin interfaces under `src/admin/`, public features under `src/public/`, shared utilities in `src/includes/Support/`, templates in `src/templates/`, and assets in `assets/`.
- Mirror the source layout in `tests/phpunit` and `tests/js` so failures map directly back to modules.

## Build, Test, and Development Commands
- `npx @wordpress/env start` spins up a disposable WordPress install with the plugin symlinked from `src/`.
- `npm run dev` (run inside `assets/`) watches JS/CSS via `@wordpress/scripts`.
- `npm run build` produces minified bundles for release packaging.
- `composer install` in the repository root provisions PHP dependencies and the WordPress core test scaffold.

## Coding Style & Naming Conventions
- Follow WordPress PHP coding standards: four-space indentation, snake_case functions, PascalCase classes inside the `PhotoCompetitionManager` namespace.
- Prefix hooks the plugin fires (`do_action()`, `apply_filters()`) with `photo_competition_manager_`; bare `./vendor/bin/phpcs` enforces it via `phpcs.xml`. Option keys and cron event names use `photo_comp_`.
- Use kebab-case for asset filenames and camelCase for JavaScript variables; keep React components in PascalCase.
- Update inline documentation blocks (`@since`, `@param`, `@return`) whenever signatures change.

## Testing Guidelines
- Use PHPUnit with the WordPress core test library; name files `tests/phpunit/<Module>/class-<name>-test.php`, with shared fixtures under `tests/phpunit/fixtures/`.
- Use WP factories to avoid touching real database tables inside automated tests.
- For JavaScript behavior, add Jest suites under `tests/js` and execute them with `npm run test:js`.
- Ship at least one happy-path and one validation test per new feature or bug fix before requesting review.

## Review Before You Open a PR

**Do not open a PR until the whole branch has been reviewed against `main`.** Agents: if you can't complete a step, tell the contributor what blocked it and stop. Do not open the PR.

1. **Simplify first**, because simplifying can introduce bugs of its own. In Claude Code, run `/simplify`.
2. **Then review the full diff** against the linked issue or, if there is none, the contributor's request. Use a separate reviewer agent if you have one. The `requesting-code-review` skill from [superpowers](https://github.com/obra/superpowers) works in Claude Code, Codex and other agents, and `/code-review` works in Claude Code. Without these, use your tool's equivalent.
3. **Check security**, with `/security-review` in Claude Code or by hand: capability checks and nonces, sanitized input, escaped output, prepared SQL, and who can see members' personal data and photos.
4. **Fix what you find**, and repeat steps 1 to 3 until only minor findings, or none, are left. If a bug was there before your change, open an issue for it or mention it in the PR. Don't widen the PR to fix it.
5. **Try it on a running site.** `make install`, then `make up`, starts WordPress in Docker with this checkout as the plugin. Log in as `admin` with the password `password`. Reproduce the problem first, then check that the change fixes it. `make check` must pass too, but passing tests aren't enough.
6. **Contributors: read the whole diff yourself.** If you can't explain what a line does and why it's there, find out or take it out. You are responsible for the change, whichever tool wrote it. Agents: ask the contributor to do this before you open the PR. Don't do it for them.

Repeat this after each round of changes.

In the PR description, say what the review found, what you fixed, and what you tested by hand. If the review found nothing, say so. `gh pr create --body` skips the PR template, so copy its sections from `.github/pull_request_template.md` yourself.

## Commit & Pull Request Guidelines
- Follow Conventional Commits (`feat:`, `fix:`, `docs:`), with the issue number at the end of the subject, such as `fix: … (#123)`.
- Keep pull requests focused on a single logical change; include a summary, testing notes, and screenshots or screencasts for UI-impacting work.
- When archiving competitions, pair repository updates with UI affordances (archive/restore links) and tests covering repository-state transitions.
- Update supporting docs (`clubcompete_prd.md`, schema diagrams, configuration samples) alongside code changes.
- Ensure local tests pass and planned CI pipelines succeed before merging.

## Security & Configuration Tips
- Validate uploads against MIME type, extension, and size limits before writing to `/wp-content/uploads/competitions/`.
- Store secrets (SMTP credentials, API tokens) in environment variables or `wp-config.php`; never commit them to the repository.
- Escape all output using WordPress helpers (`esc_html`, `wp_kses_post`, `esc_url_raw`) and sanitize request input before processing.
