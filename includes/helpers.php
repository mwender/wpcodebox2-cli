<?php
/**
 * Shared helpers for the wpcb2 commands.
 *
 * Reads go straight to WPCodeBox 2's tables. Writes go through WPCodeBox's
 * own Api class wherever it has one, so a save from the CLI does what a save
 * in its editor does: compile SCSS, minify, keep a revision, rewrite external
 * files and the Functionality Plugin, and recompile snippets that use a
 * changed SCSS partial.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Snippet types the CLI can create and edit. External JS/CSS (ex_js,
 * ex_css) and LESS are left to the WPCodeBox editor: the first two need
 * fields the CLI doesn't model, and WPCodeBox's LESS compiler exits the
 * process on an error.
 */
function wpcb2_cli_types() {
	return array( 'php', 'css', 'scss', 'scssp', 'js', 'html', 'json', 'txt', 'md' );
}

/**
 * Hook aliases accepted by --hook, mapped to the value and label WPCodeBox's
 * editor stores. Any other --hook value is stored as a literal WordPress hook
 * name, the way the editor stores one picked from its hook list.
 */
function wpcb2_cli_hook_aliases() {
	return array(
		'root'            => array( 'custom_root', 'Root' ),
		'plugins_loaded'  => array( 'custom_plugins_loaded', 'Plugins Loaded' ),
		'frontend_header' => array( 'custom_frontend_header', 'Frontend Header' ),
		'frontend_footer' => array( 'custom_frontend_footer', 'Frontend Footer' ),
		'login_header'    => array( 'custom_login_header', 'Login Header' ),
		'login_footer'    => array( 'custom_login_footer', 'Login Footer' ),
		'admin_header'    => array( 'custom_admin_header', 'Admin Header' ),
		'admin_footer'    => array( 'custom_admin_footer', 'Admin Footer' ),
	);
}

function wpcb2_cli_snippets_table() {
	global $wpdb;
	return $wpdb->prefix . 'wpcb_snippets';
}

function wpcb2_cli_folders_table() {
	global $wpdb;
	return $wpdb->prefix . 'wpcb_folders';
}

function wpcb2_cli_revisions_table() {
	global $wpdb;
	return $wpdb->prefix . 'wpcb_revisions';
}

/**
 * Columns each table should have, from the CREATE TABLE in WPCodeBox 2.
 * `wp wpcb2 status` compares these with the live tables.
 */
function wpcb2_cli_expected_columns() {
	return array(
		'snippets'  => array( 'id', 'title', 'description', 'enabled', 'priority', 'runType', 'code', 'original_code', 'codeType', 'conditions', 'location', 'tagOptions', 'hook', 'renderType', 'minify', 'snippet_order', 'addToQuickActions', 'savedToCloud', 'remoteId', 'externalUrl', 'secret', 'folderId', 'error', 'errorMessage', 'errorTrace', 'errorLine', 'devMode', 'lastModified' ),
		'folders'   => array( 'id', 'name', 'savedToCloud', 'remoteId', 'folder_order' ),
		'revisions' => array( 'id', 'snippet_id', 'old_code', 'star', 'note', 'time' ),
	);
}

/**
 * Runs $callback with PHP deprecation notices silenced. The SCSS compiler
 * bundled with WPCodeBox 2 prints a screenful of them under PHP 8.4, which
 * buries the command's own output.
 */
function wpcb2_cli_quietly( callable $callback ) {
	$level = error_reporting();
	error_reporting( $level & ~E_DEPRECATED & ~E_USER_DEPRECATED );
	try {
		return $callback();
	} finally {
		error_reporting( $level );
	}
}

/**
 * Whether WPCodeBox 2's own classes are loaded.
 */
function wpcb2_cli_wpcodebox_loaded() {
	return class_exists( '\Wpcb2\Api\Api' ) && class_exists( '\Wpcb2\FunctionalityPlugin\Manager' );
}

/**
 * Stops with a clear message when a write needs WPCodeBox 2 and it isn't loaded.
 */
function wpcb2_cli_require_wpcodebox() {
	if ( wpcb2_cli_wpcodebox_loaded() ) {
		return;
	}
	WP_CLI::error( "WPCodeBox 2 isn't loaded, and changes are saved through its own code. Activate WPCodeBox 2. If you're running wp with --skip-plugins, skip every plugin except wpcodebox2 and wpcodebox2-cli." );
}

/**
 * A wpcb_snippets row with every NOT NULL column set, so an insert works
 * under strict SQL modes (WPCodeBox's own insert leaves several out).
 */
function wpcb2_cli_base_row() {
	return array(
		'title'             => '',
		'description'       => '',
		'enabled'           => 0,
		'priority'          => 10,
		'runType'           => 'always',
		'code'              => '',
		'original_code'     => '',
		'codeType'          => 'php',
		'conditions'        => '[]',
		'location'          => '',
		'tagOptions'        => '[]',
		'hook'              => '[]',
		'renderType'        => 'inline',
		'minify'            => 0,
		'snippet_order'     => -1,
		'addToQuickActions' => 0,
		'savedToCloud'      => 0,
		'remoteId'          => 0,
		'externalUrl'       => 0,
		'secret'            => '',
		'folderId'          => 0,
		'error'             => 0,
		'errorMessage'      => '',
		'errorTrace'        => '',
		'errorLine'         => 0,
		'devMode'           => 0,
		'lastModified'      => (string) time(),
	);
}

function wpcb2_cli_default_hook( $code_type ) {
	return 'php' === $code_type ? 'plugins_loaded' : 'frontend_header';
}

/**
 * Builds the hook column: a list with one {hook:{value,label}, priority} entry.
 *
 * @param string|null $hook          An alias from wpcb2_cli_hook_aliases() or a WordPress hook name.
 * @param string|null $custom_action A WordPress action, stored as WPCodeBox's "Custom Action".
 * @param int|null    $priority      Hook priority, default 10.
 */
function wpcb2_cli_build_hook( $hook, $custom_action, $priority ) {
	$aliases = wpcb2_cli_hook_aliases();
	$entry   = array();

	if ( $custom_action ) {
		$entry['hook']         = array( 'value' => 'custom_custom_action', 'label' => 'Custom Action' );
		$entry['customAction'] = $custom_action;
	} elseif ( isset( $aliases[ $hook ] ) ) {
		$entry['hook'] = array( 'value' => $aliases[ $hook ][0], 'label' => $aliases[ $hook ][1] );
	} else {
		$entry['hook'] = array( 'value' => $hook, 'label' => $hook );
	}

	$entry['priority'] = null === $priority ? 10 : (int) $priority;

	return array( $entry );
}

/**
 * Decodes the hook column into its list of entries.
 */
function wpcb2_cli_decode_hooks( $hook_json ) {
	$hooks = json_decode( (string) $hook_json, true );
	return is_array( $hooks ) ? $hooks : array();
}

/**
 * A short description of a snippet's hooks, such as "plugins_loaded@10".
 */
function wpcb2_cli_hook_summary( $hook_json ) {
	$parts = array();
	foreach ( wpcb2_cli_decode_hooks( $hook_json ) as $entry ) {
		$simple  = wpcb2_cli_simple_hook( $entry );
		$name    = $simple ? ( isset( $simple['customAction'] ) ? $simple['customAction'] : $simple['hook'] ) : '?';
		$parts[] = $name . '@' . ( isset( $entry['priority'] ) ? (int) $entry['priority'] : 10 );
	}
	return implode( ', ', $parts );
}

/**
 * Turns one hook entry back into the CLI's vocabulary: ['hook' => alias or
 * WordPress hook] or ['customAction' => action], plus 'priority'. Returns
 * null for entries it can't express that way (shortcodes and the like).
 */
function wpcb2_cli_simple_hook( $entry ) {
	if ( ! isset( $entry['hook'] ) ) {
		return null;
	}
	$value = is_array( $entry['hook'] ) ? ( isset( $entry['hook']['value'] ) ? $entry['hook']['value'] : null ) : $entry['hook'];
	if ( ! is_string( $value ) || '' === $value || ! empty( $entry['shortcode'] ) ) {
		return null;
	}

	$priority = isset( $entry['priority'] ) ? (int) $entry['priority'] : 10;

	if ( 'custom_custom_action' === $value ) {
		return empty( $entry['customAction'] ) ? null : array( 'customAction' => $entry['customAction'], 'priority' => $priority );
	}

	foreach ( wpcb2_cli_hook_aliases() as $alias => $stored ) {
		if ( $stored[0] === $value || ( 'root' === $alias && 'root' === $value ) ) {
			return array( 'hook' => $alias, 'priority' => $priority );
		}
	}

	return array( 'hook' => $value, 'priority' => $priority );
}

/**
 * Reads code from --code, or from --code-file (a path, or - for stdin).
 * Returns null when neither was given.
 */
function wpcb2_cli_read_code( $assoc_args ) {
	if ( isset( $assoc_args['code-file'] ) ) {
		$file = $assoc_args['code-file'];
		if ( '-' === $file ) {
			return file_get_contents( 'php://stdin' );
		}
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( "Can't read code file: $file" );
		}
		return file_get_contents( $file );
	}
	if ( isset( $assoc_args['code'] ) ) {
		return $assoc_args['code'];
	}
	return null;
}

/**
 * Checks code before it's saved or enabled. PHP is parsed for syntax errors;
 * SCSS is compiled with WPCodeBox's own compiler. Returns null when the code
 * passes, or a message saying what's wrong.
 */
function wpcb2_cli_check_code( $code, $type ) {
	if ( 'php' === $type ) {
		$source = $code;
		$offset = 0;
		if ( ! preg_match( '/^\s*<\?php/', $source ) ) {
			$source = "<?php\n" . $source;
			$offset = 1;
		}
		try {
			token_get_all( $source, TOKEN_PARSE );
		} catch ( \ParseError $e ) {
			return sprintf( 'PHP syntax error on line %d: %s', $e->getLine() - $offset, $e->getMessage() );
		}
		return null;
	}

	if ( 'scss' === $type || 'scssp' === $type ) {
		if ( ! class_exists( '\Wpcb2\Compiler' ) ) {
			return null; // Writes already require WPCodeBox; reads don't check.
		}
		try {
			wpcb2_cli_quietly(
				function () use ( $code, $type ) {
					$compiler = new \Wpcb2\Compiler();
					$compiler->compileCode( $code, $type );
				}
			);
		} catch ( \Throwable $e ) {
			return 'SCSS compile error: ' . $e->getMessage();
		}
	}

	return null;
}

/**
 * Stops with an error if the code fails wpcb2_cli_check_code().
 */
function wpcb2_cli_assert_code_ok( $code, $type, $label ) {
	$problem = wpcb2_cli_check_code( $code, $type );
	if ( $problem ) {
		WP_CLI::error( "$label: " . rtrim( $problem, '.' ) . '. Nothing was saved.' );
	}
}

function wpcb2_cli_get_snippet( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcb2_cli_snippets_table() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function wpcb2_cli_get_snippet_or_exit( $id ) {
	$snippet = wpcb2_cli_get_snippet( $id );
	if ( ! $snippet ) {
		WP_CLI::error( "Snippet #$id not found. `wp wpcb2 snippet list` shows the IDs." );
	}
	return $snippet;
}

/**
 * Snippets with this exact title, optionally in one folder.
 */
function wpcb2_cli_find_by_title( $title, $folder_id = null ) {
	global $wpdb;
	$table = wpcb2_cli_snippets_table();
	if ( null === $folder_id ) {
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE title = %s ORDER BY id", $title ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE title = %s AND folderId = %d ORDER BY id", $title, $folder_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

function wpcb2_cli_folders() {
	global $wpdb;
	return $wpdb->get_results( 'SELECT * FROM ' . wpcb2_cli_folders_table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function wpcb2_cli_folder_name( $folder_id ) {
	if ( ! $folder_id ) {
		return '';
	}
	foreach ( wpcb2_cli_folders() as $folder ) {
		if ( (int) $folder['id'] === (int) $folder_id ) {
			return $folder['name'];
		}
	}
	return '';
}

function wpcb2_cli_folder_id_by_name( $name ) {
	foreach ( wpcb2_cli_folders() as $folder ) {
		if ( $folder['name'] === $name ) {
			return (int) $folder['id'];
		}
	}
	return 0;
}

/**
 * Creates a folder the way WPCodeBox's editor does. Returns its ID.
 */
function wpcb2_cli_create_folder( $name ) {
	global $wpdb;
	$inserted = $wpdb->insert(
		wpcb2_cli_folders_table(),
		array(
			'name'         => $name,
			'savedToCloud' => 0,
			'remoteId'     => 0,
			'folder_order' => -1,
		)
	);
	if ( false === $inserted ) {
		WP_CLI::error( 'Creating the folder failed: ' . $wpdb->last_error );
	}
	$id      = (int) $wpdb->insert_id;
	$manager = new \Wpcb2\FunctionalityPlugin\Manager( false );
	if ( $manager->isEnabled() ) {
		$manager->createFolder( $name );
	}
	return $id;
}

/**
 * Turns a snippet row into the data WPCodeBox's Api::updateSnippet() expects
 * from its editor.
 */
function wpcb2_cli_api_data( array $row ) {
	$decode = function ( $value, $fallback ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( null === $value || '' === $value ) {
			return $fallback;
		}
		$decoded = json_decode( $value, true );
		return is_array( $decoded ) ? $decoded : $value;
	};

	$data = array(
		'title'             => $row['title'],
		'description'       => $row['description'],
		'priority'          => (int) $row['priority'],
		'runType'           => array( 'value' => $row['runType'] ),
		'code'              => $row['original_code'],
		'codeType'          => array( 'value' => $row['codeType'] ),
		'conditions'        => $decode( $row['conditions'], array() ),
		'location'          => array( 'value' => (string) $row['location'] ),
		'hook'              => $decode( $row['hook'], wpcb2_cli_build_hook( wpcb2_cli_default_hook( $row['codeType'] ), null, null ) ),
		'minify'            => (int) $row['minify'],
		'addToQuickActions' => (int) $row['addToQuickActions'],
		'tagOptions'        => $row['tagOptions'],
	);

	if ( null !== $row['renderType'] && '' !== $row['renderType'] ) {
		$data['renderType'] = array( 'value' => $row['renderType'] );
	}

	return $data;
}

/**
 * Saves a snippet row through WPCodeBox. $row is the whole row as it should
 * end up. Columns WPCodeBox's update doesn't write (enabled, folderId) are
 * written first, so its Functionality Plugin export sees the new state.
 */
function wpcb2_cli_save_snippet( $id, array $row, array $before ) {
	global $wpdb;

	$direct = array();
	foreach ( array( 'enabled', 'folderId' ) as $column ) {
		if ( (string) $row[ $column ] !== (string) $before[ $column ] ) {
			$direct[ $column ] = (int) $row[ $column ];
		}
	}
	if ( $direct ) {
		$wpdb->update( wpcb2_cli_snippets_table(), $direct, array( 'id' => (int) $id ) );
	}

	$api = new \Wpcb2\Api\Api();
	try {
		wpcb2_cli_quietly(
			function () use ( $api, $id, $row ) {
				$api->updateSnippet( (int) $id, wpcb2_cli_api_data( $row ) );
			}
		);
	} catch ( \Throwable $e ) {
		WP_CLI::warning( "Snippet #$id was saved, but WPCodeBox reported a problem: " . $e->getMessage() );
	}

	if ( isset( $direct['enabled'] ) ) {
		$manager = new \Wpcb2\FunctionalityPlugin\Manager( false );
		$manager->updateStatus( (int) $id, (int) $row['enabled'] );
	}
}

/**
 * Inserts a new snippet and saves it through WPCodeBox. Returns its ID.
 */
function wpcb2_cli_insert_snippet( array $row ) {
	global $wpdb;

	if ( 'php' === $row['codeType'] && '' === $row['secret'] ) {
		$row['secret'] = sha1( uniqid( '', true ) . wp_salt() . bin2hex( random_bytes( 16 ) ) );
	}

	// Inserting the source as original_code means WPCodeBox's update keeps no
	// empty "before" revision for a snippet that's only just been created.
	$insert         = $row;
	$insert['code'] = '';
	$inserted       = $wpdb->insert( wpcb2_cli_snippets_table(), $insert );
	if ( false === $inserted ) {
		WP_CLI::error( 'Creating the snippet failed: ' . $wpdb->last_error );
	}
	$id = (int) $wpdb->insert_id;

	$api = new \Wpcb2\Api\Api();
	try {
		wpcb2_cli_quietly(
			function () use ( $api, $id, $row ) {
				$api->updateSnippet( $id, wpcb2_cli_api_data( $row ) );
			}
		);
	} catch ( \Throwable $e ) {
		WP_CLI::warning( "Snippet #$id was created, but WPCodeBox reported a problem: " . $e->getMessage() );
	}

	if ( (int) $row['enabled'] ) {
		$manager = new \Wpcb2\FunctionalityPlugin\Manager( false );
		$manager->updateStatus( $id, 1 );
	}

	return $id;
}

/**
 * Lists what differs between two rows, for --dry-run and sync output.
 */
function wpcb2_cli_describe_changes( array $before, array $after ) {
	$labels  = array(
		'title'       => 'title',
		'description' => 'description',
		'codeType'    => 'type',
		'runType'     => 'run type',
		'location'    => 'location',
		'priority'    => 'priority',
		'conditions'  => 'conditions',
		'renderType'  => 'render type',
		'minify'      => 'minify',
	);
	$changes = array();

	if ( $before['original_code'] !== $after['original_code'] ) {
		$lines     = function ( $code ) {
			$n = substr_count( rtrim( $code, "\n" ), "\n" ) + 1;
			return $n . ( 1 === $n ? ' line' : ' lines' );
		};
		$changes[] = sprintf( 'code (%s → %s)', $lines( $before['original_code'] ), $lines( $after['original_code'] ) );
	}
	if ( (int) $before['enabled'] !== (int) $after['enabled'] ) {
		$changes[] = (int) $after['enabled'] ? 'enabled' : 'disabled';
	}
	if ( wpcb2_cli_decode_hooks( $before['hook'] ) != wpcb2_cli_decode_hooks( $after['hook'] ) ) { // phpcs:ignore Universal.Operators.StrictComparisons
		$changes[] = sprintf( 'hook (%s → %s)', wpcb2_cli_hook_summary( $before['hook'] ), wpcb2_cli_hook_summary( $after['hook'] ) );
	}
	if ( (int) $before['folderId'] !== (int) $after['folderId'] ) {
		$changes[] = sprintf( 'folder (%s → %s)', wpcb2_cli_folder_name( $before['folderId'] ) ?: 'none', wpcb2_cli_folder_name( $after['folderId'] ) ?: 'none' );
	}
	foreach ( $labels as $column => $label ) {
		if ( (string) $before[ $column ] !== (string) $after[ $column ] ) {
			$changes[] = $label;
		}
	}

	return $changes;
}

/**
 * File extension for a snippet's code file in an export folder.
 */
function wpcb2_cli_code_extension( $type ) {
	$map = array(
		'scssp' => 'scss',
		'ex_js' => 'txt',
		'ex_css' => 'txt',
	);
	return isset( $map[ $type ] ) ? $map[ $type ] : $type;
}

/**
 * The meta.json contents for a snippet, in the vocabulary `snippet sync` reads.
 */
function wpcb2_cli_snippet_meta( array $snippet ) {
	$meta = array(
		'title'       => $snippet['title'],
		'type'        => $snippet['codeType'],
		'description' => $snippet['description'],
		'runType'     => $snippet['runType'],
		'enabled'     => (bool) (int) $snippet['enabled'],
	);

	$hooks = wpcb2_cli_decode_hooks( $snippet['hook'] );
	$one   = 1 === count( $hooks ) ? wpcb2_cli_simple_hook( $hooks[0] ) : null;
	if ( $one ) {
		$meta = array_merge( $meta, $one );
	} elseif ( $hooks ) {
		$meta['hooks'] = $hooks;
	}

	if ( (int) $snippet['priority'] !== 10 ) {
		$meta['order'] = (int) $snippet['priority'];
	}
	if ( '' !== (string) $snippet['location'] ) {
		$meta['location'] = $snippet['location'];
	}
	$conditions = json_decode( (string) $snippet['conditions'], true );
	if ( ! empty( $conditions ) ) {
		$meta['conditions'] = $conditions;
	}
	if ( null !== $snippet['renderType'] && '' !== $snippet['renderType'] && 'inline' !== $snippet['renderType'] ) {
		$meta['renderType'] = $snippet['renderType'];
	}
	if ( (int) $snippet['minify'] ) {
		$meta['minify'] = true;
	}
	$folder = wpcb2_cli_folder_name( $snippet['folderId'] );
	if ( '' !== $folder ) {
		$meta['folder'] = $folder;
	}

	return $meta;
}

/**
 * Applies meta.json values to a row. Keys that are absent leave the row's
 * value alone. Returns the new row, or a string describing a problem.
 *
 * @param array       $row              Row to change.
 * @param array       $meta             Decoded meta.json, or the equivalent from command flags.
 * @param string|null $folder_to_create Set to the folder name when meta names a folder that doesn't exist yet.
 */
function wpcb2_cli_apply_meta( array $row, array $meta, &$folder_to_create = null ) {
	if ( isset( $meta['type'] ) ) {
		if ( ! in_array( $meta['type'], wpcb2_cli_types(), true ) ) {
			return 'unsupported type "' . $meta['type'] . '" (use one of ' . implode( ', ', wpcb2_cli_types() ) . ')';
		}
		$row['codeType'] = $meta['type'];
	}
	if ( isset( $meta['description'] ) ) {
		$row['description'] = (string) $meta['description'];
	}
	if ( isset( $meta['runType'] ) ) {
		if ( ! in_array( $meta['runType'], array( 'always', 'once', 'never', 'external' ), true ) ) {
			return 'unknown runType "' . $meta['runType'] . '"';
		}
		$row['runType'] = $meta['runType'];
	}
	if ( array_key_exists( 'enabled', $meta ) ) {
		$row['enabled'] = $meta['enabled'] ? 1 : 0;
	}
	if ( isset( $meta['location'] ) ) {
		$row['location'] = (string) $meta['location'];
	}
	if ( isset( $meta['order'] ) ) {
		$row['priority'] = (int) $meta['order'];
	}
	if ( isset( $meta['conditions'] ) ) {
		$row['conditions'] = wp_json_encode( $meta['conditions'] );
	}
	if ( isset( $meta['renderType'] ) ) {
		$row['renderType'] = (string) $meta['renderType'];
	}
	if ( array_key_exists( 'minify', $meta ) ) {
		$row['minify'] = $meta['minify'] ? 1 : 0;
	}
	if ( isset( $meta['hooks'] ) ) {
		if ( ! is_array( $meta['hooks'] ) ) {
			return '"hooks" must be a list';
		}
		if ( wpcb2_cli_decode_hooks( $row['hook'] ) != $meta['hooks'] ) { // phpcs:ignore Universal.Operators.StrictComparisons
			$row['hook'] = wp_json_encode( $meta['hooks'] );
		}
	} elseif ( isset( $meta['hook'] ) || isset( $meta['customAction'] ) || isset( $meta['priority'] ) ) {
		$hook          = isset( $meta['hook'] ) ? $meta['hook'] : null;
		$custom_action = isset( $meta['customAction'] ) ? $meta['customAction'] : null;
		if ( ! $hook && ! $custom_action ) {
			$current       = wpcb2_cli_decode_hooks( $row['hook'] );
			$simple        = $current ? wpcb2_cli_simple_hook( $current[0] ) : null;
			$hook          = $simple && isset( $simple['hook'] ) ? $simple['hook'] : null;
			$custom_action = $simple && isset( $simple['customAction'] ) ? $simple['customAction'] : null;
			if ( ! $hook && ! $custom_action ) {
				$hook = wpcb2_cli_default_hook( $row['codeType'] );
			}
		}
		$new_hooks = wpcb2_cli_build_hook( $hook, $custom_action, isset( $meta['priority'] ) ? (int) $meta['priority'] : null );
		$current   = wpcb2_cli_decode_hooks( $row['hook'] );
		// Same hook and priority as now: keep the stored entry, label and all.
		if ( 1 !== count( $current ) || wpcb2_cli_simple_hook( $current[0] ) !== wpcb2_cli_simple_hook( $new_hooks[0] ) ) {
			$row['hook'] = wp_json_encode( $new_hooks );
		}
	}
	if ( isset( $meta['folder'] ) ) {
		if ( '' === $meta['folder'] ) {
			$row['folderId'] = 0;
		} else {
			$folder_id = wpcb2_cli_folder_id_by_name( $meta['folder'] );
			if ( $folder_id ) {
				$row['folderId'] = $folder_id;
			} else {
				$folder_to_create = (string) $meta['folder'];
			}
		}
	}
	return $row;
}
