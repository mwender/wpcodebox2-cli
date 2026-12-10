<?php
/**
 * The `wp wpcb2 snippet` commands.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists, reads, creates, changes, exports and syncs WPCodeBox 2 snippets.
 *
 * Changes are saved through WPCodeBox's own code, as its editor saves them.
 * PHP is checked for syntax errors and SCSS is compiled before anything is
 * saved or enabled; if that fails, nothing changes. Every command that
 * changes something takes --dry-run.
 *
 * Hooks: --hook takes root, plugins_loaded, frontend_header, frontend_footer,
 * login_header, login_footer, admin_header or admin_footer, or any WordPress
 * hook name (wp_footer, init, ...). PHP snippets default to plugins_loaded,
 * everything else to frontend_header. "root" runs PHP as soon as WPCodeBox
 * loads, before plugins_loaded.
 *
 * ## EXAMPLES
 *
 *     # List enabled PHP snippets.
 *     $ wp wpcb2 snippet list --type=php --enabled=1
 *
 *     # Edit as files, then sync back.
 *     $ wp wpcb2 snippet export ./snippets
 *     $ wp wpcb2 snippet sync-all ./snippets --dry-run
 *     $ wp wpcb2 snippet sync-all ./snippets
 *
 *     # Create a disabled snippet, check the site, then enable it.
 *     $ wp wpcb2 snippet create "Hide admin bar" --code-file=hide-admin-bar.php
 *     $ wp wpcb2 snippet enable 21
 */
class WPCB2_CLI_Snippet_Command extends WP_CLI_Command {

	/**
	 * Lists snippets.
	 *
	 * ## OPTIONS
	 *
	 * [--folder=<folder>]
	 * : Only snippets in this folder (ID or name). 0 means no folder.
	 *
	 * [--enabled=<state>]
	 * : Only enabled (1) or disabled (0) snippets.
	 * ---
	 * options:
	 *   - 0
	 *   - 1
	 * ---
	 *
	 * [--type=<type>]
	 * : Only snippets of this type (php, css, scss, scssp, js, html, ...).
	 *
	 * [--search=<text>]
	 * : Only snippets whose title contains this text.
	 *
	 * [--field=<field>]
	 * : Print one field of each snippet.
	 *
	 * [--fields=<fields>]
	 * : Fields to show, comma-separated. Any column of the snippets table, plus
	 * `hooks` (a summary such as plugins_loaded@10) and `folder` (its name).
	 * ---
	 * default: id,title,codeType,runType,enabled,hooks,folder,error
	 * ---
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
	 *     $ wp wpcb2 snippet list
	 *     $ wp wpcb2 snippet list --type=scss --format=json
	 *     $ wp wpcb2 snippet list --search=login --fields=id,title,enabled
	 *
	 * @subcommand list
	 */
	public function list_( $args, $assoc_args ) {
		global $wpdb;

		$where = array( '1=1' );
		if ( isset( $assoc_args['folder'] ) ) {
			$where[] = $wpdb->prepare( 'folderId = %d', $this->resolve_folder( $assoc_args['folder'] ) );
		}
		if ( isset( $assoc_args['enabled'] ) ) {
			$where[] = $wpdb->prepare( 'enabled = %d', (int) $assoc_args['enabled'] );
		}
		if ( isset( $assoc_args['type'] ) ) {
			$where[] = $wpdb->prepare( 'codeType = %s', $assoc_args['type'] );
		}
		if ( isset( $assoc_args['search'] ) ) {
			$where[] = $wpdb->prepare( 'title LIKE %s', '%' . $wpdb->esc_like( $assoc_args['search'] ) . '%' );
		}

		$snippets = $wpdb->get_results( 'SELECT * FROM ' . wpcb2_cli_snippets_table() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $snippets as &$snippet ) {
			$snippet['hooks']  = wpcb2_cli_hook_summary( $snippet['hook'] );
			$snippet['folder'] = wpcb2_cli_folder_name( $snippet['folderId'] );
		}
		unset( $snippet );

		$format = WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		if ( 'ids' === $format ) {
			WP_CLI::line( implode( ' ', wp_list_pluck( $snippets, 'id' ) ) );
			return;
		}
		$fields    = explode( ',', WP_CLI\Utils\get_flag_value( $assoc_args, 'fields', 'id,title,codeType,runType,enabled,hooks,folder,error' ) );
		$formatter = new WP_CLI\Formatter( $assoc_args, $fields, 'snippet' );
		$formatter->display_items( $snippets );
	}

	/**
	 * Shows one snippet.
	 *
	 * `original_code` is the source to read and edit. `code` is what WPCodeBox
	 * runs, which for SCSS is the compiled CSS. If WPCodeBox disabled the
	 * snippet after an error, `error` is 1 and `errorMessage` and `errorLine`
	 * say why.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Snippet ID.
	 *
	 * [--field=<field>]
	 * : Print only this field, unformatted (good for reading code).
	 *
	 * [--fields=<fields>]
	 * : Fields to show, comma-separated.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Print the source code.
	 *     $ wp wpcb2 snippet get 12 --field=original_code
	 *
	 *     # Why was it disabled?
	 *     $ wp wpcb2 snippet get 12 --fields=enabled,error,errorMessage,errorLine
	 */
	public function get( $args, $assoc_args ) {
		$snippet           = wpcb2_cli_get_snippet_or_exit( $args[0] );
		$snippet['hooks']  = wpcb2_cli_hook_summary( $snippet['hook'] );
		$snippet['folder'] = wpcb2_cli_folder_name( $snippet['folderId'] );

		if ( isset( $assoc_args['field'] ) ) {
			$field = $assoc_args['field'];
			if ( ! array_key_exists( $field, $snippet ) ) {
				WP_CLI::error( "Unknown field: $field. Fields: " . implode( ', ', array_keys( $snippet ) ) );
			}
			WP_CLI::line( (string) $snippet[ $field ] );
			return;
		}

		$formatter = new WP_CLI\Formatter( $assoc_args, array_keys( $snippet ), 'snippet' );
		$formatter->display_item( $snippet );
	}

	/**
	 * Creates a snippet.
	 *
	 * The snippet is created disabled unless you pass --enabled. Creating it
	 * disabled, checking it, then running `wp wpcb2 snippet enable` is the
	 * safer order for PHP. Refuses a title already used in the same folder,
	 * so a retried command doesn't make a duplicate.
	 *
	 * ## OPTIONS
	 *
	 * <title>
	 * : Snippet title. Sync matches snippets by title, so keep titles unique.
	 *
	 * [--code=<code>]
	 * : The code. Use --code-file instead for anything longer than a line.
	 *
	 * [--code-file=<path>]
	 * : Read the code from this file, or from stdin with -.
	 *
	 * [--type=<type>]
	 * : Code type. scssp is an SCSS partial, imported by other SCSS snippets.
	 * ---
	 * default: php
	 * options:
	 *   - php
	 *   - css
	 *   - scss
	 *   - scssp
	 *   - js
	 *   - html
	 *   - json
	 *   - txt
	 *   - md
	 * ---
	 *
	 * [--description=<text>]
	 * : Description shown in the editor.
	 *
	 * [--run-type=<run-type>]
	 * : When it runs: always; once (on the next request, then never);
	 * never (kept but not run); external (only through its secret URL).
	 * ---
	 * default: always
	 * options:
	 *   - always
	 *   - once
	 *   - never
	 *   - external
	 * ---
	 *
	 * [--location=<location>]
	 * : For CSS, JS and HTML: header or footer.
	 *
	 * [--folder=<folder>]
	 * : Folder ID or name. The folder must exist.
	 *
	 * [--hook=<hook>]
	 * : Where it runs: root, plugins_loaded, frontend_header, frontend_footer,
	 * login_header, login_footer, admin_header, admin_footer, or any WordPress
	 * hook name. Default plugins_loaded for PHP, frontend_header otherwise.
	 *
	 * [--custom-action=<action>]
	 * : Run on this WordPress action, stored as WPCodeBox's "Custom Action".
	 *
	 * [--priority=<priority>]
	 * : Hook priority.
	 * ---
	 * default: 10
	 * ---
	 *
	 * [--enabled]
	 * : Enable it straight away.
	 *
	 * [--dry-run]
	 * : Check the code and say what would happen, without creating anything.
	 *
	 * [--porcelain]
	 * : Print only the new snippet's ID.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet create "Login logo" --type=css --hook=login_header --code-file=login.css
	 *     $ echo '<?php add_filter( "xmlrpc_enabled", "__return_false" );' | wp wpcb2 snippet create "Disable XML-RPC" --code-file=-
	 */
	public function create( $args, $assoc_args ) {
		list( $title ) = $args;

		$code = wpcb2_cli_read_code( $assoc_args );
		if ( null === $code ) {
			WP_CLI::error( 'Give the code with --code=<code> or --code-file=<path> (- for stdin).' );
		}
		$type      = WP_CLI\Utils\get_flag_value( $assoc_args, 'type', 'php' );
		$folder_id = isset( $assoc_args['folder'] ) ? $this->resolve_folder( $assoc_args['folder'] ) : 0;

		$same = wpcb2_cli_find_by_title( $title, $folder_id );
		if ( $same ) {
			WP_CLI::error( "A snippet titled \"$title\" already exists" . ( $folder_id ? ' in that folder' : '' ) . " (#{$same[0]['id']}). Update it, or pick another title." );
		}

		$row                  = wpcb2_cli_base_row();
		$row['title']         = $title;
		$row['description']   = WP_CLI\Utils\get_flag_value( $assoc_args, 'description', '' );
		$row['codeType']      = $type;
		$row['original_code'] = $code;
		$row['runType']       = WP_CLI\Utils\get_flag_value( $assoc_args, 'run-type', 'always' );
		$row['location']      = WP_CLI\Utils\get_flag_value( $assoc_args, 'location', '' );
		$row['folderId']      = $folder_id;
		$row['enabled']       = WP_CLI\Utils\get_flag_value( $assoc_args, 'enabled', false ) ? 1 : 0;

		$hook          = WP_CLI\Utils\get_flag_value( $assoc_args, 'hook', null );
		$custom_action = WP_CLI\Utils\get_flag_value( $assoc_args, 'custom-action', null );
		if ( ! $hook && ! $custom_action ) {
			$hook = wpcb2_cli_default_hook( $type );
		}
		$row['hook'] = wp_json_encode( wpcb2_cli_build_hook( $hook, $custom_action, WP_CLI\Utils\get_flag_value( $assoc_args, 'priority', 10 ) ) );

		wpcb2_cli_require_wpcodebox();
		wpcb2_cli_assert_code_ok( $code, $type, "\"$title\"" );

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			WP_CLI::line( sprintf( 'Would create "%s" (%s, %s, %s). The code passed its checks.', $title, $type, wpcb2_cli_hook_summary( $row['hook'] ), $row['enabled'] ? 'enabled' : 'disabled' ) );
			return;
		}

		$id = wpcb2_cli_insert_snippet( $row );
		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'porcelain', false ) ) {
			WP_CLI::line( (string) $id );
			return;
		}
		WP_CLI::success( "Created snippet #$id ($title), " . ( $row['enabled'] ? 'enabled.' : 'disabled. Enable it with `wp wpcb2 snippet enable ' . $id . '`.' ) );
	}

	/**
	 * Changes a snippet. Only the fields you pass change.
	 *
	 * The old code is kept as a revision (see `wp wpcb2 snippet revisions`).
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Snippet ID.
	 *
	 * [--title=<title>]
	 * : New title.
	 *
	 * [--code=<code>]
	 * : New code.
	 *
	 * [--code-file=<path>]
	 * : Read new code from this file, or from stdin with -.
	 *
	 * [--type=<type>]
	 * : New code type.
	 * ---
	 * options:
	 *   - php
	 *   - css
	 *   - scss
	 *   - scssp
	 *   - js
	 *   - html
	 *   - json
	 *   - txt
	 *   - md
	 * ---
	 *
	 * [--description=<text>]
	 * : New description.
	 *
	 * [--run-type=<run-type>]
	 * : always, once, never or external.
	 * ---
	 * options:
	 *   - always
	 *   - once
	 *   - never
	 *   - external
	 * ---
	 *
	 * [--location=<location>]
	 * : header or footer.
	 *
	 * [--folder=<folder>]
	 * : Folder ID or name; 0 for no folder.
	 *
	 * [--hook=<hook>]
	 * : New hook: an alias (see `wp help wpcb2 snippet`) or a WordPress hook name.
	 *
	 * [--custom-action=<action>]
	 * : Run on this WordPress action instead.
	 *
	 * [--priority=<priority>]
	 * : New hook priority.
	 *
	 * [--enabled]
	 * : Enable it.
	 *
	 * [--disabled]
	 * : Disable it.
	 *
	 * [--dry-run]
	 * : Check the code and list what would change, without saving.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet update 12 --code-file=./snippets/login-logo/code.css --dry-run
	 *     $ wp wpcb2 snippet update 12 --code-file=./snippets/login-logo/code.css
	 *     $ wp wpcb2 snippet update 12 --hook=wp_footer --priority=20
	 */
	public function update( $args, $assoc_args ) {
		$id     = (int) $args[0];
		$before = wpcb2_cli_get_snippet_or_exit( $id );
		$this->refuse_unsupported( $before );
		$row = $before;

		foreach ( array( 'title' => 'title', 'description' => 'description', 'run-type' => 'runType', 'location' => 'location', 'type' => 'codeType' ) as $flag => $column ) {
			if ( isset( $assoc_args[ $flag ] ) ) {
				$row[ $column ] = $assoc_args[ $flag ];
			}
		}
		$code = wpcb2_cli_read_code( $assoc_args );
		if ( null !== $code ) {
			$row['original_code'] = $code;
		}
		if ( isset( $assoc_args['folder'] ) ) {
			$row['folderId'] = $this->resolve_folder( $assoc_args['folder'] );
		}
		if ( isset( $assoc_args['enabled'] ) && isset( $assoc_args['disabled'] ) ) {
			WP_CLI::error( 'Pass --enabled or --disabled, not both.' );
		}
		if ( isset( $assoc_args['enabled'] ) ) {
			$row['enabled'] = 1;
		}
		if ( isset( $assoc_args['disabled'] ) ) {
			$row['enabled'] = 0;
		}

		$meta = array();
		foreach ( array( 'hook' => 'hook', 'custom-action' => 'customAction', 'priority' => 'priority' ) as $flag => $key ) {
			if ( isset( $assoc_args[ $flag ] ) ) {
				$meta[ $key ] = $assoc_args[ $flag ];
			}
		}
		if ( $meta ) {
			if ( count( wpcb2_cli_decode_hooks( $before['hook'] ) ) > 1 && ! isset( $meta['hook'] ) && ! isset( $meta['customAction'] ) ) {
				WP_CLI::error( "Snippet #$id runs on more than one hook. Pass --hook or --custom-action to replace them with one, or change it in the WPCodeBox editor." );
			}
			$row = wpcb2_cli_apply_meta( $row, $meta );
		}

		$changes = wpcb2_cli_describe_changes( $before, $row );
		if ( ! $changes ) {
			WP_CLI::success( "Snippet #$id already matches; nothing to change." );
			return;
		}

		wpcb2_cli_require_wpcodebox();
		if ( $row['original_code'] !== $before['original_code'] || $row['codeType'] !== $before['codeType'] || ( $row['enabled'] && ! $before['enabled'] ) ) {
			wpcb2_cli_assert_code_ok( $row['original_code'], $row['codeType'], "Snippet #$id" );
		}

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			WP_CLI::line( "Would change snippet #$id ({$before['title']}): " . implode( ', ', $changes ) . '.' );
			return;
		}

		wpcb2_cli_save_snippet( $id, $row, $before );
		WP_CLI::success( "Updated snippet #$id ({$row['title']}): " . implode( ', ', $changes ) . '.' );
	}

	/**
	 * Enables snippets.
	 *
	 * The code is checked first (PHP syntax, SCSS compile); a snippet that
	 * fails isn't enabled. An enabled PHP snippet runs on every request, so
	 * load the site and check its debug log afterwards.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more snippet IDs.
	 *
	 * [--dry-run]
	 * : Check the code without enabling anything.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet enable 12
	 *     $ wp wpcb2 snippet enable 12 14 --dry-run
	 */
	public function enable( $args, $assoc_args ) {
		$this->set_enabled( $args, $assoc_args, 1 );
	}

	/**
	 * Disables snippets.
	 *
	 * The quickest way to stop a snippet that's causing trouble. Nothing is
	 * deleted, and `wp wpcb2 snippet enable` turns it back on.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more snippet IDs.
	 *
	 * [--dry-run]
	 * : Say what would be disabled, without disabling anything.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet disable 12
	 */
	public function disable( $args, $assoc_args ) {
		$this->set_enabled( $args, $assoc_args, 0 );
	}

	/**
	 * Deletes snippets, with their revisions.
	 *
	 * Each snippet is first exported (meta.json and its code file) to a
	 * backup folder in the system's temp directory, and the path is printed;
	 * `wp wpcb2 snippet sync <that folder>` brings it back. Prefer `disable`
	 * when you only want a snippet to stop running.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more snippet IDs.
	 *
	 * [--yes]
	 * : Don't ask for confirmation.
	 *
	 * [--dry-run]
	 * : Say what would be deleted, without deleting anything.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet delete 12 --yes
	 */
	public function delete( $args, $assoc_args ) {
		$snippets = array();
		foreach ( $args as $id ) {
			$snippets[] = wpcb2_cli_get_snippet_or_exit( $id );
		}
		$names = array();
		foreach ( $snippets as $snippet ) {
			$names[] = "#{$snippet['id']} ({$snippet['title']})";
		}

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			WP_CLI::line( 'Would delete ' . implode( ', ', $names ) . ( 1 === count( $names ) ? ', with its revisions.' : ', with their revisions.' ) );
			return;
		}

		wpcb2_cli_require_wpcodebox();
		WP_CLI::confirm( 'Delete ' . implode( ', ', $names ) . '?', $assoc_args );

		$backup = trailingslashit( get_temp_dir() ) . 'wpcb2-cli-deleted/' . gmdate( 'Ymd-His' );
		$api    = new \Wpcb2\Api\Api();
		foreach ( $snippets as $snippet ) {
			$folder = $this->write_export( $snippet, $backup );
			$api->deleteSnippet( (int) $snippet['id'] );
			WP_CLI::success( "Deleted snippet #{$snippet['id']} ({$snippet['title']}). Backup: $folder" );
		}
	}

	/**
	 * Exports snippets to folders of files, for editing or version control.
	 *
	 * Each snippet becomes <dir>/<title-slug>/ holding meta.json (its
	 * settings) and code.<ext> (its source: code.php, code.scss, ...).
	 * Re-exporting overwrites the same folders. Edit the files, then use
	 * `wp wpcb2 snippet sync-all <dir>` to save the changes back. External
	 * JS/CSS snippets are skipped.
	 *
	 * meta.json keys: title, type, description, runType, enabled, hook or
	 * customAction, priority (hook priority), and when set: hooks (several
	 * hooks), order, location, conditions, renderType, minify, folder.
	 *
	 * ## OPTIONS
	 *
	 * <dir>
	 * : Folder to export into. Created if needed.
	 *
	 * [<id>...]
	 * : Only these snippets. Default: all.
	 *
	 * [--folder=<folder>]
	 * : Only snippets in this folder (ID or name).
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet export ./snippets
	 *     $ wp wpcb2 snippet export ./snippets 12 14
	 *
	 *     # Snapshot before a risky change; sync-all puts it back.
	 *     $ wp wpcb2 snippet export /tmp/wpcb-before
	 */
	public function export( $args, $assoc_args ) {
		global $wpdb;
		$dir = array_shift( $args );

		if ( $args ) {
			$snippets = array();
			foreach ( $args as $id ) {
				$snippets[] = wpcb2_cli_get_snippet_or_exit( $id );
			}
		} elseif ( isset( $assoc_args['folder'] ) ) {
			$snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . wpcb2_cli_snippets_table() . ' WHERE folderId = %d ORDER BY id', $this->resolve_folder( $assoc_args['folder'] ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$snippets = $wpdb->get_results( 'SELECT * FROM ' . wpcb2_cli_snippets_table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$count = 0;
		foreach ( $snippets as $snippet ) {
			if ( ! in_array( $snippet['codeType'], wpcb2_cli_types(), true ) ) {
				WP_CLI::warning( "Skipped #{$snippet['id']} ({$snippet['title']}): {$snippet['codeType']} snippets are edited in the WPCodeBox editor." );
				continue;
			}
			$folder = $this->write_export( $snippet, $dir );
			WP_CLI::log( "#{$snippet['id']} {$snippet['title']} → $folder" );
			++$count;
		}
		WP_CLI::success( "Exported $count snippet" . ( 1 === $count ? '' : 's' ) . " to $dir." );
	}

	/**
	 * Creates or updates one snippet from a folder of files.
	 *
	 * The folder holds meta.json and one code file (code.php, code.scss,
	 * code.txt, ...), as `wp wpcb2 snippet export` writes them. The snippet is
	 * matched by title (and folder, if meta.json names one): an existing one
	 * is updated, otherwise one is created. Keys missing from meta.json leave
	 * an existing snippet's settings alone; a new snippet gets the defaults
	 * (disabled, hook by type). Running it twice changes nothing the second
	 * time. A folder named in meta.json that doesn't exist yet is created.
	 *
	 * ## OPTIONS
	 *
	 * <dir>
	 * : The snippet's folder.
	 *
	 * [--dry-run]
	 * : Check the code and say what would change, without saving.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet sync ./snippets/login-logo --dry-run
	 *     $ wp wpcb2 snippet sync ./snippets/login-logo
	 */
	public function sync( $args, $assoc_args ) {
		$this->run_sync( array( rtrim( $args[0], '/' ) ), WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) );
	}

	/**
	 * Runs `sync` for every snippet folder in a directory.
	 *
	 * Everything is checked first. If any folder has a problem (bad
	 * meta.json, a PHP syntax error, SCSS that won't compile), nothing is
	 * saved and every problem is listed.
	 *
	 * ## OPTIONS
	 *
	 * <base-dir>
	 * : Directory holding one folder per snippet.
	 *
	 * [--dry-run]
	 * : Check everything and say what would change, without saving.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet sync-all ./snippets --dry-run
	 *     $ wp wpcb2 snippet sync-all ./snippets
	 *
	 * @subcommand sync-all
	 */
	public function sync_all( $args, $assoc_args ) {
		$base = rtrim( $args[0], '/' );
		if ( ! is_dir( $base ) ) {
			WP_CLI::error( "Not a directory: $base" );
		}
		$dirs = glob( $base . '/*', GLOB_ONLYDIR );
		if ( ! $dirs ) {
			WP_CLI::error( "No snippet folders in $base." );
		}
		$this->run_sync( $dirs, WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) );
	}

	/**
	 * Lists a snippet's saved revisions (its earlier code).
	 *
	 * WPCodeBox keeps the code from before each save, up to its "number of
	 * revisions" setting (10 by default). Saves from these commands add
	 * revisions the same way. `wp wpcb2 snippet restore` puts one back.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Snippet ID.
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
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet revisions 12
	 *
	 *     # Show the code a revision holds.
	 *     $ wp wpcb2 snippet revisions 12 --format=json
	 */
	public function revisions( $args, $assoc_args ) {
		global $wpdb;
		$snippet   = wpcb2_cli_get_snippet_or_exit( $args[0] );
		$revisions = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . wpcb2_cli_revisions_table() . ' WHERE snippet_id = %d ORDER BY `time` DESC, id DESC', $snippet['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$format    = WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$items     = array();
		foreach ( $revisions as $revision ) {
			$item = array(
				'id'    => $revision['id'],
				'saved' => gmdate( 'Y-m-d H:i:s', (int) $revision['time'] ) . ' UTC',
				'lines' => substr_count( $revision['old_code'], "\n" ) + 1,
				'star'  => $revision['star'],
				'note'  => $revision['note'],
			);
			if ( 'table' !== $format ) {
				$item['code'] = $revision['old_code'];
			}
			$items[] = $item;
		}
		if ( ! $items && 'table' === $format ) {
			WP_CLI::line( "Snippet #{$snippet['id']} has no revisions." );
			return;
		}
		WP_CLI\Utils\format_items( $format, $items, 'table' === $format ? array( 'id', 'saved', 'lines', 'star', 'note' ) : array( 'id', 'saved', 'lines', 'star', 'note', 'code' ) );
	}

	/**
	 * Puts a snippet's code back to a saved revision.
	 *
	 * The current code is kept as a new revision first, so a restore can be
	 * undone the same way. Only the code changes; settings stay as they are.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Snippet ID.
	 *
	 * <revision>
	 * : Revision ID, from `wp wpcb2 snippet revisions <id>`.
	 *
	 * [--dry-run]
	 * : Check the revision's code and say what would change, without saving.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp wpcb2 snippet restore 12 87
	 */
	public function restore( $args, $assoc_args ) {
		global $wpdb;
		$before = wpcb2_cli_get_snippet_or_exit( $args[0] );
		$this->refuse_unsupported( $before );
		$revision = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcb2_cli_revisions_table() . ' WHERE id = %d AND snippet_id = %d', (int) $args[1], (int) $before['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $revision ) {
			WP_CLI::error( "Snippet #{$before['id']} has no revision #{$args[1]}. `wp wpcb2 snippet revisions {$before['id']}` lists them." );
		}

		$row                  = $before;
		$row['original_code'] = $revision['old_code'];
		$changes              = wpcb2_cli_describe_changes( $before, $row );
		if ( ! $changes ) {
			WP_CLI::success( "Snippet #{$before['id']}'s code already matches revision #{$revision['id']}." );
			return;
		}

		wpcb2_cli_require_wpcodebox();
		wpcb2_cli_assert_code_ok( $row['original_code'], $row['codeType'], "Revision #{$revision['id']}" );

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			WP_CLI::line( "Would restore snippet #{$before['id']} ({$before['title']}) to revision #{$revision['id']}: " . implode( ', ', $changes ) . '.' );
			return;
		}

		wpcb2_cli_save_snippet( (int) $before['id'], $row, $before );
		WP_CLI::success( "Restored snippet #{$before['id']} ({$before['title']}) to revision #{$revision['id']}." );
	}

	/**
	 * Enables or disables snippets the way WPCodeBox's editor toggle does.
	 */
	private function set_enabled( $ids, $assoc_args, $state ) {
		global $wpdb;
		$dry_run  = WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$snippets = array();
		foreach ( $ids as $id ) {
			$snippets[] = wpcb2_cli_get_snippet_or_exit( $id );
		}

		if ( ! $dry_run ) {
			wpcb2_cli_require_wpcodebox();
		}
		if ( $state ) {
			foreach ( $snippets as $snippet ) {
				wpcb2_cli_assert_code_ok( $snippet['original_code'], $snippet['codeType'], "Snippet #{$snippet['id']} ({$snippet['title']})" );
			}
		}

		$verb = $state ? 'enable' : 'disable';
		foreach ( $snippets as $snippet ) {
			$label = "#{$snippet['id']} ({$snippet['title']})";
			if ( (int) $snippet['enabled'] === $state ) {
				WP_CLI::log( "Snippet $label is already {$verb}d." );
				continue;
			}
			if ( $dry_run ) {
				WP_CLI::line( "Would $verb snippet $label." . ( $state ? ' The code passed its checks.' : '' ) );
				continue;
			}
			$manager = new \Wpcb2\FunctionalityPlugin\Manager( false );
			if ( $state ) {
				$manager->updateStatus( (int) $snippet['id'], 1 );
			} else {
				$manager->disableSnippet( (int) $snippet['id'] );
			}
			$wpdb->update( wpcb2_cli_snippets_table(), array( 'enabled' => $state ), array( 'id' => (int) $snippet['id'] ) );
			WP_CLI::success( ucfirst( $verb ) . "d snippet $label." );
		}
	}

	/**
	 * Plans and, unless $dry_run, applies sync for each folder. Nothing is
	 * written if any folder has a problem.
	 */
	private function run_sync( array $dirs, $dry_run ) {
		$plans    = array();
		$problems = array();
		foreach ( $dirs as $dir ) {
			$plan = $this->plan_sync( $dir );
			if ( isset( $plan['problem'] ) ) {
				$problems[] = "$dir: {$plan['problem']}";
			}
			$plans[] = $plan;
		}
		if ( $problems ) {
			foreach ( $problems as $problem ) {
				WP_CLI::warning( $problem );
			}
			WP_CLI::error( count( $problems ) . ' snippet folder' . ( 1 === count( $problems ) ? ' has a problem' : 's have problems' ) . '. Nothing was saved.' );
		}

		$counts = array(
			'create'    => 0,
			'update'    => 0,
			'unchanged' => 0,
		);
		$folders = array();
		foreach ( $plans as $plan ) {
			++$counts[ $plan['action'] ];
			$title = $plan['row']['title'];
			if ( 'unchanged' === $plan['action'] ) {
				WP_CLI::log( "Unchanged: #{$plan['id']} $title" );
				continue;
			}
			if ( $dry_run ) {
				$what = 'create' === $plan['action']
					? sprintf( 'Would create "%s" (%s, %s, %s)', $title, $plan['row']['codeType'], wpcb2_cli_hook_summary( $plan['row']['hook'] ), $plan['row']['enabled'] ? 'enabled' : 'disabled' )
					: "Would update #{$plan['id']} $title: " . implode( ', ', $plan['changes'] );
				if ( $plan['folder_to_create'] ) {
					$what .= ", in a new folder \"{$plan['folder_to_create']}\"";
				}
				WP_CLI::line( $what . '.' );
				continue;
			}

			$row = $plan['row'];
			if ( $plan['folder_to_create'] ) {
				$name = $plan['folder_to_create'];
				if ( ! isset( $folders[ $name ] ) ) {
					$folders[ $name ] = wpcb2_cli_folder_id_by_name( $name ) ?: wpcb2_cli_create_folder( $name );
				}
				$row['folderId'] = $folders[ $name ];
			}
			if ( 'create' === $plan['action'] ) {
				$id = wpcb2_cli_insert_snippet( $row );
				WP_CLI::log( "Created: #$id $title" );
			} else {
				wpcb2_cli_save_snippet( $plan['id'], $row, $plan['before'] );
				WP_CLI::log( "Updated: #{$plan['id']} $title (" . implode( ', ', $plan['changes'] ) . ')' );
			}
		}

		$summary = sprintf( '%d to create, %d to update, %d unchanged.', $counts['create'], $counts['update'], $counts['unchanged'] );
		if ( $dry_run ) {
			WP_CLI::success( 'Dry run, nothing saved: ' . $summary . ( $counts['create'] + $counts['update'] ? ' The code to be saved passed its checks.' : '' ) );
		} else {
			WP_CLI::success( str_replace( 'to ', '', sprintf( '%d created, %d updated, %d unchanged.', $counts['create'], $counts['update'], $counts['unchanged'] ) ) );
		}
	}

	/**
	 * Works out what syncing one folder would do, without writing anything.
	 */
	private function plan_sync( $dir ) {
		$plan = array(
			'dir'              => $dir,
			'folder_to_create' => null,
		);

		$meta_path = $dir . '/meta.json';
		if ( ! is_readable( $meta_path ) ) {
			return $plan + array( 'problem' => 'no meta.json' );
		}
		$meta = json_decode( file_get_contents( $meta_path ), true );
		if ( ! is_array( $meta ) ) {
			return $plan + array( 'problem' => 'meta.json is not valid JSON (' . json_last_error_msg() . ')' );
		}
		if ( empty( $meta['title'] ) ) {
			return $plan + array( 'problem' => 'meta.json has no "title"' );
		}

		$code_files = glob( $dir . '/code.*' );
		if ( 1 !== count( $code_files ) ) {
			return $plan + array( 'problem' => $code_files ? 'more than one code.* file' : 'no code file (code.php, code.css, code.txt, ...)' );
		}
		$code = file_get_contents( $code_files[0] );

		// Match by title, narrowed to the folder meta.json names, if any. A
		// folder that doesn't exist yet can't hold the snippet, so it's new.
		if ( ! isset( $meta['folder'] ) ) {
			$matches = wpcb2_cli_find_by_title( $meta['title'] );
		} elseif ( '' === $meta['folder'] ) {
			$matches = wpcb2_cli_find_by_title( $meta['title'], 0 );
		} else {
			$folder_id = wpcb2_cli_folder_id_by_name( $meta['folder'] );
			$matches   = $folder_id ? wpcb2_cli_find_by_title( $meta['title'], $folder_id ) : array();
		}
		if ( count( $matches ) > 1 ) {
			return $plan + array( 'problem' => 'several snippets are titled "' . $meta['title'] . '" (#' . implode( ', #', wp_list_pluck( $matches, 'id' ) ) . '); add "folder" to meta.json or rename one' );
		}

		if ( $matches ) {
			$before = $matches[0];
			if ( ! in_array( $before['codeType'], wpcb2_cli_types(), true ) ) {
				return $plan + array( 'problem' => "#{$before['id']} is a {$before['codeType']} snippet, which is edited in the WPCodeBox editor" );
			}
			$row = $before;
		} else {
			$before          = null;
			$row             = wpcb2_cli_base_row();
			$row['title']    = $meta['title'];
			$row['codeType'] = $this->type_from_file( $code_files[0] );
		}

		$folder_to_create = null;
		$row              = wpcb2_cli_apply_meta( $row, $meta, $folder_to_create );
		if ( is_string( $row ) ) {
			return $plan + array( 'problem' => $row );
		}
		$row['original_code'] = $code;
		if ( ! $before && ! isset( $meta['hook'] ) && ! isset( $meta['customAction'] ) && ! isset( $meta['hooks'] ) ) {
			$row['hook'] = wp_json_encode( wpcb2_cli_build_hook( wpcb2_cli_default_hook( $row['codeType'] ), null, isset( $meta['priority'] ) ? (int) $meta['priority'] : null ) );
		}
		$plan['folder_to_create'] = $folder_to_create;
		$plan['row']              = $row;

		if ( $before ) {
			$changes = wpcb2_cli_describe_changes( $before, $row );
			if ( $folder_to_create ) {
				$changes[] = "folder (→ new folder \"$folder_to_create\")";
			}
			$plan['id']      = (int) $before['id'];
			$plan['before']  = $before;
			$plan['changes'] = $changes;
			$plan['action']  = $changes ? 'update' : 'unchanged';
		} else {
			$plan['action'] = 'create';
		}

		$checks_needed = 'create' === $plan['action'] || ( $before && ( $row['original_code'] !== $before['original_code'] || $row['codeType'] !== $before['codeType'] || ( $row['enabled'] && ! $before['enabled'] ) ) );
		if ( 'unchanged' !== $plan['action'] ) {
			wpcb2_cli_require_wpcodebox();
		}
		if ( $checks_needed ) {
			$problem = wpcb2_cli_check_code( $row['original_code'], $row['codeType'] );
			if ( $problem ) {
				return $plan + array( 'problem' => $problem );
			}
		}

		return $plan;
	}

	/**
	 * Snippet type for a new snippet, from its code file's extension.
	 */
	private function type_from_file( $path ) {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return in_array( $ext, array( 'php', 'css', 'scss', 'js', 'html', 'json', 'md' ), true ) ? $ext : 'php';
	}

	/**
	 * Writes one snippet's meta.json and code file under $base. Returns the folder.
	 */
	private function write_export( array $snippet, $base ) {
		$slug   = sanitize_title( $snippet['title'] );
		$slug   = '' === $slug ? 'snippet-' . $snippet['id'] : $slug;
		$folder = rtrim( $base, '/' ) . '/' . $slug;

		// A folder holding a different snippet keeps it; this one gets its ID appended.
		if ( is_readable( $folder . '/meta.json' ) ) {
			$existing = json_decode( file_get_contents( $folder . '/meta.json' ), true );
			if ( ! is_array( $existing ) || ! isset( $existing['title'] ) || $existing['title'] !== $snippet['title'] ) {
				$folder .= '-' . $snippet['id'];
			}
		}

		if ( ! is_dir( $folder ) && ! wp_mkdir_p( $folder ) ) {
			WP_CLI::error( "Can't create $folder" );
		}
		foreach ( glob( $folder . '/code.*' ) as $old ) {
			unlink( $old );
		}
		file_put_contents( $folder . '/meta.json', wp_json_encode( wpcb2_cli_snippet_meta( $snippet ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
		file_put_contents( $folder . '/code.' . wpcb2_cli_code_extension( $snippet['codeType'] ), $snippet['original_code'] );

		return $folder;
	}

	/**
	 * Folder ID from an ID or a name. Stops if a name doesn't exist.
	 */
	private function resolve_folder( $folder ) {
		if ( is_numeric( $folder ) ) {
			return (int) $folder;
		}
		$id = wpcb2_cli_folder_id_by_name( $folder );
		if ( ! $id ) {
			WP_CLI::error( "No folder named \"$folder\". `wp wpcb2 folder list` shows them; `wp wpcb2 folder create` makes one." );
		}
		return $id;
	}

	private function refuse_unsupported( array $snippet ) {
		if ( ! in_array( $snippet['codeType'], wpcb2_cli_types(), true ) ) {
			WP_CLI::error( "Snippet #{$snippet['id']} is a {$snippet['codeType']} snippet. Edit it in the WPCodeBox editor; here it can only be listed, read, enabled, disabled and deleted." );
		}
	}
}
