<?php
/**
 * A Stape API stand-in over HTTPS, with a self-signed certificate for
 * api.app.stape.io that it writes to a file, so a test can trust it as its CA
 * bundle. Answers each custom-loader request with a loader named after the
 * request's Web GTM ID.
 *
 * Usage: php self-signed-stape-api.php <port> <certificate file>
 *
 * @package GTM_Server_Side
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
list( , $gtm_server_side_port, $gtm_server_side_cert ) = $argv;

$gtm_server_side_config = tempnam( sys_get_temp_dir(), 'cnf' );
file_put_contents( $gtm_server_side_config, "[req]\ndistinguished_name=dn\n[dn]\n[v3]\nsubjectAltName=DNS:api.app.stape.io\nbasicConstraints=CA:TRUE\n" );
$gtm_server_side_options = array(
	'config'          => $gtm_server_side_config,
	'x509_extensions' => 'v3',
	'digest_alg'      => 'sha256',
);
$gtm_server_side_key     = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
$gtm_server_side_csr     = openssl_csr_new( array( 'commonName' => 'api.app.stape.io' ), $gtm_server_side_key, $gtm_server_side_options );
$gtm_server_side_x509    = openssl_csr_sign( $gtm_server_side_csr, null, $gtm_server_side_key, 1, $gtm_server_side_options );
openssl_x509_export( $gtm_server_side_x509, $gtm_server_side_pem );
openssl_pkey_export( $gtm_server_side_key, $gtm_server_side_key_pem, null, $gtm_server_side_options );
file_put_contents( $gtm_server_side_cert, $gtm_server_side_pem );
file_put_contents( $gtm_server_side_cert . '.key', $gtm_server_side_pem . $gtm_server_side_key_pem );

$gtm_server_side_server = stream_socket_server(
	'ssl://127.0.0.1:' . $gtm_server_side_port,
	$gtm_server_side_errno,
	$gtm_server_side_errstr,
	STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
	stream_context_create( array( 'ssl' => array( 'local_cert' => $gtm_server_side_cert . '.key' ) ) )
);
while ( true ) {
	// A client that rejects the certificate ends the handshake: wait for the next one.
	$gtm_server_side_client = @stream_socket_accept( $gtm_server_side_server, -1 );
	if ( ! $gtm_server_side_client ) {
		continue;
	}
	$gtm_server_side_length = 0;
	while ( "\r\n" !== ( $gtm_server_side_line = (string) fgets( $gtm_server_side_client ) ) && '' !== $gtm_server_side_line ) {
		if ( 0 === stripos( $gtm_server_side_line, 'Content-Length:' ) ) {
			$gtm_server_side_length = (int) trim( substr( $gtm_server_side_line, 15 ) );
		}
	}
	$gtm_server_side_request = json_decode( $gtm_server_side_length ? (string) fread( $gtm_server_side_client, $gtm_server_side_length ) : '{}', true );
	$gtm_server_side_body    = json_encode( array( 'body' => array( 'jsCode' => 'loader of ' . ( $gtm_server_side_request['webGtmId'] ?? '' ) ) ) );
	fwrite( $gtm_server_side_client, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: " . strlen( $gtm_server_side_body ) . "\r\nConnection: close\r\n\r\n" . $gtm_server_side_body );
	fclose( $gtm_server_side_client );
}
