<?php
/**
 * Azure functions.
 *
 * @package funkhaus-auto-seo
 */

/**
 * Azure Image Analysis API version. v3.1 and older were retired on 13 Sep 2026.
 * v4.0 (this one) and v3.2 are both scheduled to retire on 25 Sep 2028.
 */
define( 'FH_SEO_AZURE_API_VERSION', '2024-02-01' );

/**
 * Get azure endpoint for auto seo. A key only works with the endpoint of the resource it belongs to.
 *
 * @return string Endpoint without a trailing slash.
 */
function fh_seo_azure_endpoint() {
	$settings = fh_seo_get_settings();

	return untrailingslashit( $settings['endpoint'] );
}

/**
 * Get the URL of the image to send to Azure. Azure rejects files over 20MB, and doesn't need full resolution,
 * so use the large size when there is one. A brand new upload has no sizes yet, and falls back to the original.
 *
 * @param int $attachment_id Attachment ID.
 * @return string
 */
function fh_seo_azure_image_url( $attachment_id ) {
	$url = wp_get_attachment_image_url( $attachment_id, 'large' );

	return $url ? $url : wp_get_attachment_url( $attachment_id );
}

/**
 * Analyze an image with Azure Image Analysis 4.0, in a single request.
 * Azure bills each feature as its own transaction, so only ask for what's needed.
 *
 * @param int   $attachment_id Attachment ID.
 * @param array $features      Any of 'caption' and 'smartCrops' (the focal area).
 * @return object|WP_Error Decoded Azure response, or WP_Error on a network or API failure.
 */
function fh_seo_azure_analyze( $attachment_id, $features = array( 'caption', 'smartCrops' ) ) {
	$settings = fh_seo_get_settings();

	$url = add_query_arg(
		array(
			'api-version'             => FH_SEO_AZURE_API_VERSION,
			'features'                => implode( ',', $features ),
			'smartcrops-aspect-ratios' => '1.0',
			'language'                => 'en',
		),
		fh_seo_azure_endpoint() . '/computervision/imageanalysis:analyze'
	);

	$args = array(
		'timeout' => 30,
		'body'    => wp_json_encode( array( 'url' => fh_seo_azure_image_url( $attachment_id ) ) ),
		'headers' => array(
			'Content-Type'              => 'application/json',
			'Ocp-Apim-Subscription-Key' => $settings['api_key'],
		),
	);

	$response = wp_remote_post( $url, $args );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ) );

	if ( $code !== 200 || empty( $data ) ) {
		$message = $data->error->message ?? $data->message ?? 'Unexpected response from Azure.';

		return new WP_Error(
			'fh_seo_azure_error',
			$message,
			array(
				'status'      => $code,
				'retry_after' => (int) wp_remote_retrieve_header( $response, 'retry-after' ),
			)
		);
	}

	return $data;
}
