# Photo Competition Manager

WordPress plugin that helps photography clubs run recurring competitions, collect submissions, and manage voting. See [photocompetitionmanager.wordpress.com](https://photocompetitionmanager.wordpress.com/) for an overview and a comparison with the alternatives.

Install it from the [WordPress.org plugin directory](https://wordpress.org/plugins/photo-competition-manager/). The plugin page has a Live Preview button that opens the latest release in WordPress Playground. The button below runs the development version instead.

## Try it in WordPress Playground

[![Open in WordPress Playground](https://raw.githubusercontent.com/adamziel/playground-preview/refs/heads/trunk/assets/playground-preview-button.svg)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/donnchawp/photo-competition-manager/main/blueprint.json)

This opens a throwaway WordPress in your browser with the development version installed, logged in as admin. It adds three members (one per grade), Upload, Voting and Results pages, and a competition open for the next week. Nothing is saved once you close the tab, and emails aren't sent.

Each pull request gets its own Playground button with that branch's build.

## Quick Start
- Clone the repository, then run `make install` for the PHP and JavaScript dependencies and `make build` for the scripts and styles.
- Start the local WordPress environment with `make up`, and activate the plugin from the WordPress dashboard.
- Before you open a pull request, follow [Review Before You Open a PR](AGENTS.md#review-before-you-open-a-pr).

## Shortcodes

The plugin provides four main shortcodes for displaying competition functionality on your WordPress site.

### Available Shortcodes

**1. Upload Form** - `[competition_upload]`
- Allows members to upload images for the active competition
- Features: email verification, optional password gate, category selection, automatic image processing

**2. Voting Interface** - `[competition_voting competition="slug"]`
- Displays mobile-optimized voting interface for submitted images
- Features: position-based scoring, voter name collection, optional password gate, real-time validation

**3. Complete Results** - `[competition_results]` or `[competition_results competition="slug"]`
- Shows all competition results grouped by category and grade, sorted by score
- Parameters: `competition` (optional, defaults to the latest competition with results out), `hide_names` (optional, hides member names)
- Features: category grouping, grade sub-grouping, responsive tables, clickable thumbnails

**4. Top 3 Podium** - `[competition_top3]` or `[competition_top3 competition="slug"]`
- Displays top 3 winners per grade in podium-style layout
- Features: category/grade grouping, gold/silver/bronze styling, responsive design

### Quick Examples
```php
// Upload and voting
[competition_upload]
[competition_voting]
[competition_voting competition="october-2025"]

// Latest published results
[competition_results]
[competition_top3]

// Results for specific competition
[competition_results competition="october-2025"]
[competition_top3 competition="october-2025"]

// Anonymous results (hide member names)
[competition_results hide_names="true"]
```

For detailed implementation guides, styling options, and troubleshooting, see `SHORTCODE_USAGE.md`.

## Member CSV Import

Import multiple members at once using a CSV file. Access the import form from the Members admin page.

### CSV Format

The importer supports two CSV formats:

**Format 1: With Header Row (Recommended)**
```csv
name,email,grade,active
"John Doe",john.doe@example.com,Beginner,1
"Jane Smith",jane.smith@example.com,Advanced,yes
"Bob Johnson",bob.johnson@example.com,Intermediate,0
```

**Format 2: Without Header Row**
```csv
John Doe,john.doe@example.com
Jane Smith,jane.smith@example.com
Bob Johnson,bob.johnson@example.com
```

**Columns:**
- Column 1: `name` - Member's full name (required)
- Column 2: `email` - Member's email address (required, must be valid and unique)
- Column 3: `grade` - Member's grade/skill level (optional)
- Column 4: `active` - Member status (optional: 1/yes/true/active = active, anything else = inactive)

### Import Behavior

- **New Members**: Email doesn't exist → new member created
- **Existing Members**: Email exists → member information updated
- **Deactivated Members**: A deactivated member's email is stored as `deactivated-<email>.invalid`. A row with their original email still matches them, and `active` = 1 reactivates them and restores the email.
- **Validation**: Each row validated for required fields and email format
- **Error Handling**: Invalid rows skipped with detailed error messages

Download a sample CSV template from the Members admin page.

## Documentation
- **Shortcode Usage:** See `SHORTCODE_USAGE.md` for detailed examples and implementation guides

## Development Workflow
- Run `make build` after changing the JS or CSS in `assets/src/`. `make dev` watches and rebuilds too, but only in `assets/build/`, which the plugin doesn't load.
- Run every check with `make check`, or one at a time with `make lint` (PHP coding standards), `make test` (PHPUnit) and `make test-js` (Jest).
- The WordPress dashboard exposes a Competitions overview (with quick create/edit/archive flows) and a Members list sourced from custom tables; verify these pages after activating the plugin.
- The admin Submissions view lets you filter uploads by competition and member to audit entries quickly.

## Support
Open issues or feature requests using GitHub Issues, and include environment details plus reproduction steps. Don't open an issue or pull request for a security problem: [report it privately on GitHub](https://github.com/donnchawp/photo-competition-manager/security/advisories/new) instead.
