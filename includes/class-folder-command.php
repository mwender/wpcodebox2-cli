<?php
/**
 * The `wp wpcb2 folder` commands.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists and creates WPCodeBox 2 snippet folders.
 *
 * Folders only group snippets in WPCodeBox's editor; they don't change how a
 * snippet runs. Put a snippet in a folder with
 * `wp wpcb2 snippet update <id> --folder=<id>`, or with "folder" in its
 * meta.json when syncing.
 *
 * ## EXAMPLES
 *
 *     $ wp wpcb2 folder list
 *     $ wp wpcb2 folder create "Analytics"
 */
class WPCB2_CLI_Folder_Command extends WP_CLI_Command {

	/**
	 * Lists folders, with how many snippets each holds.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - ids
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 folder list
	 *     $ wp wpcb2 folder list --format=json
	 *
	 * @subcommand list
	 */
	public function list_( $args, $assoc_args ) {
		global $wpdb;
		$counts = $wpdb->get_results( 'SELECT folderId, COUNT(*) AS n FROM ' . wpcb2_cli_snippets_table() . ' GROUP BY folderId', OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$items  = array();
		foreach ( wpcb2_cli_folders() as $folder ) {
			$items[] = array(
				'id'       => $folder['id'],
				'name'     => $folder['name'],
				'snippets' => isset( $counts[ $folder['id'] ] ) ? (int) $counts[ $folder['id'] ]->n : 0,
			);
		}
		WP_CLI\Utils\format_items( WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ), $items, array( 'id', 'name', 'snippets' ) );
	}

	/**
	 * Creates a folder.
	 *
	 * Refuses a name that's already taken, so running it twice doesn't make a
	 * duplicate.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : Folder name.
	 *
	 * [--dry-run]
	 * : Say what would happen without creating anything.
	 *
	 * [--porcelain]
	 * : Print only the new folder's ID.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 folder create "Analytics"
	 *     Success: Created folder #3 (Analytics).
	 */
	public function create( $args, $assoc_args ) {
		list( $name ) = $args;
		$existing     = wpcb2_cli_folder_id_by_name( $name );
		if ( $existing ) {
			WP_CLI::error( "A folder named \"$name\" already exists (#$existing)." );
		}
		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			WP_CLI::line( "Would create folder \"$name\"." );
			return;
		}
		wpcb2_cli_require_wpcodebox();
		$id = wpcb2_cli_create_folder( $name );
		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'porcelain', false ) ) {
			WP_CLI::line( (string) $id );
			return;
		}
		WP_CLI::success( "Created folder #$id ($name)." );
	}
}
