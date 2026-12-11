<?php
/**
 * Integration tests for the Crumb plugin.
 */

class Test_Crumb extends WP_UnitTestCase {

	public function setUp(): void {
		parent::setUp();
		// Reset wp_scripts global so inline script data doesn't leak between tests.
		$GLOBALS['wp_scripts'] = new WP_Scripts();
		// Reset private statics on Crumb.
		$ref = new ReflectionClass( Crumb::class );
		foreach ( [ 'shortcode_geolocation', 'shortcode_geolocation_on_load', 'shortcode_geolocation_radius', 'shortcode_language', 'crouton_options' ] as $prop ) {
			$p = $ref->getProperty( $prop );
			$p->setAccessible( true );
			$p->setValue( null, null );
		}
	}

	/**
	 * The singleton should always return the same instance.
	 */
	public function test_singleton_returns_same_instance() {
		$a = Crumb::get_instance();
		$b = Crumb::get_instance();
		$this->assertSame( $a, $b );
	}

	/**
	 * The [crumb] shortcode should be registered.
	 */
	public function test_shortcode_is_registered() {
		$this->assertTrue( shortcode_exists( 'crumb' ) );
	}

	// -------------------------------------------------------------------------
	// Shortcode output
	// -------------------------------------------------------------------------

	public function test_shortcode_default_output() {
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'id="crumb-widget"', $html );
		$this->assertStringContainsString( 'data-server="https://latest.aws.bmlt.app/main_server/"', $html );
		// No saved service body and no default → attribute omitted (widget shows all).
		$this->assertStringNotContainsString( 'data-service-body', $html );
	}

	public function test_shortcode_server_attribute_overrides_option() {
		$html = do_shortcode( '[crumb server="https://example.com/main_server/"]' );
		$this->assertStringContainsString( 'data-server="https://example.com/main_server/"', $html );
	}

	public function test_shortcode_service_body_attribute_overrides_option() {
		$html = do_shortcode( '[crumb service_body="99"]' );
		$this->assertStringContainsString( 'data-service-body="99"', $html );
	}

	public function test_shortcode_empty_service_body_omits_attribute() {
		$html = do_shortcode( '[crumb service_body=""]' );
		$this->assertStringNotContainsString( 'data-service-body', $html );
	}

	public function test_shortcode_view_list() {
		$html = do_shortcode( '[crumb view="list"]' );
		$this->assertStringContainsString( 'data-view="list"', $html );
	}

	public function test_shortcode_view_map() {
		$html = do_shortcode( '[crumb view="map"]' );
		$this->assertStringContainsString( 'data-view="map"', $html );
	}

	public function test_shortcode_view_both() {
		$html = do_shortcode( '[crumb view="both"]' );
		$this->assertStringContainsString( 'data-view="both"', $html );
	}

	public function test_shortcode_format_ids_attribute_adds_data_attribute() {
		$html = do_shortcode( '[crumb format_ids="17"]' );
		$this->assertStringContainsString( 'data-format-ids="17"', $html );
	}

	public function test_shortcode_format_ids_comma_separated() {
		$html = do_shortcode( '[crumb format_ids="17,54,78"]' );
		$this->assertStringContainsString( 'data-format-ids="17,54,78"', $html );
	}

	public function test_shortcode_empty_format_ids_omits_attribute() {
		$html = do_shortcode( '[crumb format_ids=""]' );
		$this->assertStringNotContainsString( 'data-format-ids', $html );
	}

	public function test_shortcode_format_ids_overrides_saved_option() {
		update_option( 'crumb_format_ids', '99' );
		$html = do_shortcode( '[crumb format_ids="17"]' );
		$this->assertStringContainsString( 'data-format-ids="17"', $html );
		$this->assertStringNotContainsString( 'data-format-ids="99"', $html );
		delete_option( 'crumb_format_ids' );
	}

	public function test_shortcode_uses_saved_format_ids_option() {
		update_option( 'crumb_format_ids', '42,57' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-format-ids="42,57"', $html );
		delete_option( 'crumb_format_ids' );
	}

	public function test_shortcode_no_format_ids_option_omits_attribute() {
		delete_option( 'crumb_format_ids' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-format-ids', $html );
	}

	public function test_shortcode_columns_attribute_emits_data_columns() {
		$html = do_shortcode( '[crumb columns="time,name,location,address,service_body"]' );
		$this->assertStringContainsString( 'data-columns="time,name,location,address,service_body"', $html );
	}

	public function test_shortcode_columns_trimmed() {
		$html = do_shortcode( '[crumb columns="  time,name  "]' );
		$this->assertStringContainsString( 'data-columns="time,name"', $html );
	}

	public function test_shortcode_empty_columns_omits_attribute() {
		$html = do_shortcode( '[crumb columns=""]' );
		$this->assertStringNotContainsString( 'data-columns', $html );
	}

	public function test_shortcode_no_columns_attribute_omits_data_attribute() {
		delete_option( 'crumb_columns' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-columns', $html );
	}

	public function test_columns_option_emits_data_columns() {
		update_option( 'crumb_columns', 'time,name,address,formats' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-columns="time,name,address,formats"', $html );
	}

	public function test_shortcode_columns_attribute_overrides_option() {
		update_option( 'crumb_columns', 'time,name,address' );
		$html = do_shortcode( '[crumb columns="name,location"]' );
		$this->assertStringContainsString( 'data-columns="name,location"', $html );
	}

	public function test_shortcode_empty_columns_overrides_option() {
		update_option( 'crumb_columns', 'time,name,address' );
		$html = do_shortcode( '[crumb columns=""]' );
		$this->assertStringNotContainsString( 'data-columns', $html );
	}

	public function test_empty_columns_option_omits_data_columns() {
		update_option( 'crumb_columns', '' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-columns', $html );
	}

	// -------------------------------------------------------------------------
	// sanitize_columns
	// -------------------------------------------------------------------------

	public function test_sanitize_columns_accepts_checkbox_array() {
		$this->assertSame(
			'time,name,address',
			Crumb::sanitize_columns( [ 'time', 'name', 'address' ] )
		);
	}

	public function test_sanitize_columns_accepts_csv_string() {
		$this->assertSame( 'time,name', Crumb::sanitize_columns( ' time , name ' ) );
	}

	public function test_sanitize_columns_drops_unknown_values() {
		$this->assertSame( 'time,name', Crumb::sanitize_columns( [ 'time', 'bogus', 'name', '' ] ) );
	}

	public function test_sanitize_columns_dedupes() {
		$this->assertSame( 'time,name', Crumb::sanitize_columns( [ 'time', 'name', 'time' ] ) );
	}

	public function test_sanitize_columns_preserves_submitted_order() {
		$this->assertSame( 'address,time,name', Crumb::sanitize_columns( 'address,time,name' ) );
	}

	public function test_sanitize_columns_is_case_insensitive() {
		$this->assertSame( 'time,service_body', Crumb::sanitize_columns( 'Time,SERVICE_BODY' ) );
	}

	public function test_sanitize_columns_empty_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_columns( '' ) );
		$this->assertSame( '', Crumb::sanitize_columns( [ '' ] ) );
		$this->assertSame( '', Crumb::sanitize_columns( [] ) );
	}

	// -------------------------------------------------------------------------
	// show_formats shortcode attribute and option (→ data-show-formats)
	// -------------------------------------------------------------------------

	public function test_shortcode_show_formats_true_emits_data_attribute() {
		$html = do_shortcode( '[crumb show_formats="true"]' );
		$this->assertStringContainsString( 'data-show-formats="1"', $html );
	}

	public function test_shortcode_show_formats_false_emits_zero() {
		$html = do_shortcode( '[crumb show_formats="false"]' );
		$this->assertStringContainsString( 'data-show-formats="0"', $html );
	}

	public function test_shortcode_empty_show_formats_omits_attribute() {
		$html = do_shortcode( '[crumb show_formats=""]' );
		$this->assertStringNotContainsString( 'data-show-formats', $html );
	}

	public function test_shortcode_no_show_formats_omits_attribute() {
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-show-formats', $html );
	}

	public function test_shortcode_show_formats_overrides_saved_option() {
		update_option( 'crumb_show_formats', '0' );
		$html = do_shortcode( '[crumb show_formats="true"]' );
		$this->assertStringContainsString( 'data-show-formats="1"', $html );
		delete_option( 'crumb_show_formats' );
	}

	public function test_shortcode_uses_saved_show_formats_option() {
		update_option( 'crumb_show_formats', '1' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-show-formats="1"', $html );
		delete_option( 'crumb_show_formats' );
	}

	public function test_shortcode_no_show_formats_option_omits_attribute() {
		delete_option( 'crumb_show_formats' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-show-formats', $html );
	}

	// -------------------------------------------------------------------------
	// inline_formats shortcode attribute and option (→ data-inline-formats)
	// -------------------------------------------------------------------------

	public function test_shortcode_inline_formats_attribute_adds_data_attribute() {
		$html = do_shortcode( '[crumb inline_formats="M,W"]' );
		$this->assertStringContainsString( 'data-inline-formats="M,W"', $html );
	}

	public function test_shortcode_inline_formats_trimmed() {
		$html = do_shortcode( '[crumb inline_formats="  M,W  "]' );
		$this->assertStringContainsString( 'data-inline-formats="M,W"', $html );
	}

	public function test_shortcode_empty_inline_formats_omits_attribute() {
		$html = do_shortcode( '[crumb inline_formats=""]' );
		$this->assertStringNotContainsString( 'data-inline-formats', $html );
	}

	public function test_shortcode_no_inline_formats_omits_attribute() {
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-inline-formats', $html );
	}

	public function test_shortcode_inline_formats_overrides_saved_option() {
		update_option( 'crumb_inline_formats', 'LGBTQ' );
		$html = do_shortcode( '[crumb inline_formats="M,W"]' );
		$this->assertStringContainsString( 'data-inline-formats="M,W"', $html );
		$this->assertStringNotContainsString( 'data-inline-formats="LGBTQ"', $html );
		delete_option( 'crumb_inline_formats' );
	}

	public function test_shortcode_uses_saved_inline_formats_option() {
		update_option( 'crumb_inline_formats', 'M,W' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-inline-formats="M,W"', $html );
		delete_option( 'crumb_inline_formats' );
	}

	public function test_shortcode_no_inline_formats_option_omits_attribute() {
		delete_option( 'crumb_inline_formats' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-inline-formats', $html );
	}

	public function test_shortcode_inline_formats_escapes_html_attributes() {
		$html = do_shortcode( '[crumb inline_formats=\'"><script>alert(1)</script>\']' );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
	}

	// -------------------------------------------------------------------------
	// query shortcode attribute (raw BMLT query → data-query)
	// -------------------------------------------------------------------------

	// WordPress's shortcode parser terminates on a literal `[` / `]` inside an attribute
	// value, so embedders must URL-encode brackets as %5B / %5D (e.g. meeting_key_value%5B%5D=USA).
	// The widget passes the value straight to rawQuery(), which the BMLT server decodes.
	public function test_shortcode_query_attribute_emits_data_query() {
		$html = do_shortcode( '[crumb query="meeting_key=location_nation&meeting_key_value%5B%5D=USA"]' );
		$this->assertStringContainsString( 'data-query="meeting_key=location_nation&amp;meeting_key_value%5B%5D=USA"', $html );
	}

	public function test_shortcode_query_strips_leading_ampersand_and_question_mark() {
		$html = do_shortcode( '[crumb query="?&weekdays=2"]' );
		$this->assertStringContainsString( 'data-query="weekdays=2"', $html );
	}

	public function test_shortcode_query_attribute_trimmed() {
		$html = do_shortcode( '[crumb query="  weekdays=2  "]' );
		$this->assertStringContainsString( 'data-query="weekdays=2"', $html );
	}

	public function test_shortcode_empty_query_omits_attribute() {
		$html = do_shortcode( '[crumb query=""]' );
		$this->assertStringNotContainsString( 'data-query', $html );
	}

	public function test_shortcode_no_query_attribute_omits_data_attribute() {
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-query', $html );
	}

	public function test_shortcode_query_escapes_html_attributes() {
		$html = do_shortcode( '[crumb query=\'"><script>alert(1)</script>\']' );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
	}

	public function test_shortcode_query_has_no_saved_option_fallback() {
		// query is shortcode-only — there is no crumb_query option.
		update_option( 'crumb_query', 'should-be-ignored' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-query', $html );
		delete_option( 'crumb_query' );
	}

	// -------------------------------------------------------------------------
	// update_url shortcode attribute and option
	// -------------------------------------------------------------------------

	public function test_shortcode_update_url_attribute_adds_data_attribute() {
		$html = do_shortcode( '[crumb update_url="https://example.org/form/?meeting_id={meeting_id}"]' );
		$this->assertStringContainsString( 'data-update-url="https://example.org/form/?meeting_id={meeting_id}"', $html );
	}

	public function test_shortcode_update_url_mailto_attribute() {
		$html = do_shortcode( '[crumb update_url="mailto:webservant@example.org?subject=Update%20{meeting_name}"]' );
		$this->assertStringContainsString( 'data-update-url="mailto:webservant@example.org?subject=Update%20{meeting_name}"', $html );
	}

	public function test_shortcode_empty_update_url_omits_attribute() {
		$html = do_shortcode( '[crumb update_url=""]' );
		$this->assertStringNotContainsString( 'data-update-url', $html );
	}

	public function test_shortcode_update_url_overrides_saved_option() {
		update_option( 'crumb_update_url', 'https://saved.example.org/form/?meeting_id={meeting_id}' );
		$html = do_shortcode( '[crumb update_url="https://override.example.org/form/?meeting_id={meeting_id}"]' );
		$this->assertStringContainsString( 'data-update-url="https://override.example.org/form/?meeting_id={meeting_id}"', $html );
		$this->assertStringNotContainsString( 'saved.example.org', $html );
		delete_option( 'crumb_update_url' );
	}

	public function test_shortcode_uses_saved_update_url_option() {
		update_option( 'crumb_update_url', 'https://example.org/form/?meeting_id={meeting_id}' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-update-url="https://example.org/form/?meeting_id={meeting_id}"', $html );
		delete_option( 'crumb_update_url' );
	}

	public function test_shortcode_no_update_url_option_omits_attribute() {
		delete_option( 'crumb_update_url' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-update-url', $html );
	}

	public function test_shortcode_update_url_escapes_html_attributes() {
		$html = do_shortcode( '[crumb update_url=\'"><script>alert(1)</script>\']' );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
	}

	public function test_shortcode_invalid_view_is_ignored() {
		$html = do_shortcode( '[crumb view="calendar"]' );
		$this->assertStringNotContainsString( 'data-view', $html );
	}

	public function test_shortcode_empty_server_shows_error() {
		$html = do_shortcode( '[crumb server=""]' );
		$this->assertStringContainsString( 'style="color:red"', $html );
		$this->assertStringContainsString( 'server', $html );
	}

	// -------------------------------------------------------------------------
	// CSS template wrapping
	// -------------------------------------------------------------------------

	public function test_full_width_template_wraps_widget() {
		update_option( 'crumb_css_template', 'full_width' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'class="crumb-full-width"', $html );
		delete_option( 'crumb_css_template' );
	}

	public function test_full_width_force_template_wraps_widget() {
		update_option( 'crumb_css_template', 'full_width_force' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'class="crumb-full-width-force"', $html );
		delete_option( 'crumb_css_template' );
	}

	// -------------------------------------------------------------------------
	// Options fallback
	// -------------------------------------------------------------------------

	public function test_shortcode_uses_saved_server_option() {
		update_option( 'crumb_server', 'https://custom.example.com/main_server/' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-server="https://custom.example.com/main_server/"', $html );
		delete_option( 'crumb_server' );
	}

	public function test_shortcode_uses_saved_view_option() {
		update_option( 'crumb_view', 'map' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-view="map"', $html );
		delete_option( 'crumb_view' );
	}

	public function test_shortcode_uses_saved_both_view_option() {
		update_option( 'crumb_view', 'both' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-view="both"', $html );
		delete_option( 'crumb_view' );
	}

	// -------------------------------------------------------------------------
	// Base path / pretty URLs
	// -------------------------------------------------------------------------

	public function test_shortcode_no_base_path_omits_data_path() {
		delete_option( 'crumb_base_path' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-path', $html );
	}

	public function test_shortcode_base_path_adds_data_path_attribute() {
		update_option( 'crumb_base_path', 'meetings' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-path="/meetings"', $html );
		delete_option( 'crumb_base_path' );
	}

	public function test_shortcode_base_path_strips_slashes() {
		update_option( 'crumb_base_path', '/meetings/' );
		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-path="/meetings"', $html );
		delete_option( 'crumb_base_path' );
	}

	public function test_sanitize_base_path_trims_slashes() {
		$result = Crumb::sanitize_base_path( '/meetings/' );
		$this->assertSame( 'meetings', $result );
	}

	public function test_sanitize_base_path_empty_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_base_path( '' ) );
	}

	public function test_sanitize_base_path_change_triggers_rewrite_flush() {
		update_option( 'crumb_base_path', 'old-path' );
		update_option( 'crumb_rewrite_version', Crumb::REWRITE_VERSION );
		Crumb::sanitize_base_path( 'new-path' );
		$this->assertSame( '', get_option( 'crumb_rewrite_version' ) );
		delete_option( 'crumb_base_path' );
		delete_option( 'crumb_rewrite_version' );
	}

	public function test_sanitize_base_path_same_value_no_flush() {
		update_option( 'crumb_base_path', 'meetings' );
		update_option( 'crumb_rewrite_version', Crumb::REWRITE_VERSION );
		Crumb::sanitize_base_path( 'meetings' );
		$this->assertSame( Crumb::REWRITE_VERSION, get_option( 'crumb_rewrite_version' ) );
		delete_option( 'crumb_base_path' );
		delete_option( 'crumb_rewrite_version' );
	}

	public function test_activate_sets_rewrite_version() {
		Crumb::activate();
		$this->assertSame( Crumb::REWRITE_VERSION, get_option( 'crumb_rewrite_version' ) );
		delete_option( 'crumb_rewrite_version' );
	}

	public function test_deactivate_removes_rewrite_version() {
		update_option( 'crumb_rewrite_version', Crumb::REWRITE_VERSION );
		Crumb::deactivate();
		$this->assertFalse( get_option( 'crumb_rewrite_version' ) );
	}

	// -------------------------------------------------------------------------
	// localize_config / wp_add_inline_script type preservation
	// -------------------------------------------------------------------------

	private function get_inline_config(): ?array {
		$raw = wp_scripts()->get_data( 'crumb', 'before' );
		if ( empty( $raw ) ) {
			return null;
		}
		// $raw is an array of script strings; join and extract the JSON.
		$script = implode( "\n", (array) $raw );
		if ( ! preg_match( '/CrumbWidgetConfig\s*=\s*(\{.+\});/', $script, $m ) ) {
			return null;
		}
		return json_decode( $m[1], true );
	}

	private function enqueue_crumb(): void {
		wp_enqueue_script( 'crumb', Crumb::DEFAULT_CDN_URL, [], CRUMB_VERSION, true );
	}

	public function test_localize_config_preserves_numeric_types() {
		$this->enqueue_crumb();
		update_option( 'crumb_widget_config', '{"geolocationRadius":30}' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 30, $config['geolocationRadius'] );

		delete_option( 'crumb_widget_config' );
	}

	public function test_localize_config_preserves_boolean_types() {
		$this->enqueue_crumb();
		update_option( 'crumb_widget_config', '{"geolocation":true,"darkMode":false}' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertTrue( $config['geolocation'] );
		$this->assertFalse( $config['darkMode'] );

		delete_option( 'crumb_widget_config' );
	}

	public function test_localize_config_empty_config_outputs_nothing() {
		$this->enqueue_crumb();
		delete_option( 'crumb_widget_config' );

		Crumb::localize_config();

		$raw = wp_scripts()->get_data( 'crumb', 'before' );
		$this->assertEmpty( $raw );
	}

	public function test_localize_config_not_enqueued_outputs_nothing() {
		// Do NOT enqueue crumb — localize_config should bail early.
		update_option( 'crumb_widget_config', '{"geolocationRadius":30}' );

		Crumb::localize_config();

		$raw = wp_scripts()->get_data( 'crumb', 'before' );
		$this->assertEmpty( $raw );

		delete_option( 'crumb_widget_config' );
	}

	// -------------------------------------------------------------------------
	// geolocation_on_load shortcode attribute + option
	// -------------------------------------------------------------------------

	/**
	 * Render a shortcode and return the resulting geolocationOnLoad value (null when unset).
	 */
	private function geolocation_on_load_for( string $shortcode ) {
		$this->enqueue_crumb();
		do_shortcode( $shortcode );
		Crumb::localize_config();
		if ( empty( wp_scripts()->get_data( 'crumb', 'before' ) ) ) {
			return null;
		}
		return $this->get_inline_config()['geolocationOnLoad'] ?? null;
	}

	public function test_geolocation_on_load_unset_by_default() {
		delete_option( 'crumb_geolocation_on_load' );
		$this->assertNull( $this->geolocation_on_load_for( '[crumb]' ) );
	}

	public function test_saved_geolocation_on_load_option_sets_config() {
		update_option( 'crumb_geolocation_on_load', '0' );
		$this->assertFalse( $this->geolocation_on_load_for( '[crumb]' ) );
	}

	public function test_widget_config_overrides_saved_geolocation_on_load() {
		update_option( 'crumb_geolocation_on_load', '1' );
		update_option( 'crumb_widget_config', '{"geolocationOnLoad":false}' );
		$this->assertFalse( $this->geolocation_on_load_for( '[crumb]' ) );
	}

	public function test_shortcode_geolocation_on_load_overrides_option_and_widget_config() {
		update_option( 'crumb_geolocation_on_load', '1' );
		update_option( 'crumb_widget_config', '{"geolocationOnLoad":true}' );
		$this->assertFalse( $this->geolocation_on_load_for( '[crumb geolocation_on_load="false"]' ) );
	}

	public function test_shortcode_blank_geolocation_on_load_keeps_option() {
		update_option( 'crumb_geolocation_on_load', '1' );
		$this->assertTrue( $this->geolocation_on_load_for( '[crumb geolocation_on_load=""]' ) );
	}

	// -------------------------------------------------------------------------
	// geolocation_radius shortcode attribute
	// -------------------------------------------------------------------------

	public function test_shortcode_geolocation_radius_sets_config() {
		$this->enqueue_crumb();
		do_shortcode( '[crumb geolocation_radius="30"]' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 30, $config['geolocationRadius'] );
	}

	public function test_shortcode_geolocation_radius_overrides_widget_config() {
		$this->enqueue_crumb();
		update_option( 'crumb_widget_config', '{"geolocationRadius":75}' );
		do_shortcode( '[crumb geolocation_radius="30"]' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 30, $config['geolocationRadius'] );

		delete_option( 'crumb_widget_config' );
	}

	public function test_shortcode_geolocation_radius_zero_is_ignored() {
		$this->enqueue_crumb();
		do_shortcode( '[crumb geolocation_radius="0"]' );

		Crumb::localize_config();

		$raw = wp_scripts()->get_data( 'crumb', 'before' );
		$this->assertEmpty( $raw );
	}

	public function test_shortcode_geolocation_radius_negative_is_accepted() {
		// Negative geo_width is valid BMLT auto-radius: find roughly N meetings.
		$this->enqueue_crumb();
		do_shortcode( '[crumb geolocation_radius="-50"]' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( -50, $config['geolocationRadius'] );
	}

	// -------------------------------------------------------------------------
	// language shortcode attribute + option
	// -------------------------------------------------------------------------

	public function test_shortcode_language_sets_config() {
		$this->enqueue_crumb();
		do_shortcode( '[crumb language="es"]' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 'es', $config['language'] );
	}

	public function test_shortcode_language_invalid_is_dropped() {
		$this->enqueue_crumb();
		do_shortcode( '[crumb language="banana"]' );

		Crumb::localize_config();

		$raw = wp_scripts()->get_data( 'crumb', 'before' );
		$this->assertEmpty( $raw );
	}

	public function test_saved_language_option_sets_config() {
		$this->enqueue_crumb();
		update_option( 'crumb_language', 'fr' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 'fr', $config['language'] );

		delete_option( 'crumb_language' );
	}

	public function test_shortcode_language_overrides_saved_option() {
		$this->enqueue_crumb();
		update_option( 'crumb_language', 'fr' );
		do_shortcode( '[crumb language="de"]' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 'de', $config['language'] );

		delete_option( 'crumb_language' );
	}

	public function test_widget_config_json_language_takes_precedence_over_option() {
		// JSON widget_config is loaded first; saved option only fills in when language is unset.
		$this->enqueue_crumb();
		update_option( 'crumb_widget_config', '{"language":"pt"}' );
		update_option( 'crumb_language', 'fr' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 'pt', $config['language'] );

		delete_option( 'crumb_widget_config' );
		delete_option( 'crumb_language' );
	}

	public function test_sanitize_language_accepts_supported_code() {
		$this->assertSame( 'es', Crumb::sanitize_language( 'es' ) );
		$this->assertSame( 'ja', Crumb::sanitize_language( 'ja' ) );
		$this->assertSame( 'fi', Crumb::sanitize_language( 'fi' ) );
	}

	public function test_sanitize_language_rejects_unsupported() {
		$this->assertSame( '', Crumb::sanitize_language( 'banana' ) );
		$this->assertSame( '', Crumb::sanitize_language( 'EN-US' ) );
	}

	public function test_sanitize_language_empty_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_language( '' ) );
	}

	public function test_sanitize_language_lowercases_and_trims() {
		$this->assertSame( 'fr', Crumb::sanitize_language( '  FR  ' ) );
	}

	// -------------------------------------------------------------------------
	// sanitize_geolocation_radius
	// -------------------------------------------------------------------------

	public function test_sanitize_geolocation_radius_positive() {
		$this->assertSame( '30', Crumb::sanitize_geolocation_radius( '30' ) );
	}

	public function test_sanitize_geolocation_radius_negative() {
		$this->assertSame( '-50', Crumb::sanitize_geolocation_radius( '-50' ) );
	}

	public function test_sanitize_geolocation_radius_zero_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_geolocation_radius( '0' ) );
	}

	public function test_sanitize_geolocation_radius_empty_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_geolocation_radius( '' ) );
	}

	public function test_sanitize_geolocation_radius_trims_whitespace() {
		$this->assertSame( '30', Crumb::sanitize_geolocation_radius( '  30  ' ) );
	}

	// -------------------------------------------------------------------------
	// geolocation radius option merging in get_config / localize_config
	// -------------------------------------------------------------------------

	public function test_dedicated_radius_option_sets_config() {
		$this->enqueue_crumb();
		update_option( 'crumb_geolocation_radius', '-50' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( -50, $config['geolocationRadius'] );

		delete_option( 'crumb_geolocation_radius' );
	}

	public function test_json_config_overrides_dedicated_radius_option() {
		$this->enqueue_crumb();
		update_option( 'crumb_geolocation_radius', '-50' );
		update_option( 'crumb_widget_config', '{"geolocationRadius":30}' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 30, $config['geolocationRadius'] );

		delete_option( 'crumb_geolocation_radius' );
		delete_option( 'crumb_widget_config' );
	}

	public function test_shortcode_attribute_overrides_dedicated_radius_option() {
		$this->enqueue_crumb();
		update_option( 'crumb_geolocation_radius', '-50' );
		do_shortcode( '[crumb geolocation_radius="25"]' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertSame( 25, $config['geolocationRadius'] );

		delete_option( 'crumb_geolocation_radius' );
	}

	public function test_dedicated_radius_option_empty_does_not_set_config() {
		$this->enqueue_crumb();
		delete_option( 'crumb_geolocation_radius' );

		Crumb::localize_config();

		$raw = wp_scripts()->get_data( 'crumb', 'before' );
		$this->assertEmpty( $raw );
	}

	// -------------------------------------------------------------------------
	// sanitize_geolocation
	// -------------------------------------------------------------------------

	public function test_sanitize_geolocation_true() {
		$this->assertSame( '1', Crumb::sanitize_geolocation( 'true' ) );
		$this->assertSame( '1', Crumb::sanitize_geolocation( '1' ) );
	}

	public function test_sanitize_geolocation_false() {
		$this->assertSame( '0', Crumb::sanitize_geolocation( 'false' ) );
		$this->assertSame( '0', Crumb::sanitize_geolocation( '0' ) );
	}

	public function test_sanitize_geolocation_empty_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_geolocation( '' ) );
		$this->assertSame( '', Crumb::sanitize_geolocation( '   ' ) );
	}

	// -------------------------------------------------------------------------
	// geolocation option merging in get_config / localize_config
	// -------------------------------------------------------------------------

	public function test_dedicated_geolocation_option_on_sets_config() {
		$this->enqueue_crumb();
		update_option( 'crumb_geolocation', '1' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertTrue( $config['geolocation'] );

		delete_option( 'crumb_geolocation' );
	}

	public function test_dedicated_geolocation_option_off_sets_config() {
		$this->enqueue_crumb();
		update_option( 'crumb_geolocation', '0' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertFalse( $config['geolocation'] );

		delete_option( 'crumb_geolocation' );
	}

	public function test_json_config_overrides_dedicated_geolocation_option() {
		$this->enqueue_crumb();
		update_option( 'crumb_geolocation', '0' );
		update_option( 'crumb_widget_config', '{"geolocation":true}' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertTrue( $config['geolocation'] );

		delete_option( 'crumb_geolocation' );
		delete_option( 'crumb_widget_config' );
	}

	public function test_shortcode_attribute_overrides_dedicated_geolocation_option() {
		$this->enqueue_crumb();
		update_option( 'crumb_geolocation', '0' );
		do_shortcode( '[crumb geolocation="true"]' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertTrue( $config['geolocation'] );

		delete_option( 'crumb_geolocation' );
	}

	public function test_dedicated_geolocation_option_empty_does_not_set_config() {
		$this->enqueue_crumb();
		delete_option( 'crumb_geolocation' );

		Crumb::localize_config();

		$raw = wp_scripts()->get_data( 'crumb', 'before' );
		$this->assertEmpty( $raw );
	}

	// -------------------------------------------------------------------------
	// sanitize_hide_header
	// -------------------------------------------------------------------------

	public function test_sanitize_hide_header_true() {
		$this->assertSame( '1', Crumb::sanitize_hide_header( 'true' ) );
		$this->assertSame( '1', Crumb::sanitize_hide_header( '1' ) );
	}

	public function test_sanitize_hide_header_false() {
		$this->assertSame( '0', Crumb::sanitize_hide_header( 'false' ) );
		$this->assertSame( '0', Crumb::sanitize_hide_header( '0' ) );
	}

	public function test_sanitize_hide_header_empty_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_hide_header( '' ) );
		$this->assertSame( '', Crumb::sanitize_hide_header( '   ' ) );
	}

	// -------------------------------------------------------------------------
	// sanitize_show_formats
	// -------------------------------------------------------------------------

	public function test_sanitize_show_formats_true() {
		$this->assertSame( '1', Crumb::sanitize_show_formats( 'true' ) );
		$this->assertSame( '1', Crumb::sanitize_show_formats( '1' ) );
	}

	public function test_sanitize_show_formats_false() {
		$this->assertSame( '0', Crumb::sanitize_show_formats( 'false' ) );
		$this->assertSame( '0', Crumb::sanitize_show_formats( '0' ) );
	}

	public function test_sanitize_show_formats_empty_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_show_formats( '' ) );
		$this->assertSame( '', Crumb::sanitize_show_formats( '   ' ) );
	}

	// -------------------------------------------------------------------------
	// hide_header option merging in get_config / localize_config
	// -------------------------------------------------------------------------

	public function test_dedicated_hide_header_option_on_sets_config() {
		$this->enqueue_crumb();
		update_option( 'crumb_hide_header', '1' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertTrue( $config['hideHeader'] );

		delete_option( 'crumb_hide_header' );
	}

	public function test_dedicated_hide_header_option_off_sets_config() {
		$this->enqueue_crumb();
		update_option( 'crumb_hide_header', '0' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertFalse( $config['hideHeader'] );

		delete_option( 'crumb_hide_header' );
	}

	public function test_json_config_overrides_dedicated_hide_header_option() {
		$this->enqueue_crumb();
		update_option( 'crumb_hide_header', '0' );
		update_option( 'crumb_widget_config', '{"hideHeader":true}' );

		Crumb::localize_config();

		$config = $this->get_inline_config();
		$this->assertNotNull( $config );
		$this->assertTrue( $config['hideHeader'] );

		delete_option( 'crumb_hide_header' );
		delete_option( 'crumb_widget_config' );
	}

	public function test_dedicated_hide_header_option_empty_does_not_set_config() {
		$this->enqueue_crumb();
		delete_option( 'crumb_hide_header' );

		Crumb::localize_config();

		$raw = wp_scripts()->get_data( 'crumb', 'before' );
		$this->assertEmpty( $raw );
	}

	// -------------------------------------------------------------------------
	// sanitize_config
	// -------------------------------------------------------------------------

	public function test_sanitize_config_valid_json() {
		$input  = '{"language":"es","geolocation":true}';
		$result = Crumb::sanitize_config( $input );
		$this->assertJson( $result );
		$decoded = json_decode( $result, true );
		$this->assertSame( 'es', $decoded['language'] );
		$this->assertTrue( $decoded['geolocation'] );
	}

	public function test_sanitize_config_pretty_prints() {
		$input  = '{"a":1}';
		$result = Crumb::sanitize_config( $input );
		$this->assertStringContainsString( "\n", $result );
	}

	public function test_sanitize_config_empty_string_returns_empty() {
		$this->assertSame( '', Crumb::sanitize_config( '' ) );
	}

	public function test_sanitize_config_invalid_json_preserves_previous() {
		update_option( 'crumb_widget_config', '{"old":"value"}' );
		$result = Crumb::sanitize_config( 'not json{' );
		$this->assertSame( '{"old":"value"}', $result );
		delete_option( 'crumb_widget_config' );
	}

	// -------------------------------------------------------------------------
	// Settings registration
	// -------------------------------------------------------------------------

	public function test_settings_are_registered() {
		// Call register_settings directly to avoid headers-already-sent from admin_init.
		Crumb::register_settings();

		$registered = get_registered_settings();
		$this->assertArrayHasKey( 'crumb_server', $registered );
		$this->assertArrayHasKey( 'crumb_service_body', $registered );
		$this->assertArrayHasKey( 'crumb_format_ids', $registered );
		$this->assertArrayHasKey( 'crumb_css_template', $registered );
		$this->assertArrayHasKey( 'crumb_view', $registered );
		$this->assertArrayHasKey( 'crumb_geolocation_radius', $registered );
		$this->assertArrayHasKey( 'crumb_hide_header', $registered );
		$this->assertArrayHasKey( 'crumb_base_path', $registered );
		$this->assertArrayHasKey( 'crumb_update_url', $registered );
		$this->assertArrayHasKey( 'crumb_columns', $registered );
		$this->assertArrayHasKey( 'crumb_widget_config', $registered );
	}

	public function test_settings_page_renders_column_checkboxes() {
		update_option( 'crumb_columns', 'time,formats' );

		ob_start();
		Crumb::settings_page();
		$html = ob_get_clean();

		foreach ( [ 'time', 'distance', 'name', 'location', 'address', 'service_body', 'formats' ] as $column ) {
			$this->assertStringContainsString( 'name="crumb_columns[]" value="' . $column . '"', $html );
		}
		// Saved columns are checked; unsaved ones are not.
		$this->assertMatchesRegularExpression( '/value="time"\s+checked/', $html );
		$this->assertMatchesRegularExpression( '/value="formats"\s+checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="address"\s+checked/', $html );
		// Hidden field so unchecking everything still submits the key.
		$this->assertStringContainsString( '<input type="hidden" name="crumb_columns[]" value="" />', $html );
	}

	// -------------------------------------------------------------------------
	// Settings link
	// -------------------------------------------------------------------------

	public function test_settings_link_is_added() {
		$links = Crumb::settings_link( [] );
		$this->assertCount( 1, $links );
		$this->assertStringContainsString( 'options-general.php?page=crumb', $links[0] );
	}

	// -------------------------------------------------------------------------
	// Constants
	// -------------------------------------------------------------------------

	public function test_crumb_version_constant_defined() {
		$this->assertTrue( defined( 'CRUMB_VERSION' ) );
		$this->assertNotEmpty( CRUMB_VERSION );
	}

	public function test_cdn_url_constant() {
		$this->assertSame( 'https://cdn.aws.bmlt.app/crumb-widget.js', Crumb::DEFAULT_CDN_URL );
	}

	// -------------------------------------------------------------------------
	// Crouton compatibility — shortcode registration
	// -------------------------------------------------------------------------

	public function test_crouton_shortcodes_are_registered() {
		// register_crouton_shortcodes ran on init during bootstrap.
		$this->assertTrue( shortcode_exists( 'crouton_map' ) );
		$this->assertTrue( shortcode_exists( 'crouton_tabs' ) );
		$this->assertTrue( shortcode_exists( 'bmlt_map' ) );
		$this->assertTrue( shortcode_exists( 'bmlt_tabs' ) );
	}

	public function test_crouton_shortcodes_appear_in_compat_tags() {
		$tags = Crumb::compat_tags();
		$this->assertContains( 'crouton_map', $tags );
		$this->assertContains( 'crouton_tabs', $tags );
		$this->assertContains( 'bmlt_map', $tags );
		$this->assertContains( 'bmlt_tabs', $tags );
	}

	public function test_register_crouton_shortcodes_does_not_overwrite_existing() {
		global $shortcode_tags;
		$saved   = $shortcode_tags['bmlt_tabs'] ?? null;
		$sentinel = static function () {
			return 'PRE-EXISTING';
		};
		// Remove crumb's and install a sentinel handler.
		remove_shortcode( 'bmlt_tabs' );
		add_shortcode( 'bmlt_tabs', $sentinel );

		// Calling register again should NOT overwrite the sentinel.
		Crumb::register_crouton_shortcodes();
		$this->assertSame( 'PRE-EXISTING', do_shortcode( '[bmlt_tabs]' ) );

		// Restore crumb's handler for subsequent tests.
		remove_shortcode( 'bmlt_tabs' );
		if ( $saved ) {
			$shortcode_tags['bmlt_tabs'] = $saved;
		}
	}

	// -------------------------------------------------------------------------
	// Crouton compatibility — view mapping
	// -------------------------------------------------------------------------

	public function test_crouton_map_renders_view_both() {
		$html = do_shortcode( '[crouton_map]' );
		$this->assertStringContainsString( 'id="crumb-widget"', $html );
		$this->assertStringContainsString( 'data-view="both"', $html );
	}

	public function test_crouton_tabs_renders_view_list() {
		$html = do_shortcode( '[crouton_tabs]' );
		$this->assertStringContainsString( 'data-view="list"', $html );
	}

	public function test_bmlt_map_renders_view_both() {
		$html = do_shortcode( '[bmlt_map]' );
		$this->assertStringContainsString( 'data-view="both"', $html );
	}

	public function test_bmlt_tabs_renders_view_list() {
		$html = do_shortcode( '[bmlt_tabs]' );
		$this->assertStringContainsString( 'data-view="list"', $html );
	}

	// -------------------------------------------------------------------------
	// Crouton compatibility — attribute translation
	// -------------------------------------------------------------------------

	public function test_crouton_root_server_attribute_maps_to_data_server() {
		$html = do_shortcode( '[crouton_map root_server="https://example.com/main_server/"]' );
		$this->assertStringContainsString( 'data-server="https://example.com/main_server/"', $html );
	}

	public function test_crouton_service_body_attribute_maps_through() {
		$html = do_shortcode( '[crouton_tabs service_body="42"]' );
		$this->assertStringContainsString( 'data-service-body="42"', $html );
	}

	public function test_crouton_service_body_1_attribute_maps_through() {
		$html = do_shortcode( '[bmlt_tabs service_body_1="99"]' );
		$this->assertStringContainsString( 'data-service-body="99"', $html );
	}

	public function test_crouton_formats_attribute_maps_to_format_ids() {
		$html = do_shortcode( '[crouton_map formats="17,54"]' );
		$this->assertStringContainsString( 'data-format-ids="17,54"', $html );
	}

	public function test_crouton_show_map_1_upgrades_tabs_to_both() {
		$html = do_shortcode( '[bmlt_tabs show_map="1"]' );
		$this->assertStringContainsString( 'data-view="both"', $html );
	}

	public function test_crouton_show_map_1_upgrades_crouton_tabs_to_both() {
		$html = do_shortcode( '[crouton_tabs show_map="1"]' );
		$this->assertStringContainsString( 'data-view="both"', $html );
	}

	public function test_crouton_show_map_0_keeps_default_tabs_view() {
		$html = do_shortcode( '[bmlt_tabs show_map="0"]' );
		$this->assertStringContainsString( 'data-view="list"', $html );
	}

	public function test_crouton_no_show_map_attr_keeps_default_view() {
		$html = do_shortcode( '[bmlt_tabs]' );
		$this->assertStringContainsString( 'data-view="list"', $html );
	}

	public function test_crouton_show_map_1_on_map_shortcode_stays_both() {
		$html = do_shortcode( '[bmlt_map show_map="1"]' );
		$this->assertStringContainsString( 'data-view="both"', $html );
	}

	public function test_saved_crumb_view_beats_bmlt_tabs_default() {
		// Admin Default View = "Both" should win over the tag-implied "list".
		// Regression: previously crouton_compat_shortcode always forced view to the
		// tag default, overriding the admin's explicit choice.
		update_option( 'crumb_view', 'both' );

		$html = do_shortcode( '[bmlt_tabs]' );
		$this->assertStringContainsString( 'data-view="both"', $html );

		delete_option( 'crumb_view' );
	}

	public function test_saved_crumb_view_beats_bmlt_map_default() {
		// Same precedence on map-named tags: admin "list" wins over tag default "both".
		update_option( 'crumb_view', 'list' );

		$html = do_shortcode( '[bmlt_map]' );
		$this->assertStringContainsString( 'data-view="list"', $html );

		delete_option( 'crumb_view' );
	}

	public function test_show_map_1_beats_saved_crumb_view() {
		// Explicit show_map="1" on the shortcode is the user's per-instance override
		// and still wins over a globally-saved Default View.
		update_option( 'crumb_view', 'list' );

		$html = do_shortcode( '[bmlt_tabs show_map="1"]' );
		$this->assertStringContainsString( 'data-view="both"', $html );

		delete_option( 'crumb_view' );
	}

	public function test_crouton_show_map_admin_fallback_beats_bmlt_tabs_default() {
		// Even without a saved crumb_view, crouton's show_map='1' admin option
		// (mapped to 'both' by crouton_fallback_value) should beat the bmlt_tabs default.
		delete_option( 'crumb_view' );
		update_option( 'bmlt_tabs_options', [ 'show_map' => '1' ] );

		$html = do_shortcode( '[bmlt_tabs]' );
		$this->assertStringContainsString( 'data-view="both"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_crouton_report_update_url_attribute_maps_to_update_url() {
		// Already-templated URL passes through unchanged (no double-decoration).
		$html = do_shortcode( '[crouton_tabs report_update_url="https://example.org/form/?meeting_id={meeting_id}"]' );
		$this->assertStringContainsString( 'data-update-url="https://example.org/form/?meeting_id={meeting_id}"', $html );
	}

	public function test_crouton_bare_report_update_url_gets_meeting_id_template_appended() {
		// Real crouton stores a bare URL (no {token}); its templates hardcode
		// ?meeting_id={id} at render time. Migrate by appending the equivalent
		// template so the link survives validUpdateUrl in the widget.
		$html = do_shortcode( '[crouton_tabs report_update_url="https://example.org/submitschedulechange"]' );
		$this->assertStringContainsString(
			'data-update-url="https://example.org/submitschedulechange?meeting_id={meeting_id}"',
			$html
		);
	}

	public function test_crouton_bare_report_update_url_with_existing_query_string_uses_ampersand() {
		$html = do_shortcode( '[crouton_tabs report_update_url="https://example.org/form/?source=na"]' );
		$this->assertStringContainsString(
			'data-update-url="https://example.org/form/?source=na&amp;meeting_id={meeting_id}"',
			$html
		);
	}

	public function test_crouton_relative_report_update_url_path() {
		// Real-world shortcode example: [bmlt_tabs report_update_url="/submitschedulechange"].
		// The bare relative path is templated for the widget; browser resolves it against the
		// document URL at click time.
		$html = do_shortcode( '[bmlt_tabs show_qrcode="1" report_update_url="/submitschedulechange"]' );
		$this->assertStringContainsString(
			'data-update-url="/submitschedulechange?meeting_id={meeting_id}"',
			$html
		);
	}

	public function test_crouton_query_string_attribute_maps_to_data_query() {
		// Same WordPress shortcode limitation as the [crumb query=...] case: brackets must be encoded.
		$html = do_shortcode( '[crouton_map query_string="meeting_key=location_nation&meeting_key_value%5B%5D=USA"]' );
		$this->assertStringContainsString( 'data-query="meeting_key=location_nation&amp;meeting_key_value%5B%5D=USA"', $html );
	}

	public function test_crouton_query_string_attribute_maps_through_bmlt_tabs() {
		$html = do_shortcode( '[bmlt_tabs query_string="weekdays=2"]' );
		$this->assertStringContainsString( 'data-query="weekdays=2"', $html );
	}

	public function test_crouton_custom_query_attribute_maps_to_data_query() {
		$html = do_shortcode( '[bmlt_tabs custom_query="&meeting_key=location_province&meeting_key_value=Toscana"]' );
		$this->assertStringContainsString( 'data-query="meeting_key=location_province&amp;meeting_key_value=Toscana"', $html );
	}

	public function test_crouton_custom_query_preferred_over_query_string() {
		$html = do_shortcode( '[crouton_map custom_query="weekdays=2" query_string="weekdays=3"]' );
		$this->assertStringContainsString( 'data-query="weekdays=2"', $html );
	}

	public function test_crouton_no_query_string_omits_data_query() {
		$html = do_shortcode( '[crouton_map]' );
		$this->assertStringNotContainsString( 'data-query', $html );
	}

	public function test_crouton_has_areas_adds_service_body_column() {
		$html = do_shortcode( '[bmlt_tabs has_areas="1"]' );
		$this->assertStringContainsString( 'data-columns="time,distance,name,location,address,service_body"', $html );
	}

	public function test_crouton_has_regions_adds_service_body_column() {
		$html = do_shortcode( '[crouton_map has_regions="1"]' );
		$this->assertStringContainsString( 'data-columns="time,distance,name,location,address,service_body"', $html );
	}

	public function test_crouton_has_areas_true_adds_service_body_column() {
		$html = do_shortcode( '[bmlt_tabs has_areas="true"]' );
		$this->assertStringContainsString( 'data-columns="time,distance,name,location,address,service_body"', $html );
	}

	public function test_crouton_has_areas_zero_does_not_add_columns() {
		$html = do_shortcode( '[bmlt_tabs has_areas="0"]' );
		$this->assertStringNotContainsString( 'data-columns', $html );
	}

	public function test_crouton_no_has_areas_or_has_regions_omits_columns() {
		$html = do_shortcode( '[bmlt_tabs]' );
		$this->assertStringNotContainsString( 'data-columns', $html );
	}

	public function test_crouton_has_areas_on_map_shortcode_adds_service_body_column() {
		$html = do_shortcode( '[bmlt_map has_areas="1"]' );
		$this->assertStringContainsString( 'data-columns="time,distance,name,location,address,service_body"', $html );
	}

	public function test_crouton_has_areas_appends_service_body_to_saved_columns() {
		update_option( 'crumb_columns', 'time,name' );
		$html = do_shortcode( '[bmlt_tabs has_areas="1"]' );
		$this->assertStringContainsString( 'data-columns="time,name,service_body"', $html );
	}

	public function test_crouton_has_areas_keeps_saved_columns_already_showing_service_body() {
		update_option( 'crumb_columns', 'service_body,time,name' );
		$html = do_shortcode( '[bmlt_tabs has_areas="1"]' );
		$this->assertStringContainsString( 'data-columns="service_body,time,name"', $html );
	}

	// -------------------------------------------------------------------------
	// Crouton compatibility — bmlt_tabs_options fallback
	// -------------------------------------------------------------------------

	public function test_fallback_custom_query_from_crouton_options() {
		update_option( 'bmlt_tabs_options', [ 'custom_query' => '&meeting_key=location_province&meeting_key_value=Toscana' ] );

		$html = do_shortcode( '[bmlt_tabs]' );
		$this->assertStringContainsString( 'data-query="meeting_key=location_province&amp;meeting_key_value=Toscana"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_custom_query_applies_to_crumb_shortcode() {
		update_option( 'bmlt_tabs_options', [ 'custom_query' => 'weekdays=2' ] );

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-query="weekdays=2"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_shortcode_query_overrides_crouton_custom_query() {
		update_option( 'bmlt_tabs_options', [ 'custom_query' => 'weekdays=2' ] );

		$html = do_shortcode( '[crumb query="weekdays=5"]' );
		$this->assertStringContainsString( 'data-query="weekdays=5"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_empty_shortcode_query_suppresses_crouton_custom_query() {
		update_option( 'bmlt_tabs_options', [ 'custom_query' => 'weekdays=2' ] );

		$html = do_shortcode( '[crumb query=""]' );
		$this->assertStringNotContainsString( 'data-query', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_server_from_crouton_options_when_crumb_unset() {
		delete_option( 'crumb_server' );
		update_option(
			'bmlt_tabs_options',
			[ 'root_server' => 'https://crouton.example.org/main_server' ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-server="https://crouton.example.org/main_server"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_crumb_option_takes_precedence_over_crouton_fallback() {
		update_option( 'crumb_server', 'https://crumb.example.org/main_server/' );
		update_option(
			'bmlt_tabs_options',
			[ 'root_server' => 'https://crouton.example.org/main_server' ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-server="https://crumb.example.org/main_server/"', $html );
		$this->assertStringNotContainsString( 'crouton.example.org', $html );

		delete_option( 'crumb_server' );
		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_service_bodies_array_is_joined() {
		delete_option( 'crumb_service_body' );
		update_option(
			'bmlt_tabs_options',
			[ 'service_bodies' => [ 42, 57, 103 ] ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-service-body="42,57,103"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_service_body_string() {
		delete_option( 'crumb_service_body' );
		update_option(
			'bmlt_tabs_options',
			[ 'service_body' => '42' ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-service-body="42"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_service_bodies_preferred_over_service_body() {
		delete_option( 'crumb_service_body' );
		update_option(
			'bmlt_tabs_options',
			[
				'service_bodies' => [ 1, 2 ],
				'service_body'   => '99',
			]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-service-body="1,2"', $html );
		$this->assertStringNotContainsString( 'data-service-body="99"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_service_bodies_parses_crouton_csv_format() {
		// Real crouton stores each service_bodies entry as a 4-part CSV:
		// "name,id,parent_id,parent_name" (built in crouton/js/bmlt_tabs_admin.js).
		// Index [1] is the ID. This was previously broken — intval() on the whole
		// string returned 0 because the value starts with a name, so freshly
		// migrated sites lost their service body selection.
		delete_option( 'crumb_service_body' );
		update_option(
			'bmlt_tabs_options',
			[
				'service_bodies' => [
					'Western New York Area,1047,0,ROOT',
					'Genesee Valley Area,1048,0,ROOT',
				],
			]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-service-body="1047,1048"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_service_bodies_skips_malformed_csv_entries() {
		// Bogus entries (no id at index [1], or non-numeric) get dropped; survivors win.
		delete_option( 'crumb_service_body' );
		update_option(
			'bmlt_tabs_options',
			[
				'service_bodies' => [
					'just-a-name',
					'Some Area,not-a-number,0,ROOT',
					'Real Area,42,0,ROOT',
				],
			]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-service-body="42"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_service_bodies_falls_through_when_all_entries_invalid() {
		// When every entry is malformed, fall through to the singular service_body key.
		delete_option( 'crumb_service_body' );
		update_option(
			'bmlt_tabs_options',
			[
				'service_bodies' => [ 'just-a-name', 'another-name' ],
				'service_body'   => '99',
			]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-service-body="99"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_view_from_crouton_show_map_1_is_both() {
		// Crouton's "Show Map and Table" admin setting → crumb view = 'both'.
		delete_option( 'crumb_view' );
		update_option( 'bmlt_tabs_options', [ 'show_map' => '1' ] );

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-view="both"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_view_from_crouton_show_map_0_is_list() {
		// Crouton's "No Map" admin setting → crumb view = 'list'.
		delete_option( 'crumb_view' );
		update_option( 'bmlt_tabs_options', [ 'show_map' => '0' ] );

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-view="list"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_view_from_crouton_show_map_embed_is_list() {
		// Crouton's "Embed Map as Table Page" → crumb view = 'list'.
		// Crumb has no separate "map tab" view; the widget's runtime toggle still
		// lets visitors switch to the map themselves.
		delete_option( 'crumb_view' );
		update_option( 'bmlt_tabs_options', [ 'show_map' => 'embed' ] );

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-view="list"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_crumb_view_option_takes_precedence_over_crouton_show_map() {
		// Saved crumb_view wins over the crouton fallback.
		update_option( 'crumb_view', 'map' );
		update_option( 'bmlt_tabs_options', [ 'show_map' => '1' ] );

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-view="map"', $html );

		delete_option( 'crumb_view' );
		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_view_with_no_show_map_returns_empty() {
		// No show_map key in crouton options and no crumb_view → no data-view attribute.
		delete_option( 'crumb_view' );
		update_option( 'bmlt_tabs_options', [ 'root_server' => 'https://example.org/main_server' ] );

		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-view', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_formats_to_format_ids() {
		delete_option( 'crumb_format_ids' );
		update_option(
			'bmlt_tabs_options',
			[ 'formats' => '17,54' ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-format-ids="17,54"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_report_update_url_to_update_url() {
		// Already-templated URL passes through unchanged.
		delete_option( 'crumb_update_url' );
		update_option(
			'bmlt_tabs_options',
			[ 'report_update_url' => 'https://example.org/form/?meeting_id={meeting_id}' ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString( 'data-update-url="https://example.org/form/?meeting_id={meeting_id}"', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_bare_report_update_url_gets_meeting_id_template_appended() {
		// Real crouton stores a bare URL; the admin-option fallback should add the
		// ?meeting_id={meeting_id} template that crouton's templates appended at
		// render time, so the link is valid in the widget.
		delete_option( 'crumb_update_url' );
		update_option(
			'bmlt_tabs_options',
			[ 'report_update_url' => 'https://example.org/submitschedulechange' ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString(
			'data-update-url="https://example.org/submitschedulechange?meeting_id={meeting_id}"',
			$html
		);

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_bare_report_update_url_with_existing_query_string_uses_ampersand() {
		delete_option( 'crumb_update_url' );
		update_option(
			'bmlt_tabs_options',
			[ 'report_update_url' => 'https://example.org/form/?source=na' ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringContainsString(
			'data-update-url="https://example.org/form/?source=na&amp;meeting_id={meeting_id}"',
			$html
		);

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_fallback_empty_report_update_url_omits_attribute() {
		delete_option( 'crumb_update_url' );
		update_option(
			'bmlt_tabs_options',
			[ 'report_update_url' => '' ]
		);

		$html = do_shortcode( '[crumb]' );
		$this->assertStringNotContainsString( 'data-update-url', $html );

		delete_option( 'bmlt_tabs_options' );
	}

	public function test_get_option_or_crouton_returns_default_when_both_unset() {
		delete_option( 'crumb_server' );
		delete_option( 'bmlt_tabs_options' );
		$this->assertSame(
			'https://fallback.example.org/main_server/',
			Crumb::get_option_or_crouton( 'crumb_server', 'https://fallback.example.org/main_server/' )
		);
	}

	public function test_get_option_or_crouton_with_unmapped_key_returns_default() {
		// crumb_view has no crouton equivalent — fallback should be default.
		delete_option( 'crumb_view' );
		update_option( 'bmlt_tabs_options', [ 'root_server' => 'https://x/main_server' ] );
		$this->assertSame( 'default-val', Crumb::get_option_or_crouton( 'crumb_view', 'default-val' ) );
		delete_option( 'bmlt_tabs_options' );
	}

	// -------------------------------------------------------------------------
	// Crouton compatibility — no-op helper shortcodes
	// -------------------------------------------------------------------------

	public function test_crouton_noop_shortcodes_are_registered() {
		foreach ( Crumb::CROUTON_NOOP_TAGS as $tag ) {
			$this->assertTrue( shortcode_exists( $tag ), "Expected {$tag} to be registered" );
		}
	}

	public function test_crouton_noop_shortcodes_render_empty() {
		foreach ( Crumb::CROUTON_NOOP_TAGS as $tag ) {
			$this->assertSame( '', do_shortcode( "[{$tag}]" ), "Expected [{$tag}] to render empty" );
		}
	}

	public function test_crouton_noop_shortcodes_render_empty_with_attributes() {
		// Attributes should be ignored; output stays empty.
		$this->assertSame( '', do_shortcode( '[root_service_body field="name"]' ) );
		$this->assertSame( '', do_shortcode( '[bmlt_handlebar template="foo"]' ) );
	}

	public function test_register_crouton_shortcodes_does_not_overwrite_noop_tag() {
		global $shortcode_tags;
		$saved    = $shortcode_tags['init_crouton'] ?? null;
		$sentinel = static function () {
			return 'PRE-EXISTING';
		};
		remove_shortcode( 'init_crouton' );
		add_shortcode( 'init_crouton', $sentinel );

		Crumb::register_crouton_shortcodes();
		$this->assertSame( 'PRE-EXISTING', do_shortcode( '[init_crouton]' ) );

		// Restore.
		remove_shortcode( 'init_crouton' );
		if ( $saved ) {
			$shortcode_tags['init_crouton'] = $saved;
		}
	}

	public function test_crouton_noop_tags_not_in_compat_tags() {
		// No-op tags don't render a widget, so they shouldn't trigger script enqueue.
		$compat = Crumb::compat_tags();
		foreach ( Crumb::CROUTON_NOOP_TAGS as $tag ) {
			$this->assertNotContains( $tag, $compat, "{$tag} should not be in compat_tags" );
		}
	}

	// -------------------------------------------------------------------------
	// Crouton compatibility — count shortcodes
	//
	// HTTP is mocked via the pre_http_request filter so tests never hit the
	// network. Each test uses a unique server URL so transient cache keys
	// don't collide between tests.
	// -------------------------------------------------------------------------

	/**
	 * Install a pre_http_request stub. Returns a state object the test can
	 * inspect for the captured URL and request count.
	 *
	 * @param array|WP_Error $response Response array or WP_Error to return.
	 */
	private function mock_bmlt_http( $response ): object {
		$state            = new \stdClass();
		$state->url       = null;
		$state->call_count = 0;
		$state->filter    = static function ( $preempt, $args, $url ) use ( $state, $response ) {
			$state->url = $url;
			++$state->call_count;
			return $response;
		};
		add_filter( 'pre_http_request', $state->filter, 10, 3 );
		return $state;
	}

	private function unmock_bmlt_http( object $state ): void {
		remove_filter( 'pre_http_request', $state->filter, 10 );
	}

	private function http_ok( string $body ): array {
		return [
			'body'     => $body,
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'headers'  => [],
			'cookies'  => [],
			'filename' => null,
		];
	}

	public function test_count_shortcodes_are_registered() {
		foreach ( array_keys( Crumb::CROUTON_COUNT_TAGS ) as $tag ) {
			$this->assertTrue( shortcode_exists( $tag ), "Expected {$tag} to be registered" );
		}
	}

	public function test_count_tags_not_in_compat_tags() {
		// Count tags render server-side and don't need widget JS.
		$compat = Crumb::compat_tags();
		foreach ( array_keys( Crumb::CROUTON_COUNT_TAGS ) as $tag ) {
			$this->assertNotContains( $tag, $compat, "{$tag} should not be in compat_tags" );
		}
	}

	public function test_meeting_count_renders_count_from_bmlt() {
		update_option( 'crumb_server', 'https://count-meeting.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		$state = $this->mock_bmlt_http( $this->http_ok( wp_json_encode( [ [], [], [] ] ) ) );

		$html = do_shortcode( '[meeting_count]' );

		$this->assertSame( '<span id="bmlt_tabs_meeting_count">3</span>', $html );
		$this->unmock_bmlt_http( $state );
	}

	public function test_bmlt_count_aliases_meeting_count() {
		update_option( 'crumb_server', 'https://count-alias.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		$state = $this->mock_bmlt_http( $this->http_ok( wp_json_encode( [ [], [] ] ) ) );

		$html = do_shortcode( '[bmlt_count]' );

		$this->assertSame( '<span id="bmlt_tabs_bmlt_count">2</span>', $html );
		$this->unmock_bmlt_http( $state );
	}

	public function test_group_count_dedupes_by_crouton_group_id() {
		update_option( 'crumb_server', 'https://count-groups.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		// Two in-person meetings at the same group (same sb + name + lat/lng) — one group.
		// Plus one with a different name → second group. Total: 2 groups, 3 meetings.
		$body  = wp_json_encode(
			[
				[
					'service_body_bigint' => '42',
					'meeting_name'        => 'Monday Group',
					'venue_type'          => '1',
					'latitude'            => '40.123456',
					'longitude'           => '-74.654321',
				],
				[
					'service_body_bigint' => '42',
					'meeting_name'        => 'Monday Group',
					'venue_type'          => '1',
					'latitude'            => '40.123456',
					'longitude'           => '-74.654321',
				],
				[
					'service_body_bigint' => '42',
					'meeting_name'        => 'Tuesday Group',
					'venue_type'          => '1',
					'latitude'            => '40.123456',
					'longitude'           => '-74.654321',
				],
			]
		);
		$state = $this->mock_bmlt_http( $this->http_ok( $body ) );

		$this->assertSame( '<span id="bmlt_tabs_meeting_count">3</span>', do_shortcode( '[meeting_count]' ) );
		$this->assertSame( '<span id="bmlt_tabs_group_count">2</span>', do_shortcode( '[group_count]' ) );

		$this->unmock_bmlt_http( $state );
	}

	public function test_group_count_uses_virtual_fields_for_virtual_meetings() {
		update_option( 'crumb_server', 'https://count-virtual.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		// Two virtual meetings sharing the same link → one group; third with different link → two groups.
		$body  = wp_json_encode(
			[
				[
					'service_body_bigint'             => '42',
					'meeting_name'                    => 'Zoom Group',
					'venue_type'                      => '2',
					'virtual_meeting_link'            => 'https://zoom.us/j/111',
					'virtual_meeting_additional_info' => '',
					'latitude'                        => '0',
					'longitude'                       => '0',
				],
				[
					'service_body_bigint'             => '42',
					'meeting_name'                    => 'Zoom Group',
					'venue_type'                      => '2',
					'virtual_meeting_link'            => 'https://zoom.us/j/111',
					'virtual_meeting_additional_info' => '',
					'latitude'                        => '0',
					'longitude'                       => '0',
				],
				[
					'service_body_bigint'             => '42',
					'meeting_name'                    => 'Zoom Group',
					'venue_type'                      => '2',
					'virtual_meeting_link'            => 'https://zoom.us/j/222',
					'virtual_meeting_additional_info' => '',
					'latitude'                        => '0',
					'longitude'                       => '0',
				],
			]
		);
		$state = $this->mock_bmlt_http( $this->http_ok( $body ) );

		$this->assertSame( '<span id="bmlt_tabs_group_count">2</span>', do_shortcode( '[group_count]' ) );
		$this->unmock_bmlt_http( $state );
	}

	public function test_count_url_includes_recursive_and_services_when_filtered() {
		update_option( 'crumb_server', 'https://count-svc.example/main_server/' );
		update_option( 'crumb_service_body', '1047,1048' );
		update_option( 'crumb_format_ids', '17' );
		$state = $this->mock_bmlt_http( $this->http_ok( '[]' ) );

		do_shortcode( '[meeting_count]' );

		$this->assertStringContainsString( '/client_interface/json/?', $state->url );
		$this->assertStringContainsString( 'switcher=GetSearchResults', $state->url );
		$this->assertStringContainsString( 'services%5B%5D=1047', $state->url );
		$this->assertStringContainsString( 'services%5B%5D=1048', $state->url );
		$this->assertStringContainsString( 'recursive=1', $state->url );
		$this->assertStringContainsString( 'formats%5B%5D=17', $state->url );
		// data_field_key keeps the payload small.
		$this->assertStringContainsString( 'data_field_key=', $state->url );
		$this->assertStringContainsString( 'service_body_bigint', rawurldecode( $state->url ) );

		$this->unmock_bmlt_http( $state );
	}

	public function test_count_url_omits_recursive_when_no_service_body() {
		update_option( 'crumb_server', 'https://count-nosvc.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		$state = $this->mock_bmlt_http( $this->http_ok( '[]' ) );

		do_shortcode( '[meeting_count]' );

		$this->assertStringNotContainsString( 'recursive=', $state->url );
		$this->assertStringNotContainsString( 'services%5B%5D=', $state->url );
		$this->unmock_bmlt_http( $state );
	}

	public function test_count_shortcode_attribute_overrides_option() {
		update_option( 'crumb_server', 'https://count-attr.example/main_server/' );
		update_option( 'crumb_service_body', '999' );
		$state = $this->mock_bmlt_http( $this->http_ok( '[]' ) );

		do_shortcode( '[meeting_count service_body="42,57"]' );

		$this->assertStringContainsString( 'services%5B%5D=42', $state->url );
		$this->assertStringContainsString( 'services%5B%5D=57', $state->url );
		$this->assertStringNotContainsString( 'services%5B%5D=999', $state->url );
		$this->unmock_bmlt_http( $state );
	}

	public function test_count_shortcode_caches_in_transient() {
		update_option( 'crumb_server', 'https://count-cache.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		$state = $this->mock_bmlt_http( $this->http_ok( wp_json_encode( [ [], [], [], [], [] ] ) ) );

		do_shortcode( '[meeting_count]' );
		do_shortcode( '[meeting_count]' );
		do_shortcode( '[group_count]' );

		// Three shortcode renders, one HTTP call — second meeting_count + group_count hit cache.
		$this->assertSame( 1, $state->call_count );
		$this->unmock_bmlt_http( $state );
	}

	public function test_count_shortcode_failure_returns_zero_and_caches_briefly() {
		update_option( 'crumb_server', 'https://count-fail.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		$state = $this->mock_bmlt_http( new WP_Error( 'http_request_failed', 'down' ) );

		$html = do_shortcode( '[meeting_count]' );
		$this->assertSame( '<span id="bmlt_tabs_meeting_count">0</span>', $html );

		// Second call within the failure-TTL window should not re-fetch.
		do_shortcode( '[meeting_count]' );
		$this->assertSame( 1, $state->call_count );

		$this->unmock_bmlt_http( $state );
	}

	public function test_count_shortcode_http_non_200_returns_zero() {
		update_option( 'crumb_server', 'https://count-500.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		$state = $this->mock_bmlt_http(
			[
				'body'     => 'Server Error',
				'response' => [
					'code'    => 500,
					'message' => 'Internal Server Error',
				],
				'headers'  => [],
				'cookies'  => [],
				'filename' => null,
			]
		);

		$this->assertSame( '<span id="bmlt_tabs_meeting_count">0</span>', do_shortcode( '[meeting_count]' ) );
		$this->unmock_bmlt_http( $state );
	}

	public function test_count_shortcode_invalid_json_returns_zero() {
		update_option( 'crumb_server', 'https://count-bad.example/main_server/' );
		update_option( 'crumb_service_body', '' );
		$state = $this->mock_bmlt_http( $this->http_ok( '<html>not json</html>' ) );

		$this->assertSame( '<span id="bmlt_tabs_meeting_count">0</span>', do_shortcode( '[meeting_count]' ) );
		$this->unmock_bmlt_http( $state );
	}

	public function test_count_shortcode_with_explicit_empty_server_returns_empty_string() {
		// An explicit server="" bypasses the option fallback and returns empty
		// without attempting an HTTP request. (No HTTP mock installed — a request
		// would surface as a failed external lookup.)
		update_option( 'crumb_server', 'https://latest.aws.bmlt.app/main_server/' );

		$this->assertSame( '', do_shortcode( '[meeting_count server=""]' ) );
	}

	public function test_count_shortcode_falls_back_to_crouton_server_option() {
		delete_option( 'crumb_server' );
		update_option( 'bmlt_tabs_options', [ 'root_server' => 'https://count-crouton.example/main_server' ] );
		$state = $this->mock_bmlt_http( $this->http_ok( wp_json_encode( [ [], [] ] ) ) );

		$html = do_shortcode( '[meeting_count]' );

		$this->assertSame( '<span id="bmlt_tabs_meeting_count">2</span>', $html );
		$this->assertStringStartsWith( 'https://count-crouton.example/main_server/', $state->url );

		$this->unmock_bmlt_http( $state );
		delete_option( 'bmlt_tabs_options' );
	}

	public function test_register_crouton_shortcodes_does_not_overwrite_existing_count() {
		global $shortcode_tags;
		$saved    = $shortcode_tags['meeting_count'] ?? null;
		$sentinel = static function () {
			return 'PRE-EXISTING-COUNT';
		};
		remove_shortcode( 'meeting_count' );
		add_shortcode( 'meeting_count', $sentinel );

		Crumb::register_crouton_shortcodes();
		$this->assertSame( 'PRE-EXISTING-COUNT', do_shortcode( '[meeting_count]' ) );

		// Restore real handler.
		remove_shortcode( 'meeting_count' );
		if ( $saved ) {
			$shortcode_tags['meeting_count'] = $saved;
		}
	}

	public function test_crouton_shortcode_combines_attribute_and_fallback() {
		// root_server from crouton fallback; service_body from shortcode att.
		delete_option( 'crumb_server' );
		delete_option( 'crumb_service_body' );
		update_option(
			'bmlt_tabs_options',
			[ 'root_server' => 'https://fallback.example.org/main_server' ]
		);

		$html = do_shortcode( '[crouton_map service_body="7"]' );
		$this->assertStringContainsString( 'data-server="https://fallback.example.org/main_server"', $html );
		$this->assertStringContainsString( 'data-service-body="7"', $html );
		$this->assertStringContainsString( 'data-view="both"', $html );

		delete_option( 'bmlt_tabs_options' );
	}
}
