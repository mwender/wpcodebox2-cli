# AGENTS.md

Context for AI coding agents working on WPCodeBox 2 CLI. `CLAUDE.md` is a symlink to this file.

## What it is

**WPCodeBox 2 CLI** adds `wp wpcb2` commands for managing [WPCodeBox 2](https://wpcodebox.com/) snippets and folders without the browser UI. It loads only under WP-CLI. `wp help wpcb2` is the reference users and agents learn it from, so the command docblocks are the documentation: keep them complete and accurate. The README covers installing, the file format for `export`/`sync`, and the changelog.

It's built by Michael Wender (Wenmark Digital Solutions) for his own sites. The repo is public at `mwender/wpcodebox2-cli`, the package is `wenmark/wpcodebox2-cli` on Packagist, and it stays off WordPress.org (decided 2026-12-10; the reasons are in `~/webdev/wordpress-plugins/AGENTS.md`).

## How it works

- `wpcodebox2-cli.php` registers three commands: `wpcb2` (`includes/class-wpcb2-command.php`, whose class docblock is the overview `wp help wpcb2` prints, plus `status`), `wpcb2 snippet` and `wpcb2 folder`. Shared code is in `includes/helpers.php`.
- **Reads** query WPCodeBox's tables (`wpcb_snippets`, `wpcb_folders`, `wpcb_revisions`) directly, so they work even when WPCodeBox isn't loaded.
- **Writes go through WPCodeBox's own `Wpcb2\Api\Api::updateSnippet()`** (and `deleteSnippet()`, and `FunctionalityPlugin\Manager` for enable/disable), so SCSS compiling, minifying, revisions, external files, the Functionality Plugin and SCSS-partial recompiles all happen as in its editor. `wpcb2_cli_api_data()` turns a table row into the data the editor would send. Writes refuse to run when WPCodeBox isn't loaded. Creating is an insert of a full row (WPCodeBox's own insert leaves NOT NULL columns out and fails under strict SQL modes) followed by `updateSnippet()`.
- **Code is checked before any save or enable:** PHP with `token_get_all(..., TOKEN_PARSE)` for syntax errors, SCSS by compiling it with WPCodeBox's compiler. A failure stops the command with nothing saved; `sync-all` plans every folder first and saves nothing if any fails.
- **Hooks** are stored as the editor stores them (`custom_root`, `custom_plugins_loaded`, ... with labels, or a literal hook name). Re-applying a hook with the same meaning keeps the stored entry, so an `export` followed by `sync-all` reports everything unchanged. Check that round trip after any change to hook or meta handling.
- WPCodeBox's bundled scssphp prints deprecation notices under PHP 8.4; `wpcb2_cli_quietly()` silences them around compiles.
- After a WPCodeBox update, run `wp wpcb2 status` (it compares the tables with `wpcb2_cli_expected_columns()`) and check `Api::updateSnippet()` still takes the same data.

## Where it's developed

This checkout, `~/webdev/wordpress-plugins/wpcodebox2-cli`, has no dev site of its own, because WPCodeBox 2 is commercial. Test changes on a local copy of a site that has WPCodeBox 2 (rockytopinsider.com's has PHP, SCSS, HTML and JS snippets): back up its three `wpcb_` tables with `wp db export --tables=...`, copy the build in with `rsync -a --delete --exclude-from=.distignore ./ <site>/wp-content/plugins/wpcodebox2-cli/`, test with throwaway snippets, then import the backup. For a Bedrock site, point Composer at this folder with a `path` repository instead.

To find local sites that have it: `find ~/webdev -maxdepth 7 -type d -path '*plugins/wpcodebox2-cli' -not -path '*/wordpress-plugins/*'`. `wp plugin list --name=wpcodebox2-cli` in a site shows its version.

## Installing

- **Bedrock:** `composer require wenmark/wpcodebox2-cli`, then `wp plugin activate wpcodebox2-cli`.
- **Standard WordPress:** `wp plugin install https://github.com/mwender/wpcodebox2-cli/releases/latest/download/wpcodebox2-cli.zip --activate`. Add `--force` to update an existing copy.

## Releasing

1. Bump the version in `wpcodebox2-cli.php`, in the `Version:` header and `WPCB2_CLI_VERSION`, and add a changelog entry to the README.
2. Commit, push `main`, and publish a GitHub release tagged `v<version>`.
3. `.github/workflows/release.yml` checks the tag and both version numbers match, builds `wpcodebox2-cli.zip` from `.distignore`, and attaches it to the release. Packagist picks up the tag through its GitHub webhook.

The workflow can also be run by hand with a tag, to attach a zip to an existing release.
