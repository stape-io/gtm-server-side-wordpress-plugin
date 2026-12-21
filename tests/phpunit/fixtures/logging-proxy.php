<?php
/**
 * An HTTP proxy stand-in: logs the first line of each request, such as
 * `CONNECT api.app.stape.io:443 HTTP/1.1`, to a file and answers 502.
 *
 * Usage: php logging-proxy.php <port> <log file>
 *
 * @package GTM_Server_Side
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
list( , $gtm_server_side_port, $gtm_server_side_log ) = $argv;
$gtm_server_side_server = stream_socket_server( 'tcp://127.0.0.1:' . $gtm_server_side_port );
while ( true ) {
	$gtm_server_side_client = @stream_socket_accept( $gtm_server_side_server, -1 );
	if ( ! $gtm_server_side_client ) {
		continue;
	}
	file_put_contents( $gtm_server_side_log, trim( (string) fgets( $gtm_server_side_client ) ) . "\n", FILE_APPEND );
	fwrite( $gtm_server_side_client, "HTTP/1.1 502 Bad Gateway\r\nContent-Length: 0\r\nConnection: close\r\n\r\n" );
	fclose( $gtm_server_side_client );
}
