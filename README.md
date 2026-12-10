# WPCodeBox 2 CLI

WP-CLI commands for [WPCodeBox 2](https://wpcodebox.com/) snippets and folders: list, read, create, change, export and sync them without opening its editor.

Changes are saved through WPCodeBox's own code, so a save from the command line does what a save in its editor does: SCSS is compiled, a revision of the old code is kept, and its Functionality Plugin and external files are rewritten. PHP is checked for syntax errors, and SCSS is compiled, before anything is saved or enabled; if that fails, nothing changes.

It requires WPCodeBox 2, and it loads only under WP-CLI. **`wp help wpcb2` is the full reference**, written so a person or an AI agent can learn the commands from it.

## Installation

### Composer (Bedrock)

The package is on [Packagist](https://packagist.org/packages/wenmark/wpcodebox2-cli), so no extra repository is needed:

```bash
composer require wenmark/wpcodebox2-cli
```

With `composer/installers`, it installs to your plugins directory as `wpcodebox2-cli/`. Activate it with `wp plugin activate wpcodebox2-cli`.

### WP-CLI (standard WordPress)

Each release has a `wpcodebox2-cli.zip` attached, so this always installs the latest version:

```bash
wp plugin install https://github.com/mwender/wpcodebox2-cli/releases/latest/download/wpcodebox2-cli.zip --activate
```

To install a specific version, use `.../releases/download/v1.0.1/wpcodebox2-cli.zip`. Running the same command with `--force` updates an existing install.

### Manual

Download `wpcodebox2-cli.zip` from the [latest release](https://github.com/mwender/wpcodebox2-cli/releases/latest), unzip it into `wp-content/plugins/`, and activate it.

## Releasing

Bump the version in `wpcodebox2-cli.php` (the `Version:` header and `WPCB2_CLI_VERSION`) and add a changelog entry here, then publish a GitHub release tagged `v<version>`. The release workflow checks that the tag and both version numbers match, builds the zip from `.distignore`, and attaches it to the release. Packagist picks up the new tag on its own.

## Commands

| Command | What it does |
| --- | --- |
| `wp wpcb2 status` | WPCodeBox's state on this site: version, table check, snippet counts, snippets disabled after an error, and settings that affect saves. |
| `wp wpcb2 snippet list` | List snippets. Filter with `--type`, `--enabled`, `--folder`, `--search`. |
| `wp wpcb2 snippet get <id>` | Show one snippet. `--field=original_code` prints its source. |
| `wp wpcb2 snippet create <title>` | Create a snippet (disabled unless `--enabled`). |
| `wp wpcb2 snippet update <id>` | Change the fields you pass. |
| `wp wpcb2 snippet enable <id>...` / `disable <id>...` | Turn snippets on or off. |
| `wp wpcb2 snippet delete <id>...` | Delete snippets, after backing each up to a folder in the temp directory. |
| `wp wpcb2 snippet export <dir> [<id>...]` | Write snippets to folders of files. |
| `wp wpcb2 snippet sync <dir>` / `sync-all <base-dir>` | Create or update snippets from those folders, matched by title. |
| `wp wpcb2 snippet revisions <id>` / `restore <id> <revision>` | List a snippet's earlier code, and put a revision back. |
| `wp wpcb2 folder list` / `create <name>` | List and create folders. |

Every command that changes something takes `--dry-run`, which runs the checks and says what would change. `wp help wpcb2 snippet <command>` lists each command's options with examples.

Hooks: `--hook` takes `root`, `plugins_loaded`, `frontend_header`, `frontend_footer`, `login_header`, `login_footer`, `admin_header`, `admin_footer`, or any WordPress hook name. PHP snippets default to `plugins_loaded`, everything else to `frontend_header`. `--custom-action` stores the hook as WPCodeBox's "Custom Action".

Types: `php`, `css`, `scss`, `scssp` (an SCSS partial), `js`, `html`, `json`, `txt` and `md`. External JS/CSS and LESS snippets can be listed, read, enabled, disabled and deleted, but are edited in the WPCodeBox editor.

## Working with snippets as files

`export` and `sync` let you edit snippets as files and keep them in version control:

```bash
wp wpcb2 snippet export ./snippets          # one folder per snippet
# edit ./snippets/login-logo/code.css or meta.json
wp wpcb2 snippet sync-all ./snippets --dry-run
wp wpcb2 snippet sync-all ./snippets
```

Each snippet is a folder holding `meta.json` and one code file named for its type (`code.php`, `code.scss`, ...; `code.txt` from 1.0 still works):

```
snippets/
  login-logo/
    meta.json
    code.css
```

```json
{
    "title": "Login Logo",
    "type": "css",
    "description": "Replaces the WordPress logo on wp-login.php.",
    "runType": "always",
    "enabled": true,
    "hook": "login_header",
    "priority": 10
}
```

Only `title` is required. Other keys: `customAction` (instead of `hook`), `hooks` (the raw list, for a snippet on several hooks), `order`, `location`, `conditions`, `renderType`, `minify` and `folder` (a name; it's created if missing). `sync` matches an existing snippet by title, narrowed to `folder` if given, and changes only the keys present, so running it twice changes nothing the second time. `sync-all` checks every folder before saving anything, and saves nothing if one has a problem.

Snippet IDs differ between copies of a site (local, staging, live), so to move a change from one to another, sync the same files to each.

## Changelog

### 1.1.0

- Changes are saved through WPCodeBox 2's own code instead of written to its tables directly. SCSS is compiled, revisions are kept, and the Functionality Plugin and external files are updated, as in its editor.
- PHP is checked for syntax errors, and SCSS compiled, before a snippet is saved or enabled.
- New: `wp wpcb2 status`, `snippet export`, `snippet revisions`, `snippet restore`, and `--dry-run` on every command that changes something.
- `wp help wpcb2` documents every command, with examples.
- `create` refuses a title that's already taken; `delete` asks for confirmation (`--yes` skips it) and backs the snippet up first; `enable`, `disable` and `delete` take several IDs.
- `sync` leaves settings missing from meta.json alone (1.0 reset them to defaults), reads `code.<ext>` as well as `code.txt`, and `sync-all` saves nothing if any folder has a problem.
- Hooks are stored the way WPCodeBox's editor stores them.
- `--code-file=-` reads code from stdin.

### 1.0.1

- Set the plugin author.

## License

GPL-2.0-or-later
