<?php
/**
 * Router for PHP's built-in server: a Stape API stand-in that takes one
 * second to answer each custom-loader request, with a loader named after the
 * request's Web GTM ID.
 *
 * @package GTM_Server_Side
 */

sleep( 1 );

$gtm_server_side_request = json_decode( (string) file_get_contents( 'php://input' ), true );

header( 'Content-Type: application/json' );
echo json_encode( array( 'body' => array( 'jsCode' => 'loader of ' . ( $gtm_server_side_request['webGtmId'] ?? '' ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
