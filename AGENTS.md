# AGENTS.md

Context for AI coding agents working on WPCodeBox 2 CLI. `CLAUDE.md` is a symlink to this file.

## What it is

**WPCodeBox 2 CLI** adds `wp wpcb2` commands for managing [WPCodeBox 2](https://wpcodebox.com/) snippets and folders without the browser UI, including `snippet sync-all`, which deploys snippets kept in version control. Everything is in `wpcodebox2-cli.php`, and it loads only under WP-CLI. The README is the user documentation.

It's built by Michael Wender (Wenmark Digital Solutions) for his own sites. The repo is public at `mwender/wpcodebox2-cli`, the package is `wenmark/wpcodebox2-cli` on Packagist, and it stays off WordPress.org (decided 2026-12-10; the reasons are in `~/webdev/wordpress-plugins/AGENTS.md`).

## How it works, and its limits

- It writes straight to WPCodeBox 2's `wpcb_snippets` and `wpcb_folders` tables (and deletes from `wpcb_revisions`), building rows the same shape WPCodeBox's own API does, with every NOT NULL column set so inserts work under strict SQL modes. Check those tables' `CREATE TABLE` in `wpcodebox2.php` after a WPCodeBox update.
- Saving through WPCodeBox's own UI does more than write the row: it compiles SCSS, recompiles snippets that use a changed SCSS partial, and rewrites its "Functionality Plugin" files (`src/Api/Api.php`, `src/FunctionalityPlugin/Manager.php` in WPCodeBox). The CLI skips all of that, so SCSS snippets and sites using the Functionality Plugin may need a save in the UI. Not yet tested.

## Where it's developed

This checkout, `~/webdev/wordpress-plugins/wpcodebox2-cli`, has no dev site of its own, because WPCodeBox 2 is commercial. Test changes on a local copy of a site that has WPCodeBox 2: copy the checkout's files into that site's `wp-content/plugins/wpcodebox2-cli/`, or for a Bedrock site, point Composer at this folder with a `path` repository while testing.

To find local sites that have it: `find ~/webdev -maxdepth 7 -type d -path '*plugins/wpcodebox2-cli' -not -path '*/wordpress-plugins/*'`. `wp plugin list --name=wpcodebox2-cli` in a site shows its version.

## Installing

- **Bedrock:** `composer require wenmark/wpcodebox2-cli`, then `wp plugin activate wpcodebox2-cli`.
- **Standard WordPress:** `wp plugin install https://github.com/mwender/wpcodebox2-cli/releases/latest/download/wpcodebox2-cli.zip --activate`. Add `--force` to update an existing copy.

## Releasing

1. Bump `Version:` in the plugin header of `wpcodebox2-cli.php`.
2. Commit, push `main`, and publish a GitHub release tagged `v<version>`.
3. `.github/workflows/release.yml` checks the tag matches the version, builds `wpcodebox2-cli.zip` from `.distignore`, and attaches it to the release. Packagist picks up the tag through its GitHub webhook.

The workflow can also be run by hand with a tag, to attach a zip to an existing release.
