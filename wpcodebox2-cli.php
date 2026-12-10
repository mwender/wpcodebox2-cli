<?php
/**
 * Plugin Name: WPCodeBox 2 CLI
 * Plugin URI: https://github.com/mwender/wpcodebox2-cli
 * Description: WP-CLI commands for WPCodeBox 2 snippets: list, read, edit, export and sync them, with code checks before anything is saved. Start with `wp help wpcb2`. Loads only under WP-CLI.
 * Version: 1.1.0
 * Requires PHP: 7.4
 * Author: Michael Wender
 * Author URI: https://mwender.com/
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

define( 'WPCB2_CLI_VERSION', '1.1.0' );

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/class-wpcb2-command.php';
require_once __DIR__ . '/includes/class-snippet-command.php';
require_once __DIR__ . '/includes/class-folder-command.php';

WP_CLI::add_command( 'wpcb2', 'WPCB2_CLI_Command' );
WP_CLI::add_command( 'wpcb2 snippet', 'WPCB2_CLI_Snippet_Command' );
WP_CLI::add_command( 'wpcb2 folder', 'WPCB2_CLI_Folder_Command' );
