<?php
/**
 * Register the new top level settings page
 *
 * @package funkhaus-auto-seo
 */

/**
 * Register a new settings page under Settings sub-menu
 */
function fh_seo_register_options_page() {
	add_options_page(
		'Auto SEO',
		'Auto SEO',
		'manage_options',
		'auto-seo',
		'fh_seo_options_page'
	);
}
add_action( 'admin_menu', 'fh_seo_register_options_page' );

/**
 * Register the new settings fields on the new Admin page
 */
function fh_seo_settings_init() {
	register_setting(
		'fh_seo_plugin',
		'fh_seo_settings',
		array( 'sanitize_callback' => 'fh_seo_sanitize_settings' )
	);

	add_settings_section(
		'fh_seo_plugin_section',
		'Settings',
		'fh_seo_settings_section_render',
		'fh_seo_plugin'
	);

	add_settings_field(
		'api_key',
		'Plugin API Key',
		'fh_seo_api_key_render',
		'fh_seo_plugin',
		'fh_seo_plugin_section'
	);

	add_settings_field(
		'endpoint',
		'API Endpoint',
		'fh_seo_endpoint_render',
		'fh_seo_plugin',
		'fh_seo_plugin_section'
	);

	add_settings_field(
		'set_focal_points',
		'Focal points',
		'fh_seo_set_focal_points_render',
		'fh_seo_plugin',
		'fh_seo_plugin_section'
	);

	add_settings_field(
		'rename_files',
		'Rename files',
		'fh_seo_rename_files_render',
		'fh_seo_plugin',
		'fh_seo_plugin_section'
	);

	add_settings_field(
		'write_captions',
		'Captions',
		'fh_seo_write_captions_render',
		'fh_seo_plugin',
		'fh_seo_plugin_section'
	);
}
add_action( 'admin_init', 'fh_seo_settings_init' );

/**
 * Clean up the settings before they are saved.
 *
 * @param array $input Submitted settings.
 * @return array
 */
function fh_seo_sanitize_settings( $input ) {
	$input = (array) $input;

	return array(
		'api_key'          => trim( sanitize_text_field( $input['api_key'] ?? '' ) ),
		'endpoint'         => untrailingslashit( esc_url_raw( trim( $input['endpoint'] ?? '' ), array( 'https' ) ) ),
		'set_focal_points' => ! empty( $input['set_focal_points'] ),
		'rename_files'     => ! empty( $input['rename_files'] ),
		'write_captions'   => ! empty( $input['write_captions'] ),
	);
}

/**
 * Render function for what comes after the new settings group title.
 */
function fh_seo_settings_section_render() {
}

/**
 * Render function
 */
function fh_seo_api_key_render() {
	$settings = fh_seo_get_settings();

	?>
		<input type='password' class="input input-api-key regular-text code" name='fh_seo_settings[api_key]' value='<?php echo esc_attr( $settings['api_key'] ); ?>'>
		<p class="description">The API key provided by Funkhaus.</p>
	<?php
}

/**
 * Render function
 */
function fh_seo_endpoint_render() {
	$settings = fh_seo_get_settings();

	?>
		<input type='url' class="input input-endpoint regular-text code" name='fh_seo_settings[endpoint]' value='<?php echo esc_attr( $settings['endpoint'] ); ?>'>
		<p class="description">The endpoint that goes with the API key. Only change this if Funkhaus gave you a new one.</p>
	<?php
}

/**
 * Render function
 */
function fh_seo_set_focal_points_render() {
	$settings = fh_seo_get_settings();

	?>
		<label>
			<input type='checkbox' class="input input-set-focal-points" name='fh_seo_settings[set_focal_points]' value='1' <?php checked( $settings['set_focal_points'] ); ?>>
			Detect the focal point of images that don't have one
		</label>
		<p class="description">Keeps the subject in frame when an image is cropped. Turning this off halves the API usage. Focal points can still be set by hand.</p>
	<?php
}

/**
 * Render function
 */
function fh_seo_rename_files_render() {
	$settings = fh_seo_get_settings();

	?>
		<label>
			<input type='checkbox' class="input input-rename-files" name='fh_seo_settings[rename_files]' value='1' <?php checked( $settings['rename_files'] ); ?>>
			Rename image files to describe the image
		</label>
		<p class="description">This changes the URL of the image. Leave off if your filenames are already descriptive.</p>
	<?php
}

/**
 * Render function
 */
function fh_seo_write_captions_render() {
	$settings = fh_seo_get_settings();

	?>
		<label>
			<input type='checkbox' class="input input-write-captions" name='fh_seo_settings[write_captions]' value='1' <?php checked( $settings['write_captions'] ); ?>>
			Caption images that don't have one
		</label>
	<?php
}

/**
 * Render function for the new Admin page. This controls the output of everything on the page.
 */
function fh_seo_options_page() {
	?>

	<div id="page-fh-seo-options" class="wrap page-fh-seo-options">
		<h1>Auto SEO</h1>

		<p>Automatically implement SEO best practices using the power of AI.</p>

		<form action='options.php' method='post'>

			<?php
			// Required WP functions so form submits correctly.
			settings_fields( 'fh_seo_plugin' );
			do_settings_sections( 'fh_seo_plugin' );
			submit_button();
			?>

		</form>

		<h2>Regenerate Images</h2>

		<p>This will go through all existing images and set their colors, focal point and missing alt text, using the settings above. It will only affect images that haven't been auto-SEO'd before, and never replaces existing alt text, captions or focal points.</p>

		<div class="fh-seo-progress-status">
			<div class="fh-seo-bar">
				<div class="fh-seo-progress"></div>
				<span class="fh-seo-percentage">0%</span>
			</div>

			<input type="button" data-total="<?php echo esc_attr( fh_seo_get_total_new_attachments() ); ?>" id="start-regenerate" class="button button-primary" value="Start regeneration">
		</div>

		<p class="fh-seo-log-text">Regeneration log. See your browsers console for more details.</p>

		<p class="fh-seo-stats">
			Total succeeded: <span class="total-success">0</span></br>
			Total failed: <span class="total-fail">0</span>
		</p>

		<div class="fh-seo-log"></div>

	</div>

	<?php
}
