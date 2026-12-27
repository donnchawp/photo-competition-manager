# Repository Guidelines

## Project Structure & Module Organization
- `clubcompete_prd.md` captures the product definition; keep it current when scope or terminology shifts.
- Bootstrap the WordPress plugin from `src/photo-competition-manager.php`, loading discrete modules from `src/includes/`.
- Group admin interfaces under `src/admin/`, public features under `src/public/`, shared utilities in `src/includes/Support/`, templates in `src/templates/`, and assets in `assets/`.
- Mirror the source layout in `tests/phpunit` and `tests/js` so failures map directly back to modules.
- To read WordPress core's source, look in the tests container (run `make up` first if it isn't running), e.g. `docker exec photo-competition-manager-tests-cli-1 grep -rn 'function wp_tempnam' /var/www/html/wp-admin /var/www/html/wp-includes`. Don't search for it from `/`: that scans the whole disk and takes minutes.

## Build, Test, and Development Commands
- `make up` starts a disposable WordPress install in Docker, with `src/` mounted as the plugin. Use it rather than `npx @wordpress/env start`, so that `make test` finds the same containers.
- `make dev` watches JS/CSS via `@wordpress/scripts`, but only builds into `assets/build/`. Run `make build` to see a change on the site.
- `make build` produces the minified bundles, and copies them to `src/assets/build/` where the plugin loads them.
- `make install` installs the PHP and JavaScript dependencies. WordPress's PHPUnit library comes with the Docker environment.

## Coding Style & Naming Conventions
- Follow WordPress PHP coding standards: four-space indentation, snake_case functions, PascalCase classes inside the `PhotoCompetitionManager` namespace.
- Prefix hooks the plugin fires (`do_action()`, `apply_filters()`) with `photo_competition_manager_`; bare `./vendor/bin/phpcs` enforces it via `phpcs.xml`. Option keys and cron event names use `photo_comp_`.
- Use kebab-case for asset filenames and camelCase for JavaScript variables; keep React components in PascalCase.
- Update inline documentation blocks (`@since`, `@param`, `@return`) whenever signatures change.

## Testing Guidelines
- Use PHPUnit with the WordPress core test library; name files `tests/phpunit/<Module>/class-<name>-test.php`, with shared fixtures under `tests/phpunit/fixtures/`.
- Use WP factories to avoid touching real database tables inside automated tests.
- For JavaScript behavior, add Jest suites under `tests/js` and execute them with `make test-js`.
- Ship at least one happy-path and one validation test per new feature or bug fix before requesting review.

## Review Before You Open a PR

**Do not open a PR until the whole branch has been reviewed against `main`.** Agents: if you can't complete a step, tell the contributor what blocked it and stop. Do not open the PR.

1. **Simplify first**, because simplifying can introduce bugs of its own. In Claude Code, run `/simplify`. Otherwise, do it by hand: take out duplication, dead code and anything the change doesn't need.
2. **Then review the full diff** against the linked issue or, if there is none, the contributor's request. Use a separate reviewer agent if you have one. The `requesting-code-review` skill from [superpowers](https://github.com/obra/superpowers) works in Claude Code, Codex and other agents, and `/code-review` works in Claude Code. Without these, use your tool's equivalent, or review it yourself.
3. **Check security**, with `/security-review` in Claude Code or by hand: capability checks and nonces, sanitized input, escaped output, prepared SQL, and who can see members' personal data and photos.
4. **Fix what you find**, and repeat steps 1 to 3 until only minor findings, or none, are left. If a bug was there before your change, open an issue for it or mention it in the PR. Don't widen the PR to fix it. The exception is a security hole that's already there: never describe it, or open a PR that fixes it, in public. [Report it privately on GitHub](https://github.com/donnchawp/photo-competition-manager/security/advisories/new) instead.
5. **Try it on a running site.** Run `make install`, `make build` and `make up`. WordPress starts in Docker with this checkout as the plugin, at http://localhost:8888, with a second site for the tests on port 8889. If either port is taken, put `WP_ENV_PORT=8890 WP_ENV_TESTS_PORT=8891` in front of every `make up`, `make test` and `make check`, or export both in the shell you run them from. Log in as `admin` with the password `password`, and activate Photo Competition Manager on the Plugins screen. Emails the site sends, such as upload and voting links, show up at http://localhost:8026. Reproduce the problem first, then check that the change fixes it. Run `make build` again after changing anything in `assets/src/`. `make check` must pass too, but passing tests aren't enough. If the change can't affect a running site (only docs, CI or tests), skip the site check and say so in the PR.
6. **Contributors: know what you're submitting.** You are responsible for the change, whichever tool wrote it. Look closely at anything that touches permissions, members' data, database upgrades, or deleting things. For the rest, make sure you can say what it does and why it's there. If you didn't read some of it, say so in the PR. Agents: ask the contributor to do this and to tell you which parts they didn't read, if any. Wait for their answer before you open the PR, and put it in the description. Don't do it for them, and don't tick that box in the PR template unless they've told you so.

If step 5 or 6 changes the code, or you change it after opening the PR, go through the steps again.

In the PR description, say what the review found, what you fixed, what you tested by hand, and which parts the contributor didn't read. If the review found nothing, say so. `gh pr create --body` skips the PR template, so copy its sections from `.github/pull_request_template.md` yourself.

## Commit & Pull Request Guidelines
- Follow Conventional Commits (`feat:`, `fix:`, `docs:`), with the issue number, if there is one, at the end of the subject, such as `fix: … (#123)`.
- Keep pull requests focused on a single logical change; include a summary, testing notes, and screenshots or screencasts for UI-impacting work.
- When archiving competitions, pair repository updates with UI affordances (archive/restore links) and tests covering repository-state transitions.
- Update supporting docs (`clubcompete_prd.md`, schema diagrams, configuration samples) alongside code changes.
- Ensure local tests pass and planned CI pipelines succeed before merging.

## Security & Configuration Tips
- Validate uploads against MIME type, extension, and size limits before writing to `/wp-content/uploads/competitions/`.
- Store secrets (SMTP credentials, API tokens) in environment variables or `wp-config.php`; never commit them to the repository.
- Escape all output using WordPress helpers (`esc_html`, `wp_kses_post`, `esc_url_raw`) and sanitize request input before processing.
