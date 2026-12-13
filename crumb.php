<?php
/**
 * Plugin Name: Crumb
 * Plugin URI: https://wordpress.org/plugins/crumb/
 * Description: Embeds the Crumb meeting finder widget on any page or post using a shortcode.
 * Version: 1.9.1
 * Author: bmltenabled
 * Author URI: https://bmlt.app
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: crumb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CRUMB_VERSION', '1.8.8' );

class Crumb {

	private static ?self $instance = null;
	private static ?bool $shortcode_geolocation        = null;
	private static ?bool $shortcode_geolocation_on_load = null;
	private static ?int $shortcode_geolocation_radius = null;
	private static ?string $shortcode_language        = null;
	private static ?array $crouton_options             = null;
	private static array $compat_tags                  = [];

	const DEFAULT_CDN_URL = 'https://cdn.aws.bmlt.app/crumb-widget.js';
	const REWRITE_VERSION = '1';

	/** Languages the widget supports (kept in sync with src/stores/localization.ts). */
	const SUPPORTED_LANGUAGES = [ 'en', 'es', 'fr', 'de', 'pt', 'it', 'sv', 'da', 'el', 'fa', 'pl', 'ru', 'ja', 'fi' ];

	/** Columns the widget can render in list view, in the widget's canonical order. */
	const AVAILABLE_COLUMNS = [ 'time', 'distance', 'name', 'location', 'address', 'service_body', 'formats' ];

	/** Columns the widget shows when `columns` is not set. */
	const DEFAULT_COLUMNS = [ 'time', 'distance', 'name', 'location', 'address' ];

	/**
	 * Tag → forced view for crouton-named shortcodes.
	 * Map-flavored tags become "both" (map + list) so users don't lose the list view
	 * they previously saw next to the map. Tabs become plain list.
	 */
	const CROUTON_VIEW_MAP = [
		'crouton_map'  => 'both',
		'crouton_tabs' => 'list',
		'bmlt_map'     => 'both',
		'bmlt_tabs'    => 'list',
	];

	/**
	 * Crouton helper shortcodes with no crumb equivalent.
	 * Registered as empty-string stubs so pages don't show the literal shortcode
	 * text after crouton is deactivated.
	 */
	const CROUTON_NOOP_TAGS = [
		'init_crouton',
		'service_body_names',
		'root_service_body',
		'bmlt_handlebar',
	];

	/**
	 * Crouton count shortcodes → which count to render.
	 * Server-side; results cached in a transient.
	 */
	const CROUTON_COUNT_TAGS = [
		'meeting_count' => 'meetings',
		'bmlt_count'    => 'meetings',
		'group_count'   => 'groups',
	];

	const COUNTS_CACHE_TTL         = HOUR_IN_SECONDS;
	const COUNTS_CACHE_TTL_FAILURE = MINUTE_IN_SECONDS;
	const COUNTS_FETCH_TIMEOUT     = 3;

	const DONATE_URL = 'https://bmltproject.org/donate/';

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'crumb', [ static::class, 'setup_shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ static::class, 'assets' ] );
		add_action( 'wp_footer', [ static::class, 'localize_config' ], 1 );
		add_action( 'admin_menu', [ static::class, 'admin_menu' ] );
		add_action( 'admin_init', [ static::class, 'register_settings' ] );
		add_action( 'init', [ static::class, 'init_rewrite_rules' ] );
		// Priority 20 so this runs after crouton (if active) has registered its own shortcodes.
		add_action( 'init', [ static::class, 'register_crouton_shortcodes' ], 20 );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ static::class, 'settings_link' ] );
		add_filter( 'plugin_row_meta', [ static::class, 'plugin_row_meta' ], 10, 2 );
	}

	// -------------------------------------------------------------------------
	// Activation / Deactivation
	// -------------------------------------------------------------------------

	public static function activate(): void {
		$base_path = get_option( 'crumb_base_path', '' );
		if ( ! empty( $base_path ) ) {
			self::register_rewrite_rules( $base_path );
			flush_rewrite_rules();
		}
		update_option( 'crumb_rewrite_version', self::REWRITE_VERSION );
	}

	public static function deactivate(): void {
		flush_rewrite_rules();
		delete_option( 'crumb_rewrite_version' );
	}

	// -------------------------------------------------------------------------
	// Rewrite Rules
	// -------------------------------------------------------------------------

	private static function register_rewrite_rules( string $base_path ): void {
		if ( empty( $base_path ) ) {
			return;
		}
		$base_path = trim( $base_path, '/' );
		add_rewrite_rule(
			'^' . preg_quote( $base_path, '/' ) . '(/.*)?$',
			'index.php?pagename=' . $base_path,
			'top'
		);
	}

	public static function init_rewrite_rules(): void {
		$base_path = get_option( 'crumb_base_path', '' );

		if ( ! empty( $base_path ) ) {
			self::register_rewrite_rules( $base_path );

			if ( get_option( 'crumb_rewrite_version' ) !== self::REWRITE_VERSION ) {
				flush_rewrite_rules();
				update_option( 'crumb_rewrite_version', self::REWRITE_VERSION );
			}
		}
	}

	// -------------------------------------------------------------------------
	// Crouton Compatibility
	//
	// Lets sites running the crouton plugin switch to crumb without editing
	// pages. Crouton-named shortcodes are mapped to [crumb] output, and crouton's
	// saved settings (bmlt_tabs_options) are used as a fallback whenever the
	// matching crumb_* option is empty.
	// -------------------------------------------------------------------------

	private static function crouton_options(): array {
		if ( null === self::$crouton_options ) {
			$opts                   = get_option( 'bmlt_tabs_options', [] );
			self::$crouton_options  = is_array( $opts ) ? $opts : [];
		}
		return self::$crouton_options;
	}

	/**
	 * Map a crumb option key to the matching value from crouton's bmlt_tabs_options.
	 * Returns '' if there is no equivalent or it's unset.
	 */
	private static function crouton_fallback_value( string $crumb_key ): string {
		$opts = self::crouton_options();
		switch ( $crumb_key ) {
			case 'crumb_server':
				return isset( $opts['root_server'] ) ? (string) $opts['root_server'] : '';
			case 'crumb_service_body':
				if ( ! empty( $opts['service_bodies'] ) && is_array( $opts['service_bodies'] ) ) {
					// Crouton stores each entry as a 4-part CSV string built in
					// crouton/js/bmlt_tabs_admin.js: "name,id,parent_id,parent_name".
					// The service body ID lives at index [1]. Bare-integer entries
					// (legacy / hand-edited) are treated as the ID directly.
					$ids = [];
					foreach ( $opts['service_bodies'] as $entry ) {
						$entry = (string) $entry;
						if ( false !== strpos( $entry, ',' ) ) {
							$parts = explode( ',', $entry );
							$id    = isset( $parts[1] ) ? (int) trim( $parts[1] ) : 0;
						} else {
							$id = (int) trim( $entry );
						}
						if ( 0 !== $id ) {
							$ids[] = $id;
						}
					}
					if ( ! empty( $ids ) ) {
						return implode( ',', $ids );
					}
				}
				return isset( $opts['service_body'] ) ? (string) $opts['service_body'] : '';
			case 'crumb_format_ids':
				return isset( $opts['formats'] ) ? (string) $opts['formats'] : '';
			case 'crumb_update_url':
				return self::crouton_update_url_to_template(
					isset( $opts['report_update_url'] ) ? (string) $opts['report_update_url'] : ''
				);
			case 'crumb_view':
				// Crouton's "Companion Map" setting (bmlt_tabs_options['show_map']):
				//   '0'     → No Map                  → list
				//   '1'     → Show Map and Table      → both
				//   'embed' → Embed Map as Table Page → list (crumb has no separate "map tab"
				//                                       view; the widget's runtime toggle still
				//                                       lets the visitor switch to map)
				if ( ! isset( $opts['show_map'] ) ) {
					return '';
				}
				switch ( (string) $opts['show_map'] ) {
					case '1':
						return 'both';
					case '0':
					case 'embed':
						return 'list';
				}
				return '';
			case 'crumb_query':
				// Crouton's saved "Custom Query" (bmlt_tabs_options['custom_query']). There is no
				// crumb_query option, so this is read directly rather than via get_option_or_crouton().
				return isset( $opts['custom_query'] ) ? (string) $opts['custom_query'] : '';
		}
		return '';
	}

	/**
	 * Like get_option(), but falls back to the equivalent key in bmlt_tabs_options
	 * when the crumb option is empty/missing. Final fallback is $default.
	 */
	public static function get_option_or_crouton( string $crumb_key, string $default = '' ): string {
		$value = get_option( $crumb_key, '' );
		if ( '' !== trim( (string) $value ) ) {
			return (string) $value;
		}
		$fallback = self::crouton_fallback_value( $crumb_key );
		return '' !== $fallback ? $fallback : $default;
	}

	public static function register_crouton_shortcodes(): void {
		foreach ( self::CROUTON_VIEW_MAP as $tag => $view ) {
			if ( shortcode_exists( $tag ) ) {
				continue;
			}
			self::$compat_tags[] = $tag;
			add_shortcode(
				$tag,
				static function ( $atts ) use ( $view ) {
					return self::crouton_compat_shortcode( $atts, $view );
				}
			);
		}
		// Helper shortcodes with no crumb equivalent — register as empty-string stubs
		// so pages don't render the literal "[bmlt_count]" text after crouton is removed.
		// These do NOT trigger widget enqueue, so they're kept out of $compat_tags.
		foreach ( self::CROUTON_NOOP_TAGS as $tag ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, '__return_empty_string' );
			}
		}
		// Count shortcodes — server-side, cached. Also kept out of $compat_tags so they
		// don't enqueue the widget JS when used on a page without [crumb].
		foreach ( self::CROUTON_COUNT_TAGS as $tag => $type ) {
			if ( shortcode_exists( $tag ) ) {
				continue;
			}
			add_shortcode(
				$tag,
				static function ( $atts ) use ( $tag, $type ) {
					return self::count_shortcode( $atts, $tag, $type );
				}
			);
		}
	}

	public static function crouton_compat_shortcode( $atts, string $view ): string {
		$atts       = is_array( $atts ) ? $atts : [];
		$translated = [];

		// View resolution for crouton-compat shortcodes:
		//   1. Explicit show_map="1" on the shortcode → view=both (user wrote it, highest).
		//   2. Admin Default View (or its crouton show_map fallback) when one is saved →
		//      let setup_shortcode resolve from the option by omitting `view` here.
		//   3. Tag-implied default ('list' for *_tabs, 'both' for *_map) — last resort for
		//      migrating users who haven't configured a Default View yet.
		if ( isset( $atts['show_map'] ) && '1' === (string) $atts['show_map'] ) {
			$translated['view'] = 'both';
		} elseif ( '' === self::get_option_or_crouton( 'crumb_view', '' ) ) {
			$translated['view'] = $view;
		}

		if ( isset( $atts['root_server'] ) ) {
			$translated['server'] = $atts['root_server'];
		}
		if ( isset( $atts['service_body'] ) ) {
			$translated['service_body'] = $atts['service_body'];
		} elseif ( isset( $atts['service_body_1'] ) ) {
			$translated['service_body'] = $atts['service_body_1'];
		}
		if ( isset( $atts['formats'] ) ) {
			$translated['format_ids'] = $atts['formats'];
		}
		if ( isset( $atts['report_update_url'] ) ) {
			$translated['update_url'] = self::crouton_update_url_to_template( (string) $atts['report_update_url'] );
		}
		// Crouton's custom_query is a raw BMLT query appended to its search URL; the equivalent
		// in the Crumb widget is data-query, which routes through bmlt-query-client's rawQuery().
		// query_string is accepted too: earlier Crumb releases documented that name.
		if ( isset( $atts['custom_query'] ) ) {
			$translated['query'] = $atts['custom_query'];
		} elseif ( isset( $atts['query_string'] ) ) {
			$translated['query'] = $atts['query_string'];
		}

		// Crouton's has_areas / has_regions toggles surface the originating service body in
		// the listing. Emit the default columns plus service_body so that information stays visible.
		$wants_service_body = (
			( isset( $atts['has_areas'] ) && filter_var( $atts['has_areas'], FILTER_VALIDATE_BOOLEAN ) ) ||
			( isset( $atts['has_regions'] ) && filter_var( $atts['has_regions'], FILTER_VALIDATE_BOOLEAN ) )
		);
		if ( $wants_service_body && ! isset( $translated['columns'] ) ) {
			// Start from the admin's saved columns when there are any, so an explicit
			// selection isn't discarded — just ensure service_body is part of it.
			$saved   = self::sanitize_columns( (string) get_option( 'crumb_columns', '' ) );
			$columns = '' !== $saved ? explode( ',', $saved ) : self::DEFAULT_COLUMNS;
			if ( ! in_array( 'service_body', $columns, true ) ) {
				$columns[] = 'service_body';
			}
			$translated['columns'] = implode( ',', $columns );
		}

		return self::setup_shortcode( $translated );
	}

	public static function compat_tags(): array {
		return self::$compat_tags;
	}

	/**
	 * Translate a crouton-style report_update_url (a bare base URL) into a crumb
	 * update_url template by appending `?meeting_id={meeting_id}` (or
	 * `&meeting_id={meeting_id}` when the URL already has a query string).
	 *
	 * Crouton's templates hardcode `?meeting_id={id}` after the configured URL at
	 * render time, so the stored value never contains a `{token}` placeholder.
	 * Crumb requires at least one `{token}` (validated in the widget's
	 * validUpdateUrl) or the link is dropped — passing the raw crouton value
	 * through would always lose the link. Empty input returns empty (no
	 * migration). If the value already contains any `{token}`, it's returned
	 * unchanged so a deliberately-templated URL isn't double-decorated.
	 */
	public static function crouton_update_url_to_template( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		if ( preg_match( '/\{\w+\}/', $url ) ) {
			return $url;
		}
		$separator = ( false === strpos( $url, '?' ) ) ? '?' : '&';
		return $url . $separator . 'meeting_id={meeting_id}';
	}

	// -------------------------------------------------------------------------
	// Count Shortcodes ([meeting_count], [bmlt_count], [group_count])
	//
	// Server-side counts fetched from BMLT GetSearchResults and cached in a
	// transient. Output matches crouton's <span id='bmlt_tabs_*'>N</span>
	// structure so themes that style those IDs keep working post-migration.
	// -------------------------------------------------------------------------

	public static function count_shortcode( $atts, string $tag, string $type ): string {
		$atts = shortcode_atts(
			[
				'server'       => null,
				'service_body' => null,
				'format_ids'   => null,
			],
			is_array( $atts ) ? $atts : [],
			$tag
		);

		$server       = esc_url_raw( trim( (string) ( $atts['server'] ?? self::get_option_or_crouton( 'crumb_server', 'https://latest.aws.bmlt.app/main_server/' ) ) ) );
		$service_body = trim( (string) ( $atts['service_body'] ?? self::get_option_or_crouton( 'crumb_service_body', '' ) ) );
		$format_ids   = trim( (string) ( $atts['format_ids'] ?? self::get_option_or_crouton( 'crumb_format_ids', '' ) ) );

		if ( '' === $server ) {
			return '';
		}

		$counts = self::fetch_counts( $server, $service_body, $format_ids );
		$value  = isset( $counts[ $type ] ) ? (int) $counts[ $type ] : 0;

		return '<span id="bmlt_tabs_' . esc_attr( $tag ) . '">' . esc_html( (string) $value ) . '</span>';
	}

	/**
	 * Fetch meeting + group counts from BMLT, with transient caching.
	 *
	 * Group definition matches crouton: distinct tuples of
	 * (service_body_bigint, meeting_name, lat+lng for in-person/hybrid OR
	 * virtual_meeting_link + virtual_meeting_additional_info for virtual).
	 *
	 * @return array{meetings:int, groups:int}
	 */
	private static function fetch_counts( string $server, string $service_body, string $format_ids ): array {
		$cache_key = 'crumb_counts_' . md5( $server . '|' . $service_body . '|' . $format_ids );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['meetings'], $cached['groups'] ) ) {
			return $cached;
		}

		$url    = self::build_counts_url( $server, $service_body, $format_ids );
		$result = wp_remote_get(
			$url,
			[
				'timeout'    => self::COUNTS_FETCH_TIMEOUT,
				'user-agent' => 'Crumb/' . CRUMB_VERSION . '; ' . home_url(),
			]
		);

		if ( is_wp_error( $result ) || 200 !== (int) wp_remote_retrieve_response_code( $result ) ) {
			$counts = [
				'meetings' => 0,
				'groups'   => 0,
			];
			set_transient( $cache_key, $counts, self::COUNTS_CACHE_TTL_FAILURE );
			return $counts;
		}

		$meetings = json_decode( wp_remote_retrieve_body( $result ), true );
		if ( ! is_array( $meetings ) ) {
			$meetings = [];
		}

		$counts = [
			'meetings' => count( $meetings ),
			'groups'   => self::count_groups( $meetings ),
		];
		set_transient( $cache_key, $counts, self::COUNTS_CACHE_TTL );
		return $counts;
	}

	private static function build_counts_url( string $server, string $service_body, string $format_ids ): string {
		// BMLT expects repeated `services[]=N` / `formats[]=N` params, which add_query_arg
		// can't produce; build the query string manually.
		$parts = [
			'switcher=GetSearchResults',
			'data_field_key=' . rawurlencode( 'service_body_bigint,meeting_name,venue_type,latitude,longitude,virtual_meeting_link,virtual_meeting_additional_info' ),
		];

		$service_ids = self::csv_to_ints( $service_body );
		foreach ( $service_ids as $id ) {
			$parts[] = 'services%5B%5D=' . $id;
		}
		// Match the widget: recurse into child service bodies whenever any are filtered.
		if ( ! empty( $service_ids ) ) {
			$parts[] = 'recursive=1';
		}

		foreach ( self::csv_to_ints( $format_ids ) as $id ) {
			$parts[] = 'formats%5B%5D=' . $id;
		}

		return rtrim( $server, '/' ) . '/client_interface/json/?' . implode( '&', $parts );
	}

	private static function csv_to_ints( string $csv ): array {
		if ( '' === $csv ) {
			return [];
		}
		$ids = [];
		foreach ( explode( ',', $csv ) as $part ) {
			$n = (int) trim( $part );
			if ( 0 !== $n ) {
				$ids[] = $n;
			}
		}
		return $ids;
	}

	private static function count_groups( array $meetings ): int {
		$seen = [];
		foreach ( $meetings as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$sb   = $m['service_body_bigint'] ?? '';
			$name = $m['meeting_name'] ?? '';
			if ( 2 === (int) ( $m['venue_type'] ?? 0 ) ) {
				$tail = ( $m['virtual_meeting_link'] ?? '' ) . '|' . ( $m['virtual_meeting_additional_info'] ?? '' );
			} else {
				$tail = number_format( (float) ( $m['latitude'] ?? 0 ), 6, '.', '' ) . '|' . number_format( (float) ( $m['longitude'] ?? 0 ), 6, '.', '' );
			}
			$seen[ $sb . '|' . $name . '|' . $tail ] = true;
		}
		return count( $seen );
	}

	// -------------------------------------------------------------------------
	// Shortcode
	// -------------------------------------------------------------------------

	public static function setup_shortcode( array $atts ): string {
		// Use null as sentinel so we can distinguish "not provided" from explicit empty string.
		$atts = shortcode_atts(
			[
				'server'             => null,
				'service_body'       => null,
				'format_ids'         => null,
				'view'               => null,
				'geolocation'        => null,
				'geolocation_on_load' => null,
				'geolocation_radius' => null,
				'update_url'         => null,
				'columns'            => null,
				'show_formats'       => null,
				'inline_formats'     => null,
				'language'           => null,
				'query'              => null,
			],
			$atts,
			'crumb'
		);

		// Store geolocation for merging into CrumbWidgetConfig during wp_footer.
		if ( null !== $atts['geolocation'] ) {
			self::$shortcode_geolocation = filter_var( $atts['geolocation'], FILTER_VALIDATE_BOOLEAN );
		}

		// An empty value means "not set", so a blank attribute keeps the saved setting.
		$geolocation_on_load = self::sanitize_geolocation( (string) $atts['geolocation_on_load'] );
		if ( '' !== $geolocation_on_load ) {
			self::$shortcode_geolocation_on_load = ( '1' === $geolocation_on_load );
		}

		if ( null !== $atts['geolocation_radius'] ) {
			$radius = (int) $atts['geolocation_radius'];
			if ( 0 !== $radius ) {
				self::$shortcode_geolocation_radius = $radius;
			}
		}

		// Language must be one of the codes the widget bundles; otherwise we drop it
		// and let the widget auto-detect from navigator.language.
		if ( null !== $atts['language'] ) {
			$lang = strtolower( trim( (string) $atts['language'] ) );
			if ( in_array( $lang, self::SUPPORTED_LANGUAGES, true ) ) {
				self::$shortcode_language = $lang;
			}
		}

		// Shortcode attribute takes precedence; fall back to saved option only when not provided.
		// Crouton settings (bmlt_tabs_options) are used as a fallback when the crumb option is empty.
		$server = esc_url( trim( $atts['server'] ?? self::get_option_or_crouton( 'crumb_server', 'https://latest.aws.bmlt.app/main_server/' ) ) );

		if ( empty( $server ) ) {
			return '<p style="color:red"><strong>Crumb:</strong> a <code>server</code> URL is required.</p>';
		}

		// null  → not in shortcode, use saved option.
		// ''    → explicitly set to empty in shortcode, omit data-service-body (show all meetings).
		$service_body = $atts['service_body'] ?? self::get_option_or_crouton( 'crumb_service_body', '' );

		// null → not in shortcode, use saved option. '' → omit (no format lock).
		$format_ids = $atts['format_ids'] ?? self::get_option_or_crouton( 'crumb_format_ids', '' );

		// Resolve view: shortcode attr → saved option → omit (widget uses its own default).
		$view_raw     = $atts['view'] ?? self::get_option_or_crouton( 'crumb_view', '' );
		$allowed_views = [ 'list', 'map', 'both' ];
		$view          = in_array( $view_raw, $allowed_views, true ) ? $view_raw : '';

		$div = '<div id="crumb-widget" data-server="' . $server . '"';

		if ( ! empty( $service_body ) ) {
			$div .= ' data-service-body="' . esc_attr( trim( $service_body ) ) . '"';
		}

		if ( ! empty( $format_ids ) ) {
			$div .= ' data-format-ids="' . esc_attr( trim( $format_ids ) ) . '"';
		}

		if ( ! empty( $view ) ) {
			$div .= ' data-view="' . esc_attr( $view ) . '"';
		}

		$base_path = get_option( 'crumb_base_path', '' );
		if ( '' !== $base_path ) {
			$div .= ' data-path="/' . esc_attr( trim( $base_path, '/' ) ) . '"';
		}

		// null → not in shortcode, use saved option. '' → omit (no update link).
		$update_url = $atts['update_url'] ?? self::get_option_or_crouton( 'crumb_update_url', '' );
		if ( '' !== $update_url ) {
			$div .= ' data-update-url="' . esc_attr( trim( $update_url ) ) . '"';
		}

		// Comma-separated list of columns; widget validates the values.
		// null → not in shortcode, use saved option. '' → omit (widget default columns).
		$columns = $atts['columns'] ?? get_option( 'crumb_columns', '' );
		if ( '' !== trim( (string) $columns ) ) {
			$div .= ' data-columns="' . esc_attr( trim( (string) $columns ) ) . '"';
		}

		// Show a comma-separated list of format codes (e.g. C, O, BT) beneath each meeting name.
		// null → not in shortcode, use saved option. '' → omit (widget default: hidden).
		$show_formats_raw = $atts['show_formats'] ?? get_option( 'crumb_show_formats', '' );
		if ( null !== $show_formats_raw && '' !== trim( (string) $show_formats_raw ) ) {
			$div .= ' data-show-formats="' . ( filter_var( $show_formats_raw, FILTER_VALIDATE_BOOLEAN ) ? '1' : '0' ) . '"';
		}

		// Comma-separated format key strings (e.g. M,W) highlighted inline next to each meeting name.
		// null → not in shortcode, use saved option. '' → omit (no highlights).
		$inline_formats = $atts['inline_formats'] ?? get_option( 'crumb_inline_formats', '' );
		if ( ! empty( $inline_formats ) ) {
			$div .= ' data-inline-formats="' . esc_attr( trim( (string) $inline_formats ) ) . '"';
		}

		// Raw BMLT query string. When set, the widget routes through rawQuery() and disables
		// geolocation, so service_body / format_ids are ignored by the widget — the embedder's
		// query string is authoritative. No crumb admin setting; when the shortcode doesn't
		// set it, crouton's saved custom_query is the fallback. '' in the shortcode → omit.
		// Crouton appended custom_query to its own URL, so its values usually start with '&';
		// strip a leading '&' / '?' so the widget gets a clean query string.
		$query = ltrim( trim( (string) ( $atts['query'] ?? self::crouton_fallback_value( 'crumb_query' ) ) ), '?&' );
		if ( '' !== $query ) {
			$div .= ' data-query="' . esc_attr( $query ) . '"';
		}

		$div .= '></div>';

		$template = get_option( 'crumb_css_template', '' );

		if ( 'full_width' === $template ) {
			return '<div class="crumb-full-width">' . $div . '</div>';
		}

		if ( 'full_width_force' === $template ) {
			return '<div class="crumb-full-width-force">' . $div . '</div>';
		}

		return $div;
	}

	// -------------------------------------------------------------------------
	// Assets
	// -------------------------------------------------------------------------

	public static function assets(): void {
		global $post;
		if ( ! $post ) {
			return;
		}

		// Check for [crumb] plus any crouton-named tags this plugin actually registered.
		// (Tags claimed by an active crouton plugin won't be in self::$compat_tags.)
		$tags  = array_merge( [ 'crumb' ], self::$compat_tags );
		$found = false;
		foreach ( $tags as $tag ) {
			if ( has_shortcode( $post->post_content, $tag ) ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return;
		}

		wp_enqueue_script(
			'crumb',
			self::DEFAULT_CDN_URL,
			[],
			CRUMB_VERSION,
			[
				'strategy'  => 'defer',
				'in_footer' => true,
			]
		);

		wp_register_style( 'crumb-style', false, [], CRUMB_VERSION );
		wp_enqueue_style( 'crumb-style' );
		wp_add_inline_style( 'crumb-style', wp_strip_all_tags( self::build_css() ) );
	}

	private static function build_css(): string {
		$template = get_option( 'crumb_css_template', '' );

		if ( 'full_width' === $template ) {
			return '.crumb-full-width { width: 100%; }';
		}

		if ( 'full_width_force' === $template ) {
			return '.crumb-full-width-force { width: 100vw !important; position: relative !important; left: 50% !important; margin-left: -50vw !important; box-sizing: border-box !important; max-width: none !important; }';
		}

		return '';
	}

	/**
	 * Output CrumbWidgetConfig via wp_localize_script.
	 *
	 * Hooked to wp_footer (priority 1) so it runs after shortcode processing
	 * but before the deferred script prints.
	 */
	public static function localize_config(): void {
		if ( ! wp_script_is( 'crumb', 'enqueued' ) ) {
			return;
		}

		// Build config: stored option → filter → shortcode geolocation override.
		$config = self::get_config();

		/**
		 * Filter the CrumbWidgetConfig passed to the widget.
		 *
		 * Add this to your theme's functions.php to configure the widget:
		 *
		 *   add_filter( 'crumb_config', function( $config ) {
		 *       return array_merge( $config, [
		 *           'language'          => 'es',
		 *           'geolocation'       => true,
		 *           'geolocationRadius' => -50,
		 *           'height'            => 800,
		 *           'columns'           => [ 'time', 'name', 'location', 'address', 'service_body' ],
		 *       ] );
		 *   } );
		 *
		 * See https://crumb.bmlt.app/ for all available options.
		 *
		 * @param array $config Configuration array passed to CrumbWidgetConfig.
		 */
		$config = (array) apply_filters( 'crumb_config', $config );

		if ( null !== self::$shortcode_geolocation ) {
			$config['geolocation'] = self::$shortcode_geolocation;
		}

		if ( null !== self::$shortcode_geolocation_on_load ) {
			$config['geolocationOnLoad'] = self::$shortcode_geolocation_on_load;
		}

		if ( null !== self::$shortcode_geolocation_radius ) {
			$config['geolocationRadius'] = self::$shortcode_geolocation_radius;
		}

		// Shortcode language overrides; otherwise fall back to the saved option.
		// Empty string in either path means "let the widget auto-detect".
		if ( null !== self::$shortcode_language ) {
			$config['language'] = self::$shortcode_language;
		} elseif ( ! isset( $config['language'] ) ) {
			$saved_language = get_option( 'crumb_language', '' );
			if ( '' !== $saved_language && in_array( $saved_language, self::SUPPORTED_LANGUAGES, true ) ) {
				$config['language'] = $saved_language;
			}
		}

		if ( ! empty( $config ) ) {
			wp_add_inline_script( 'crumb', 'var CrumbWidgetConfig = ' . wp_json_encode( $config ) . ';', 'before' );
		}
	}

	private static function get_config(): array {
		$config_json = get_option( 'crumb_widget_config', '' );

		if ( ! empty( $config_json ) ) {
			$decoded = json_decode( $config_json, true );
			$config  = ( json_last_error() === JSON_ERROR_NONE ) ? $decoded : [];
		} else {
			$config = [];
		}

		// Dedicated geolocation radius field — JSON config takes precedence if already set.
		$radius_opt = get_option( 'crumb_geolocation_radius', '' );
		if ( '' !== $radius_opt && ! isset( $config['geolocationRadius'] ) ) {
			$config['geolocationRadius'] = (int) $radius_opt;
		}

		// Dedicated geolocation field — JSON config takes precedence if already set.
		$geolocation_opt = get_option( 'crumb_geolocation', '' );
		if ( '' !== $geolocation_opt && ! isset( $config['geolocation'] ) ) {
			$config['geolocation'] = ( '1' === $geolocation_opt );
		}

		// Dedicated location-on-load field — JSON config takes precedence if already set.
		$geolocation_on_load_opt = get_option( 'crumb_geolocation_on_load', '' );
		if ( '' !== $geolocation_on_load_opt && ! isset( $config['geolocationOnLoad'] ) ) {
			$config['geolocationOnLoad'] = ( '1' === $geolocation_on_load_opt );
		}

		// Dedicated hide header field — JSON config takes precedence if already set.
		$hide_header_opt = get_option( 'crumb_hide_header', '' );
		if ( '' !== $hide_header_opt && ! isset( $config['hideHeader'] ) ) {
			$config['hideHeader'] = ( '1' === $hide_header_opt );
		}

		return $config;
	}

	public static function sanitize_base_path( string $input ): string {
		$old_value = get_option( 'crumb_base_path', '' );
		$new_value = sanitize_text_field( trim( $input, '/' ) );

		if ( $old_value !== $new_value ) {
			update_option( 'crumb_rewrite_version', '' );
		}

		return $new_value;
	}

	public static function sanitize_geolocation_radius( string $input ): string {
		$trimmed = trim( $input );
		if ( '' === $trimmed ) {
			return '';
		}
		$val = (int) $trimmed;
		return ( 0 !== $val ) ? (string) $val : '';
	}

	public static function sanitize_geolocation( string $input ): string {
		$trimmed = trim( $input );
		if ( '' === $trimmed ) {
			return '';
		}
		return filter_var( $trimmed, FILTER_VALIDATE_BOOLEAN ) ? '1' : '0';
	}

	public static function sanitize_hide_header( string $input ): string {
		$trimmed = trim( $input );
		if ( '' === $trimmed ) {
			return '';
		}
		return filter_var( $trimmed, FILTER_VALIDATE_BOOLEAN ) ? '1' : '0';
	}

	public static function sanitize_show_formats( string $input ): string {
		$trimmed = trim( $input );
		if ( '' === $trimmed ) {
			return '';
		}
		return filter_var( $trimmed, FILTER_VALIDATE_BOOLEAN ) ? '1' : '0';
	}

	/**
	 * Normalize a column selection to a comma-separated string.
	 *
	 * Accepts the checkbox array posted by the settings form or a comma-separated
	 * string. Unknown names are dropped and duplicates collapsed; the submitted
	 * order is preserved because it drives the column order in the widget.
	 *
	 * @param array|string $input Raw submitted value.
	 */
	public static function sanitize_columns( $input ): string {
		$parts = is_array( $input ) ? $input : explode( ',', (string) $input );

		$columns = [];
		foreach ( $parts as $part ) {
			$part = strtolower( trim( (string) $part ) );
			if ( in_array( $part, self::AVAILABLE_COLUMNS, true ) && ! in_array( $part, $columns, true ) ) {
				$columns[] = $part;
			}
		}

		return implode( ',', $columns );
	}

	public static function sanitize_language( string $input ): string {
		$lang = strtolower( trim( $input ) );
		return in_array( $lang, self::SUPPORTED_LANGUAGES, true ) ? $lang : '';
	}

	public static function sanitize_config( string $input ): string {
		$input = trim( $input );

		if ( '' === $input ) {
			return '';
		}

		$decoded = json_decode( $input, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			add_settings_error(
				'crumb_widget_config',
				'invalid_json',
				'Widget Configuration must be valid JSON. Your previous value has been preserved.',
				'error'
			);
			return get_option( 'crumb_widget_config', '' );
		}

		return wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	// -------------------------------------------------------------------------
	// Admin
	// -------------------------------------------------------------------------

	public static function settings_link( array $links ): array {
		$settings_url = admin_url( 'options-general.php?page=crumb' );
		$links[]      = "<a href='{$settings_url}'>Settings</a>";
		return $links;
	}

	public static function plugin_row_meta( array $links, string $file ): array {
		if ( plugin_basename( __FILE__ ) === $file ) {
			$links[] = '<a href="' . esc_url( self::DONATE_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Donate', 'crumb' ) . '</a>';
		}
		return $links;
	}

	public static function admin_menu(): void {
		add_options_page(
			'Crumb Settings',
			'Crumb',
			'manage_options',
			'crumb',
			[ static::class, 'settings_page' ]
		);
	}

	public static function register_settings(): void {
		$group = 'crumb-group';

		register_setting( $group, 'crumb_server', 'esc_url_raw' );
		register_setting( $group, 'crumb_service_body', 'sanitize_text_field' );
		register_setting( $group, 'crumb_format_ids', 'sanitize_text_field' );
		register_setting( $group, 'crumb_css_template', 'sanitize_text_field' );
		register_setting( $group, 'crumb_view', 'sanitize_text_field' );
		register_setting( $group, 'crumb_update_url', 'sanitize_text_field' );
		register_setting( $group, 'crumb_inline_formats', 'sanitize_text_field' );
		register_setting(
			$group,
			'crumb_show_formats',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_show_formats' ],
			]
		);
		register_setting(
			$group,
			'crumb_columns',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_columns' ],
			]
		);
		register_setting(
			$group,
			'crumb_language',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_language' ],
			]
		);
		register_setting(
			$group,
			'crumb_geolocation',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_geolocation' ],
			]
		);
		register_setting(
			$group,
			'crumb_geolocation_on_load',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_geolocation' ],
			]
		);
		register_setting(
			$group,
			'crumb_geolocation_radius',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_geolocation_radius' ],
			]
		);
		register_setting(
			$group,
			'crumb_hide_header',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_hide_header' ],
			]
		);
		register_setting(
			$group,
			'crumb_base_path',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_base_path' ],
			]
		);
		register_setting(
			$group,
			'crumb_widget_config',
			[
				'type'              => 'string',
				'sanitize_callback' => [ static::class, 'sanitize_config' ],
			]
		);
	}

	public static function settings_page(): void {
		$example_config = wp_json_encode(
			[
				'language'          => 'en',
				'geolocation'       => true,
				'geolocationOnLoad' => true,
				'geolocationRadius' => -50,
				'addressFormat'     => '{street}, {city}, {province}, {postal_code}',
				'height'            => 800,
				'darkMode'          => 'auto',
				'nowOffset'         => 10,
				'hideHeader'        => false,
				'updateUrl'         => 'https://example.org/meeting-update-form/?meeting_id={meeting_id}',
				'columns'           => [ 'time', 'name', 'location', 'address' ],
				'showFormats'       => false,
				'inlineFormats'     => [ 'M', 'W' ],
				'map'               => [
					'tiles'   => [
						'url'         => '...',
						'attribution' => '...',
					],
					'markers' => [
						'location' => [
							'html'   => '...',
							'width'  => 23,
							'height' => 33,
						],
					],
				],
			],
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		?>
		<div class="wrap">
			<h1>Crumb Settings</h1>
			<div class="card">
				<h2><?php esc_html_e( 'Support the BMLT Project', 'crumb' ); ?></h2>
				<p><?php esc_html_e( 'Crumb is built and maintained by volunteers. Your donations help cover hosting, content delivery, and the other services that keep BMLT tools free for everyone who uses them.', 'crumb' ); ?></p>
				<p>
					<a href="<?php echo esc_url( self::DONATE_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'Donate', 'crumb' ); ?></a>
				</p>
			</div>

			<?php settings_errors(); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'crumb-group' ); ?>

				<table class="form-table">
					<tr>
						<th scope="row"><label for="crumb_server">BMLT Server URL</label></th>
						<td>
							<input type="url" id="crumb_server" name="crumb_server"
								   value="<?php echo esc_attr( self::get_option_or_crouton( 'crumb_server', 'https://latest.aws.bmlt.app/main_server/' ) ); ?>"
								   class="regular-text" placeholder="https://your-server/main_server" />
							<p class="description">Required. The full URL to your BMLT Server.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_service_body">Service Body IDs</label></th>
						<td>
							<input type="text" id="crumb_service_body" name="crumb_service_body"
								   value="<?php echo esc_attr( self::get_option_or_crouton( 'crumb_service_body', '' ) ); ?>"
								   class="regular-text" placeholder="42 or 42,57,103" />
							<p class="description">Optional. Single ID or comma-separated list. Leave empty to show all meetings. Child service bodies are always included.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_format_ids">Format IDs</label></th>
						<td>
							<input type="text" id="crumb_format_ids" name="crumb_format_ids"
								   value="<?php echo esc_attr( self::get_option_or_crouton( 'crumb_format_ids', '' ) ); ?>"
								   class="regular-text" placeholder="17 or 17,54,78" />
							<p class="description">Optional. Single ID or comma-separated list of BMLT format IDs to lock the widget to. Leave empty to show all formats. Can be overridden per-page via the shortcode <code>format_ids</code> attribute.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_show_formats"><?php esc_html_e( 'Show Formats', 'crumb' ); ?></label></th>
						<td>
							<?php $current_show_formats = get_option( 'crumb_show_formats', '' ); ?>
							<select id="crumb_show_formats" name="crumb_show_formats">
								<option value="" <?php selected( $current_show_formats, '' ); ?>><?php esc_html_e( '— Widget Default (hidden) —', 'crumb' ); ?></option>
								<option value="0" <?php selected( $current_show_formats, '0' ); ?>><?php esc_html_e( 'Hidden', 'crumb' ); ?></option>
								<option value="1" <?php selected( $current_show_formats, '1' ); ?>><?php esc_html_e( 'Shown', 'crumb' ); ?></option>
							</select>
							<p class="description">Optional. Shows a comma-separated list of format codes (e.g. <code>C, O, BT</code>) beneath each meeting name in the list/cards view. Can be overridden per-page via the shortcode <code>show_formats</code> attribute.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_inline_formats"><?php esc_html_e( 'Inline Formats', 'crumb' ); ?></label></th>
						<td>
							<input type="text" id="crumb_inline_formats" name="crumb_inline_formats"
								   value="<?php echo esc_attr( get_option( 'crumb_inline_formats', '' ) ); ?>"
								   class="regular-text" placeholder="M,W" />
							<p class="description">Optional. Comma-separated BMLT format key strings (e.g. <code>M,W</code>) to highlight inline next to each meeting name, rendered as their localized names (e.g. "Men", "Women"). Keys vary by server and only show where used. Can be overridden per-page via the shortcode <code>inline_formats</code> attribute.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'List Columns', 'crumb' ); ?></th>
						<td>
							<?php
							$current_columns = self::sanitize_columns( (string) get_option( 'crumb_columns', '' ) );
							$selected_columns = '' !== $current_columns ? explode( ',', $current_columns ) : [];
							$column_labels    = [
								'time'         => __( 'Time', 'crumb' ),
								'distance'     => __( 'Distance', 'crumb' ),
								'name'         => __( 'Name', 'crumb' ),
								'location'     => __( 'Location', 'crumb' ),
								'address'      => __( 'Address', 'crumb' ),
								'service_body' => __( 'Service Body', 'crumb' ),
								'formats'      => __( 'Formats', 'crumb' ),
							];
							$column_notes = [
								'distance'     => __( 'only renders when geolocation is active', 'crumb' ),
								'location'     => __( 'venue / building name', 'crumb' ),
								'address'      => __( 'street address with in-person / online badges', 'crumb' ),
								'formats'      => __( 'one chip per format, using its localized name', 'crumb' ),
								'service_body' => __( 'hidden by default', 'crumb' ),
							];
							?>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'List Columns', 'crumb' ); ?></legend>
								<?php // Submitted even when every box is unchecked, so clearing the selection saves. ?>
								<input type="hidden" name="crumb_columns[]" value="" />
								<?php foreach ( self::AVAILABLE_COLUMNS as $column ) : ?>
									<label for="crumb_columns_<?php echo esc_attr( $column ); ?>" style="display:block;margin-bottom:4px;">
										<input type="checkbox" id="crumb_columns_<?php echo esc_attr( $column ); ?>"
											   name="crumb_columns[]" value="<?php echo esc_attr( $column ); ?>"
											   <?php checked( in_array( $column, $selected_columns, true ) ); ?> />
										<?php echo esc_html( $column_labels[ $column ] ); ?>
										<code><?php echo esc_html( $column ); ?></code>
										<?php if ( isset( $column_notes[ $column ] ) ) : ?>
											<span class="description">— <?php echo esc_html( $column_notes[ $column ] ); ?></span>
										<?php endif; ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description">
								<?php
								printf(
									/* translators: %s: comma-separated list of the widget's default columns */
									esc_html__( 'Optional. Columns shown in list view. Leave all unchecked to use the widget default (%s).', 'crumb' ),
									'<code>' . esc_html( implode( ', ', self::DEFAULT_COLUMNS ) ) . '</code>'
								);
								?>
								<?php esc_html_e( 'Can be overridden per-page via the shortcode columns attribute, which also lets you set a custom column order.', 'crumb' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_css_template">CSS Template</label></th>
						<td>
							<select id="crumb_css_template" name="crumb_css_template">
								<option value="" <?php selected( get_option( 'crumb_css_template', '' ), '' ); ?>><?php esc_html_e( '— None —', 'crumb' ); ?></option>
								<option value="full_width" <?php selected( get_option( 'crumb_css_template', '' ), 'full_width' ); ?>>Full Width</option>
								<option value="full_width_force" <?php selected( get_option( 'crumb_css_template', '' ), 'full_width_force' ); ?>>Full Width (Force Viewport)</option>
							</select>
							<p class="description">Full Width fits the content area. Full Width (Force Viewport) breaks out to span the full browser width.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_base_path">Base Path for Pretty URLs</label></th>
						<td>
							<input type="text" id="crumb_base_path" name="crumb_base_path"
								   value="<?php echo esc_attr( get_option( 'crumb_base_path', '' ) ); ?>"
								   class="regular-text" placeholder="meetings" />
							<p class="description">
								Optional. The page slug where the widget lives (e.g. <code>meetings</code>).
								Enables clean URLs like <code>/meetings/monday-night-meeting-42</code> instead of hash-based routing.
								Leave empty to use default hash-based routing (<code>#/monday-night-meeting-42</code>).
							</p>
							<p class="description">
								After changing this value, go to <strong>Settings &rarr; Permalinks</strong> and click <strong>Save Changes</strong> to update rewrite rules.
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_view">Default View</label></th>
						<td>
							<?php $current_view = self::get_option_or_crouton( 'crumb_view', '' ); ?>
							<select id="crumb_view" name="crumb_view">
								<option value="" <?php selected( $current_view, '' ); ?>><?php esc_html_e( '— Widget Default (list) —', 'crumb' ); ?></option>
								<option value="list" <?php selected( $current_view, 'list' ); ?>>List</option>
								<option value="map" <?php selected( $current_view, 'map' ); ?>>Map</option>
								<option value="both" <?php selected( $current_view, 'both' ); ?>>Both (map above list)</option>
							</select>
							<p class="description">Optional. Sets the default view when the widget loads. Can be overridden at runtime via the <code>?view=</code> query parameter, or per-page via the shortcode <code>view</code> attribute.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_hide_header"><?php esc_html_e( 'Header', 'crumb' ); ?></label></th>
						<td>
							<?php $current_hide_header = get_option( 'crumb_hide_header', '' ); ?>
							<select id="crumb_hide_header" name="crumb_hide_header">
								<option value="" <?php selected( $current_hide_header, '' ); ?>><?php esc_html_e( '— Widget Default (visible) —', 'crumb' ); ?></option>
								<option value="0" <?php selected( $current_hide_header, '0' ); ?>><?php esc_html_e( 'Visible', 'crumb' ); ?></option>
								<option value="1" <?php selected( $current_hide_header, '1' ); ?>><?php esc_html_e( 'Hidden', 'crumb' ); ?></option>
							</select>
							<p class="description">
								<?php esc_html_e( 'Optional. Hides the widget\'s header bar (title, meeting/group counts, and search/filter controls).', 'crumb' ); ?>
								<?php
								printf(
									/* translators: %s: hideHeader code reference */
									esc_html__( 'Overridden by a %s key in Widget Configuration below.', 'crumb' ),
									'<code>hideHeader</code>'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_language">Language</label></th>
						<td>
							<?php
							$current_language = get_option( 'crumb_language', '' );
							$language_names   = [
								'en' => 'English',
								'es' => 'Español',
								'fr' => 'Français',
								'de' => 'Deutsch',
								'pt' => 'Português',
								'it' => 'Italiano',
								'sv' => 'Svenska',
								'da' => 'Dansk',
								'el' => 'Ελληνικά',
								'fa' => 'فارسی',
								'pl' => 'Polski',
								'ru' => 'Русский',
								'ja' => '日本語',
								'fi' => 'Suomi',
							];
							?>
							<select id="crumb_language" name="crumb_language">
								<option value="" <?php selected( $current_language, '' ); ?>><?php esc_html_e( '— Auto-detect from browser —', 'crumb' ); ?></option>
								<?php foreach ( self::SUPPORTED_LANGUAGES as $code ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $current_language, $code ); ?>>
										<?php echo esc_html( $language_names[ $code ] ?? $code ); ?> (<?php echo esc_html( $code ); ?>)
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description">Optional. Forces the widget UI language. Default behavior is to detect from the visitor's browser (<code>navigator.language</code>). Can be overridden per-page via the shortcode <code>language</code> attribute.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_geolocation">Geolocation</label></th>
						<td>
							<?php $current_geolocation = get_option( 'crumb_geolocation', '' ); ?>
							<select id="crumb_geolocation" name="crumb_geolocation">
								<option value="" <?php selected( $current_geolocation, '' ); ?>><?php esc_html_e( '— Widget Default —', 'crumb' ); ?></option>
								<option value="1" <?php selected( $current_geolocation, '1' ); ?>><?php esc_html_e( 'On', 'crumb' ); ?></option>
								<option value="0" <?php selected( $current_geolocation, '0' ); ?>><?php esc_html_e( 'Off', 'crumb' ); ?></option>
							</select>
							<p class="description">
								Optional. Enable or disable location-based search (the <strong>Near Me</strong> button and typed-location search).
								Widget defaults to <strong>off</strong> for most servers, and <strong>on</strong> when <code>data-server</code> points at the unconstrained aggregator with no service body set.
								Can be overridden per-page via the shortcode <code>geolocation</code> attribute.
								Overridden by a <code>geolocation</code> key in Widget Configuration below.
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_geolocation_on_load">Ask for Location on Page Load</label></th>
						<td>
							<?php $current_geolocation_on_load = get_option( 'crumb_geolocation_on_load', '' ); ?>
							<select id="crumb_geolocation_on_load" name="crumb_geolocation_on_load">
								<option value="" <?php selected( $current_geolocation_on_load, '' ); ?>><?php esc_html_e( '— Widget Default —', 'crumb' ); ?></option>
								<option value="1" <?php selected( $current_geolocation_on_load, '1' ); ?>><?php esc_html_e( 'Yes', 'crumb' ); ?></option>
								<option value="0" <?php selected( $current_geolocation_on_load, '0' ); ?>><?php esc_html_e( 'No', 'crumb' ); ?></option>
							</select>
							<p class="description">
								Optional. Only applies when geolocation is on. Widget default is <strong>yes</strong>: the browser asks for the visitor's location as soon as the page loads.
								Choose <strong>No</strong> to show the full meeting list first and ask only when the visitor uses <strong>Near Me</strong>.
								Ignored on the aggregator with no service body set.
								Can be overridden per-page via the shortcode <code>geolocation_on_load</code> attribute.
								Overridden by a <code>geolocationOnLoad</code> key in Widget Configuration below.
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_geolocation_radius">Geolocation Radius</label></th>
						<td>
							<input type="number" id="crumb_geolocation_radius" name="crumb_geolocation_radius"
								   value="<?php echo esc_attr( get_option( 'crumb_geolocation_radius', '' ) ); ?>"
								   class="small-text" placeholder="-50" />
							<p class="description">
								Optional. Controls the search radius when geolocation is enabled.
								A <strong>positive</strong> value sets a fixed radius in miles (or km, per server settings).
								A <strong>negative</strong> value uses BMLT auto-radius mode — the server expands the search until it finds roughly that many meetings (e.g. <code>-50</code> finds ~50 nearby meetings).
								Leave empty to use the widget default.
								Can be overridden per-page via the shortcode <code>geolocation_radius</code> attribute.
								Overridden by a <code>geolocationRadius</code> key in Widget Configuration below.
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="crumb_update_url">Update Meeting URL</label></th>
						<td>
							<input type="text" id="crumb_update_url" name="crumb_update_url"
								   value="<?php echo esc_attr( self::get_option_or_crouton( 'crumb_update_url', '' ) ); ?>"
								   class="large-text" placeholder="https://example.org/meeting-update-form/?meeting_id={meeting_id}" />
							<p class="description">
								Optional. URL template for the <strong>Update Meeting Info</strong> link shown at the bottom of the meeting detail panel.
								Supported tokens (URL-encoded on substitution): <code>{meeting_id}</code>, <code>{meeting_name}</code>, <code>{server_url}</code>, <code>{return_url}</code>.
								Works with <a href="https://github.com/bmlt-enabled/bmlt-workflow" target="_blank">bmlt-workflow</a>, any hosted form, or a <code>mailto:</code> URL. Leave empty to hide the link.
								Can be overridden per-page via the shortcode <code>update_url</code> attribute.
							</p>
						</td>
					</tr>
				</table>

				<h2>Advanced Configuration</h2>
				<p><a href="https://crumb.bmlt.app/" target="_blank"><?php esc_html_e( 'See documentation for all available options.', 'crumb' ); ?></a></p>

				<table class="form-table">
					<tr>
						<th scope="row"><label for="crumb_widget_config">Widget Configuration</label></th>
						<td>
							<?php $widget_config = get_option( 'crumb_widget_config', '' ); ?>
							<textarea id="crumb_widget_config" name="crumb_widget_config"
									  rows="15" cols="80"
									  style="font-family: monospace; font-size: 12px;"><?php echo esc_textarea( $widget_config ); ?></textarea>
							<p class="description">
								Optional. CrumbWidgetConfig in JSON format. Leave empty to use defaults.
							</p>
							<details>
								<summary><strong>Available Options</strong></summary>
								<pre style="background:#f6f7f7;padding:12px;overflow:auto;margin-top:10px;font-size:11px;"><?php echo esc_html( $example_config ); ?></pre>
							</details>
							<p class="description" style="margin-top:8px;">
								<?php esc_html_e( 'You can also use the crumb_config filter in your theme\'s functions.php for programmatic configuration.', 'crumb' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<h2>Shortcode Usage</h2>
				<p><?php esc_html_e( 'Place this shortcode on any page or post:', 'crumb' ); ?></p>
				<code>[crumb]</code>
				<p><?php esc_html_e( 'Override settings per page:', 'crumb' ); ?></p>
				<code>[crumb server="https://your-server/main_server" service_body="42" format_ids="17,54" view="map" columns="time,name,location,address" show_formats="true" inline_formats="M,W" geolocation="true" geolocation_on_load="false" geolocation_radius="-50" language="es"]</code>
				<p><?php esc_html_e( 'Raw BMLT query (replaces the default load, disables geolocation). Encode brackets as %5B / %5D — WordPress shortcodes can\'t contain literal brackets:', 'crumb' ); ?></p>
				<code>[crumb query="meeting_key=location_nation&amp;meeting_key_value%5B%5D=USA"]</code>
				<p><?php esc_html_e( 'Inline counts (server-rendered, cached for one hour). Use anywhere — no widget needed on the page:', 'crumb' ); ?></p>
				<code>[meeting_count] [group_count]</code>
				<p class="description"><?php esc_html_e( 'Uses the BMLT Server URL, Service Body IDs, and Format IDs above by default. Override per-instance with server, service_body, or format_ids attributes.', 'crumb' ); ?></p>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

register_activation_hook( __FILE__, [ 'Crumb', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Crumb', 'deactivate' ] );
Crumb::get_instance();
