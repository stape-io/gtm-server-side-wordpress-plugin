<?php
/**
 * Local servers for the tests.
 *
 * @package GTM_Server_Side
 */

trait Local_Server {

	/**
	 * Starts a command that serves on a free local port, and waits until it listens.
	 *
	 * @param string[] $command The command, with `%port%` for the port.
	 * @return array{0: resource, 1: int} The process and its port.
	 */
	private static function start_server( array $command ) {
		$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
		$port   = (int) substr( strrchr( stream_socket_get_name( $socket, false ), ':' ), 1 );
		fclose( $socket );

		$server = proc_open(
			str_replace( '%port%', (string) $port, $command ),
			array(
				1 => array( 'file', '/dev/null', 'w' ),
				2 => array( 'file', '/dev/null', 'w' ),
			),
			$pipes
		);
		for ( $tries = 0; $tries < 50 && ! @fsockopen( '127.0.0.1', $port ); $tries++ ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			usleep( 100000 );
		}
		return array( $server, $port );
	}
}
