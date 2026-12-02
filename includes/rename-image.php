<?php
/**
 * Rename image functions.
 *
 * @package funkhaus-auto-seo
 */

/**
 * Required for file renaming to work WordPress
 */
require_once ABSPATH . 'wp-admin/includes/image.php';

/**
 * Don't let Azure guess the gender of people in an image.
 * Azure's own gender-neutral option replaces inside words too ("many buildings" becomes "persony buildings").
 *
 * @param string $caption Caption from Azure.
 *
 * @return string
 */
function fh_seo_neutralize_caption( $caption ) {
	$replacements = array(
		'/\b(man|woman|gentleman|lady)\b/i'    => 'person',
		'/\b(men|women|gentlemen|ladies)\b/i'  => 'people',
		'/\b(boy|girl)\b/i'                    => 'child',
		'/\b(boys|girls)\b/i'                  => 'children',
		'/\b(his|her)\b/i'                     => 'their',
		'/\b(himself|herself)\b/i'             => 'themselves',
	);

	return preg_replace( array_keys( $replacements ), array_values( $replacements ), $caption );
}

/**
 * Build the description of an image from Azure's caption, prefixed with the title of the post it's attached to.
 * e.g. "OCVIBE: A group of people walking on a street".
 *
 * @param int    $attachment_id The WP post_id for the attachment.
 * @param object $azure_data    Response from fh_seo_azure_analyze().
 *
 * @return string Empty if Azure had no caption, or wasn't confident enough in it.
 */
function fh_seo_attachment_description( $attachment_id, $azure_data ) {
	$caption    = trim( $azure_data->captionResult->text ?? '' );
	$confidence = (float) ( $azure_data->captionResult->confidence ?? 0 );

	/**
	 * Filters the minimum confidence (0-1) Azure must have in a caption before it's used.
	 *
	 * @param float $min_confidence Default 0.5.
	 */
	$min_confidence = apply_filters( 'fh_seo_caption_min_confidence', 0.5 );

	if ( $caption === '' || $confidence < $min_confidence ) {
		return '';
	}

	$description = ucfirst( fh_seo_neutralize_caption( $caption ) );

	// Add context from the post this image was uploaded to.
	$parent_id = wp_get_post_parent_id( $attachment_id );
	if ( $parent_id && get_post_type( $parent_id ) !== 'attachment' ) {
		$title = wp_strip_all_tags( html_entity_decode( get_the_title( $parent_id ), ENT_QUOTES, 'UTF-8' ) );

		// Remove invisible characters (zero-width spaces etc.) that get pasted into titles
		$title = trim( preg_replace( '/[\x{00AD}\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $title ) );

		if ( $title !== '' ) {
			$description = $title . ': ' . $description;
		}
	}

	return $description;
}

/**
 * Should Azure be asked to caption an image? Only when something will be written from it.
 *
 * @param int $attachment_id The WP post_id for the attachment.
 *
 * @return bool
 */
function fh_seo_attachment_needs_description( $attachment_id ) {
	$settings = fh_seo_get_settings();

	if ( $settings['rename_files'] ) {
		return true;
	}

	if ( $settings['write_captions'] && trim( (string) get_post_field( 'post_excerpt', $attachment_id ) ) === '' ) {
		return true;
	}

	return trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) === '';
}

/**
 * Sets the alt text of an image. Optionally (see plugin settings) also captions and renames it.
 * Existing alt text and captions are never overwritten.
 *
 * @param int    $attachment_id The WP post_id for the attachment.
 * @param object $azure_data    Response from fh_seo_azure_analyze().
 *
 * @return int|bool The ID of the attachment on success. False if nothing was updated.
 */
function fh_seo_attachment_set_name_and_caption( $attachment_id, $azure_data ) {
	$settings    = fh_seo_get_settings();
	$description = fh_seo_attachment_description( $attachment_id, $azure_data );

	if ( $description === '' ) {
		return false;
	}

	$updated = false;

	// Add alt text
	if ( trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) === '' ) {
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $description );
		$updated = true;
	}

	// Add caption
	if ( $settings['write_captions'] && trim( (string) get_post_field( 'post_excerpt', $attachment_id ) ) === '' ) {
		wp_update_post(
			array(
				'ID'           => $attachment_id,
				'post_excerpt' => $description . '.',
			)
		);
		$updated = true;
	}

	// Rename file (this will santize the filename too)
	if ( $settings['rename_files'] ) {
		fh_seo_attachment_rename( $attachment_id, strtolower( $description ) );
		$updated = true;
	}

	return $updated ? $attachment_id : false;
}

/**
 * Renames a file. Will also regenerate all the thumbnails that go with the file.
 *
 * @SEE https://stackoverflow.com/questions/64990515/wordpress-rename-attachment-file-with-working-thumbnails
 *
 * @param string $post_id  The WordPress post_id for the attachment.
 * @param string $filename The filename (without extension) that you want to rename to.
 */
function fh_seo_attachment_rename( $post_id, $filename ) {

	// Get path info of orginal file
	$og_url    = wp_get_attachment_url( $post_id );
	$og_path   = get_attached_file( $post_id );
	$path_info = pathinfo( $og_path );
	$og_meta   = get_post_meta( $post_id, '_wp_attachment_metadata', true );

	// Santize filename
	$safe_filename = wp_unique_filename( $path_info['dirname'], $filename . '.' . $path_info['extension'] );

	// Build out path to new file
	$new_path = $path_info['dirname'] . '/' . $safe_filename;

	// Rename the file in the file system
	rename( $og_path, $new_path );

	// Delete old image sizes if we have them
	if ( ! empty( $og_meta ) ) {
		fh_seo_delete_attachment_files( $post_id );
	}

	// Now save new path to file in WP
	update_attached_file( $post_id, $new_path );

	// Register filter to update metadata
	$new_data = wp_generate_attachment_metadata( $post_id, $new_path );

	// phpcs:disable WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
	$current_error_reporting = error_reporting();
	error_reporting( $current_error_reporting & ~E_WARNING );
	add_filter(
		'wp_update_attachment_metadata',
		function( $data, $post_id ) use ( $new_data, $current_error_reporting ) {
			error_reporting( $current_error_reporting );
			return $new_data;
		},
		10,
		2
	);
	// phpcs:enable
}

/**
 * Delete all old image files, if they aren't used post_content anywhere.
 * The dont-delete check isn't perfect, it will give a lot of false postives (keeping more files than it should), but it's best I could come up with.
 *
 * @SEE https://github.com/WordPress/WordPress/blob/f4cda1b62ffca52115e4b04d9d75047060d69e68/wp-includes/post.php#L5983
 *
 * @param string $post_id The WordPress post_id for the attachment.
 */
function fh_seo_delete_attachment_files( $post_id ) {

	$meta         = wp_get_attachment_metadata( $post_id );
	$backup_sizes = get_post_meta( $post_id, '_wp_attachment_backup_sizes', true );
	$file         = get_attached_file( $post_id );
	$url          = wp_get_attachment_url( $post_id );

	// Check if image is used in a post somehwere
	$url_without_extension = fh_seo_replace_extension( $url, '' );
	$args                  = array(
		's'              => $url_without_extension,
		'posts_per_page' => 1,
		'post_type'      => 'any',
		'fields'         => 'ids',
	);
	$found                 = get_posts( $args );

	if ( empty( $found ) ) {
		return wp_delete_attachment_files( $post_id, $meta, $backup_sizes, $file );
	}
}
