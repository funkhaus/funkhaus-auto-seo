<?php
/**
 * Focal point functions
 *
 * @package funkhaus-auto-seo
 */

/**
 * Should Azure be asked for the focal point of an image?
 * Never replace a focal point that's already set, it may have been placed by hand.
 *
 * @param int $attachment_id Attachment ID.
 *
 * @return bool
 */
function fh_seo_attachment_needs_focal_point( $attachment_id ) {
	$settings = fh_seo_get_settings();

	if ( ! $settings['set_focal_points'] ) {
		return false;
	}

	return get_post_meta( $attachment_id, 'focal_point_x', true ) === '' || get_post_meta( $attachment_id, 'focal_point_y', true ) === '';
}

/**
 * Save the focal point of an image, taken from the centre of Azure's smart crop. Existing focal points are kept.
 *
 * @param int    $attachment_id Attachment ID.
 * @param object $azure_data    Response from fh_seo_azure_analyze().
 *
 * @return int|bool The attachment ID on success. False if not needed, or Azure returned no focal area.
 */
function fh_seo_attachment_set_focal_point( $attachment_id, $azure_data ) {

	if ( ! fh_seo_attachment_needs_focal_point( $attachment_id ) ) {
		return false;
	}

	$box = $azure_data->smartCropsResult->values[0]->boundingBox ?? null;

	// Abort if no data from Azure.
	if ( empty( $box ) || empty( $azure_data->metadata->width ) || empty( $azure_data->metadata->height ) ) {
		return false;
	}

	// Get middle of focal point as pixels.
	$x_pixel = $box->x + ( $box->w / 2 );
	$y_pixel = $box->y + ( $box->h / 2 );

	// Convert to percentage positions.
	$x_percentage = round( $x_pixel / $azure_data->metadata->width * 100, 2 );
	$y_percentage = round( $y_pixel / $azure_data->metadata->height * 100, 2 );

	// Save to ACF or regular meta field.
	if ( class_exists( 'ACF' ) ) {
		update_field( 'focal_point_x', $x_percentage, $attachment_id );
		update_field( 'focal_point_y', $y_percentage, $attachment_id );
	} else {
		update_post_meta( $attachment_id, 'focal_point_x', $x_percentage );
		update_post_meta( $attachment_id, 'focal_point_y', $y_percentage );
	}

	return $attachment_id;
}
