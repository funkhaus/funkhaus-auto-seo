<?php
/**
 * Utility functions.
 *
 * @package funkhaus-auto-seo
 */

/**
 * Convert a file extension on any string (path or URL)
 *
 * @param string $string        File name string.
 * @param string $new_extension New file extension to replace with.
 *
 * @return string New stirng with the extension replace
 */
function fh_seo_replace_extension( $string, $new_extension = '.jpg' ) {
	// Do nothing if no extension found
	$contains_period = strpos( $string, '.' );
	if ( $contains_period === false ) {
		return $string;
	}

	// Replace everything after last period
	return preg_replace( '/\.[^.]+$/', $new_extension, $string );
}

/**
 * Conditional to check if a PNG has a transparent pixel in it.
 *
 * @see https://stackoverflow.com/a/54827140/503546
 *
 * @param GdImage|resource $image Image resource.
 *
 * @return bool True of has a transparent PNG in it.
 * @throws \InvalidArgumentException If $image is not gd image throws the error.
 */
function fh_seo_image_has_transparency( $image ) {
	if ( ! is_gd_image( $image ) ) {
		throw new \InvalidArgumentException(
			'Image resource expected. Got: ' . gettype( $image )
		);
	}

	$shrink_factor        = 64.0;
	$min_square_to_shrink = 64.0 * 64.0;

	$width  = imagesx( $image );
	$height = imagesy( $image );
	$square = $width * $height;

	if ( $square <= $min_square_to_shrink ) {
		$thumb        = $image;
		$thumb_width  = $width;
		$thumb_height = $height;
	} else {
		$thumb_square = $square / $shrink_factor;
		$thumb_width  = (int) round( $width / sqrt( $shrink_factor ) );
		if ( $thumb_width < 1 ) {
			$thumb_width = 1;
		}

		$thumb_height = (int) round( $thumb_square / $thumb_width );
		$thumb        = imagecreatetruecolor( $thumb_width, $thumb_height );
		imagealphablending( $thumb, false );
		imagecopyresized(
			$thumb,
			$image,
			0,
			0,
			0,
			0,
			$thumb_width,
			$thumb_height,
			$width,
			$height
		);
	}

	for ( $i = 0; $i < $thumb_width; $i++ ) {
		for ( $j = 0; $j < $thumb_height; $j++ ) {
			if ( imagecolorat( $thumb, $i, $j ) & 0x7f000000 ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Returns the total attachments that haven't been auto-seo'd before
 */
function fh_seo_get_total_new_attachments() {
	$args  = array(
		'post_status'    => 'any',
		'post_type'      => 'attachment',
		'post_mime_type' => array( 'image/jpeg', 'image/gif', 'image/png' ),
		'posts_per_page' => 1,
		'meta_query'     => array(
			array(
				'key'     => 'fh_seo_timestamp',
				'compare' => 'NOT EXISTS',
			),
		),
	);
	$query = new WP_Query( $args );

	return $query->found_posts;
}

/**
 * Get the path of an image file that's safe to load into memory, for the color and blurhash steps.
 * Neither needs full resolution, so use the large size when there is one. A brand new upload has no sizes yet,
 * and falls back to the original, unless it's missing or so big that decoding it could exhaust PHP's memory.
 *
 * @param int $attachment_id Attachment ID.
 * @return string File path, or an empty string when there's nothing safe to load.
 */
function fh_seo_local_image_path( $attachment_id ) {
	$large = image_get_intermediate_size( $attachment_id, 'large' );
	if ( ! empty( $large['path'] ) ) {
		$uploads = wp_get_upload_dir();
		$path    = trailingslashit( $uploads['basedir'] ) . $large['path'];

		if ( file_exists( $path ) ) {
			return $path;
		}
	}

	$original = get_attached_file( $attachment_id );
	if ( ! $original || ! file_exists( $original ) ) {
		return '';
	}

	// Only reads the file header. A decoded image needs around 5 bytes of memory per pixel.
	$size = wp_getimagesize( $original );
	if ( empty( $size[0] ) || empty( $size[1] ) ) {
		return '';
	}

	/**
	 * Filters the largest original, in pixels, that will be loaded into memory.
	 *
	 * @param int $max_pixels Defaults to 30 megapixels.
	 */
	$max_pixels = apply_filters( 'fh_seo_max_local_pixels', 30000000 );

	return $size[0] * $size[1] > $max_pixels ? '' : $original;
}

/**
 * Run one of the local image steps (color, blurhash), so that a file it can't handle doesn't stop everything else.
 *
 * @param callable $callback      Function that takes the attachment ID.
 * @param int      $attachment_id Attachment ID.
 * @return mixed The callback's result, or false if it threw.
 */
function fh_seo_run_local_step( $callback, $attachment_id ) {
	try {
		return call_user_func( $callback, $attachment_id );
	} catch ( Throwable $e ) {
		error_log( 'Auto SEO: attachment ' . $attachment_id . ' failed in ' . $callback . ' - ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

		return false;
	}
}

/**
 * Default plugin settings.
 *
 * @return array
 */
function fh_seo_default_settings() {
	return array(
		'api_key'          => '',
		'endpoint'         => 'https://auto-seo.cognitiveservices.azure.com',
		'set_focal_points' => true,
		'rename_files'     => false,
		'write_captions'   => false,
	);
}

/**
 * Get the plugin settings, with defaults filled in for anything not saved yet.
 *
 * @return array
 */
function fh_seo_get_settings() {
	$settings = wp_parse_args( (array) get_option( 'fh_seo_settings', array() ), fh_seo_default_settings() );

	// An emptied endpoint field falls back to the default.
	if ( empty( $settings['endpoint'] ) ) {
		$settings['endpoint'] = fh_seo_default_settings()['endpoint'];
	}

	return $settings;
}
