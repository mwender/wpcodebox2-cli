<?php
/**
 * The `wp wpcb2` command: the overview shown by `wp help wpcb2`, and `status`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages WPCodeBox 2 code snippets and folders from the command line.
 *
 * WPCodeBox 2 keeps snippets (PHP, CSS, SCSS, JS, HTML and more) in the
 * database and runs them on the site. These commands list, read, create,
 * change, export and sync them without opening its editor. Every change is
 * saved through WPCodeBox's own code, so it does what a save in the editor
 * does: SCSS is compiled, a revision of the old code is kept, and its
 * Functionality Plugin and external files are rewritten.
 *
 * Start here:
 *
 *   wp wpcb2 status                   What's on this site, and anything to watch for.
 *   wp wpcb2 snippet list             Every snippet, with its type, hook and state.
 *   wp help wpcb2 snippet <command>   Options and examples for one command.
 *
 * Recommended way to change snippets: export them to files, edit the files,
 * check with --dry-run, then sync them back.
 *
 *   wp wpcb2 snippet export ./snippets
 *   (edit ./snippets/<snippet>/code.php or meta.json)
 *   wp wpcb2 snippet sync-all ./snippets --dry-run
 *   wp wpcb2 snippet sync-all ./snippets
 *
 * Things to know:
 *
 *   * Enabled PHP snippets run on every request. A broken one can take the
 *     site down, so PHP is checked for syntax errors (and SCSS is compiled)
 *     before anything is saved or enabled, and the command stops if it fails.
 *     That check can't catch everything, such as calling a function that
 *     doesn't exist: after changing PHP, load the site and check its debug log.
 *   * WPCodeBox disables a snippet that throws an error and records the error.
 *     `wp wpcb2 status` lists them, and `wp wpcb2 snippet get <id>` shows the
 *     message.
 *   * A snippet's `original_code` is the source you edit. `code` is what
 *     WPCodeBox runs (compiled CSS for SCSS, for example).
 *   * Snippet IDs differ between copies of a site (local, staging, live).
 *     Find snippets by title there, or use `sync`, which matches by title.
 *   * Writes need WPCodeBox 2 loaded. With --skip-plugins, skip every plugin
 *     except wpcodebox2 and wpcodebox2-cli.
 *   * Add --dry-run to any command that changes something to see what it
 *     would do first. Undo a code change with `wp wpcb2 snippet revisions`
 *     and `wp wpcb2 snippet restore`.
 *
 * ## EXAMPLES
 *
 *     # See what's on the site.
 *     $ wp wpcb2 status
 *
 *     # Show one snippet's source code.
 *     $ wp wpcb2 snippet get 12 --field=original_code
 *
 *     # Turn a snippet off.
 *     $ wp wpcb2 snippet disable 12
 */
class WPCB2_CLI_Command extends WP_CLI_Command {

	/**
	 * Shows WPCodeBox 2's state on this site, and anything to watch for.
	 *
	 * Reports the WPCodeBox version, whether its tables have the columns these
	 * commands expect, snippet counts by type, snippets WPCodeBox disabled
	 * after an error, and settings that change how a save behaves (SCSS,
	 * Functionality Plugin, external files, revisions). Run it before changing
	 * snippets on a site you haven't worked on.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 status
	 *     $ wp wpcb2 status --format=json
	 */
	public function status( $args, $assoc_args ) {
		global $wpdb;

		$items  = array();
		$notes  = array();
		$add    = function ( $check, $value ) use ( &$items ) {
			$items[] = array(
				'check' => $check,
				'value' => $value,
			);
		};
		$loaded = wpcb2_cli_wpcodebox_loaded();

		$add( 'WPCodeBox 2', $loaded ? 'loaded, version ' . ( defined( 'WPCODEBOX2_VERSION' ) ? WPCODEBOX2_VERSION : get_option( 'wpcb2_version', 'unknown' ) ) : 'not loaded' );
		if ( ! $loaded ) {
			$notes[] = 'WPCodeBox 2 is not loaded, so changes are refused. Activate it, or with --skip-plugins skip every plugin except wpcodebox2 and wpcodebox2-cli.';
		}
		$add( 'WPCodeBox 2 CLI', WPCB2_CLI_VERSION );

		$tables = array(
			'snippets'  => wpcb2_cli_snippets_table(),
			'folders'   => wpcb2_cli_folders_table(),
			'revisions' => wpcb2_cli_revisions_table(),
		);
		$tables_ok = true;
		foreach ( wpcb2_cli_expected_columns() as $key => $expected ) {
			$table   = $tables[ $key ];
			$columns = $wpdb->get_col( "SHOW COLUMNS FROM `$table`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $columns ) {
				$add( "Table $table", 'missing' );
				$tables_ok = false;
				continue;
			}
			$missing = array_diff( $expected, $columns );
			$extra   = array_diff( $columns, $expected );
			if ( $missing ) {
				$tables_ok = false;
			}
			$value = $missing ? 'missing columns: ' . implode( ', ', $missing ) : 'ok';
			if ( $extra ) {
				$value .= '; new columns these commands don\'t know: ' . implode( ', ', $extra );
			}
			$add( "Table $table", $value );
		}
		if ( ! $tables_ok ) {
			WP_CLI::warning( 'WPCodeBox 2\'s tables are missing or not what these commands expect. Don\'t change snippets until that\'s sorted out.' );
			$this->print_status( $items, $notes, $assoc_args );
			return;
		}

		$snippets = $wpdb->get_results( 'SELECT id, title, codeType, enabled, renderType, error, errorMessage FROM ' . wpcb2_cli_snippets_table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$by_type  = array();
		$enabled  = 0;
		$errors   = array();
		$external = 0;
		foreach ( $snippets as $snippet ) {
			$type             = $snippet['codeType'];
			$by_type[ $type ] = isset( $by_type[ $type ] ) ? $by_type[ $type ] + 1 : 1;
			$enabled         += (int) $snippet['enabled'];
			if ( 'external' === $snippet['renderType'] ) {
				++$external;
			}
			if ( (int) $snippet['error'] ) {
				$errors[] = '#' . $snippet['id'] . ' ' . $snippet['title'] . ': ' . wp_trim_words( $snippet['errorMessage'], 15 );
			}
		}
		arsort( $by_type );
		$types = array();
		foreach ( $by_type as $type => $count ) {
			$types[] = "$type $count";
		}

		$add( 'Snippets', sprintf( '%d (%d enabled)', count( $snippets ), $enabled ) );
		$add( 'By type', $types ? implode( ', ', $types ) : 'none' );
		$add( 'Folders', (string) count( wpcb2_cli_folders() ) );
		$add( 'Disabled after an error', $errors ? implode( ' | ', $errors ) : 'none' );
		if ( $errors ) {
			$notes[] = 'Some snippets were disabled by WPCodeBox after an error. `wp wpcb2 snippet get <id> --fields=errorMessage,errorLine` shows why. They stay off until fixed and enabled again.';
		}

		$unsupported = array_diff( array_keys( $by_type ), wpcb2_cli_types() );
		if ( $unsupported ) {
			$notes[] = 'Snippets of type ' . implode( ', ', $unsupported ) . ' can be listed, read, enabled and disabled here, but not edited: use the WPCodeBox editor for those.';
		}

		if ( isset( $by_type['scss'] ) || isset( $by_type['scssp'] ) ) {
			$notes[] = 'SCSS snippets are compiled when saved here, as in the editor. Changing a partial (type scssp) recompiles the snippets that import it.';
		}

		if ( $loaded ) {
			$manager = new \Wpcb2\FunctionalityPlugin\Manager( false );
			$add( 'Functionality Plugin', $manager->isEnabled() ? 'on: saves here also rewrite its plugin files' : 'off' );
		} else {
			$add( 'Functionality Plugin', 'unknown (WPCodeBox not loaded)' );
		}
		$add( 'Rendered to external files', (string) $external );
		$add( 'Revisions kept per snippet', (string) get_option( 'wpcb_number_of_revisions', 10 ) );

		$this->print_status( $items, $notes, $assoc_args );
	}

	private function print_status( $items, $notes, $assoc_args ) {
		$format = WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		if ( 'table' !== $format ) {
			$data = array();
			foreach ( $items as $item ) {
				$data[ $item['check'] ] = $item['value'];
			}
			$data['notes'] = $notes;
			WP_CLI::print_value( $data, array( 'format' => $format ) );
			return;
		}
		WP_CLI\Utils\format_items( 'table', $items, array( 'check', 'value' ) );
		foreach ( $notes as $note ) {
			WP_CLI::line( '* ' . $note );
		}
	}
}
