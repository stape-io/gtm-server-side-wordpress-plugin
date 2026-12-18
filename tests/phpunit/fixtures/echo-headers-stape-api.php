<?php
/**
 * Router for PHP's built-in server: a Stape API stand-in that answers with a
 * loader made of the request's Cookie and X-Proxy-Auth headers.
 *
 * @package GTM_Server_Side
 */

header( 'Content-Type: application/json' );
echo json_encode( array( 'body' => array( 'jsCode' => ( $_SERVER['HTTP_COOKIE'] ?? '' ) . ' | ' . ( $_SERVER['HTTP_X_PROXY_AUTH'] ?? '' ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode, WordPress.Security.ValidatedSanitizedInput
