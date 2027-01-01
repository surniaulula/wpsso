<?php
/*
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl.txt
 * Copyright 2019-2027 Jean-Sebastien Morisset (https://surniaulula.com/)
 */

if ( ! defined( 'ABSPATH' ) ) {

	die( 'These aren\'t the droids you\'re looking for.' );
}

if ( ! class_exists( 'SucomBitly' ) ) {

	class SucomBitly {

		private $access_token         = '';
		private $domain               = '';
		private $group_guid           = '';
		private $curl_connect_timeout = 10;	// CURLOPT_CONNECTTIMEOUT: The number of seconds to wait while trying to connect.
		private $curl_timeout         = 20;	// CURLOPT_TIMEOUT:        The maximum number of seconds to allow cURL functions to execute.
		private $curl_max_redirs      = 10;	// CURLOPT_MAXREDIRS:      The maximum amount of HTTP redirections to follow.

		private static $groups_api_url  = 'https://api-ssl.bitly.com/v4/groups';
		private static $shorten_api_url = 'https://api-ssl.bitly.com/v4/shorten';

		public function __construct( $access_token, $domain = '', $group_name = '' ) {

			$this->access_token = $access_token;
			$this->domain       = $domain;
			$this->group_guid   = $this->get_group_guid( $group_name );
		}

		public function get_group_guid( $group_name = '' ) {

			if ( '' === $group_name ) return '';

			$resp_data = $this->api_call( self::$groups_api_url );

			try {

				if ( isset( $resp_data->groups ) && is_array( $resp_data->groups ) ) {	// Empty is fine so long as it's an array().

					foreach ( $resp_data->groups as $group ) {

						if ( ! empty( $group->guid ) ) {	// Just in case.

							if ( isset( $group->name ) && $group->name === $group_name ) {

								return $group->guid;	// Return guid for the group name.
							}
						}
					}

					$error_msg = sprintf( __( '%1$s shortener API error: %2$s', 'wpsso' ), 'Bitly',
						sprintf( __( 'Group name "%s" not found in the Bitly API response data.', 'wpsso' ), $group_name ) );

					throw new WpssoErrorException( $error_msg );

				} else {

					$error_msg = sprintf( __( '%1$s shortener API error: %2$s', 'wpsso' ), 'Bitly',
						__( 'Groups property missing from the Bitly API response data.', 'wpsso' ) );

					throw new WpssoErrorException( $error_msg );
				}

			} catch ( WpssoErrorException $e ) {

				return $e->errorMessage();
			}
		}

		public function shorten( $long_url ) {

			if ( empty( $long_url ) ) return false;	// Nothing to shorten.

			$api_data = array( 'long_url' => (string) $long_url );

			if ( ! empty( $this->domain ) ) {

				$api_data[ 'domain' ] = (string) $this->domain;
			}

			if ( ! empty( $this->group_guid ) ) {

				$api_data[ 'group_guid' ] = (string) $this->group_guid;
			}

			$resp_data = $this->api_call( self::$shorten_api_url, $api_data );

			try {

				if ( ! empty( $resp_data->link ) && is_string( $resp_data->link ) ) {

					return $resp_data->link;

				} else {

					$error_msg = sprintf( __( '%1$s shortener API error: %2$s', 'wpsso' ), 'Bitly',
						__( 'Link property value is empty or not a string.', 'wpsso' ) );

					throw new WpssoErrorException( $error_msg );
				}

			} catch ( WpssoErrorException $e ) {

				return $e->errorMessage();
			}
		}

		private function api_call( $api_url, $api_data = array() ) {

			$api_data_enc = wp_json_encode( $api_data );

			$ch = curl_init();

			$curl_headers = array(
				'Content-Type: application/json',
				'Authorization: Bearer ' . $this->access_token,
				'Accept: application/json',
				'Expect:',	// Define and disable the "Expect: 100-continue" header.
			);

			if ( ! empty( $api_data ) ) {

				$curl_headers[] = 'Content-Length: ' . strlen( $api_data_enc );

				curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, 'POST' );
				curl_setopt( $ch, CURLOPT_POSTFIELDS, $api_data_enc );
			}

			curl_setopt( $ch, CURLOPT_HTTPHEADER, $curl_headers );
			curl_setopt( $ch, CURLOPT_URL, $api_url );
			curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
			curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, $this->curl_connect_timeout );
			curl_setopt( $ch, CURLOPT_TIMEOUT, $this->curl_timeout );

			/*
			 * When negotiating a TLS or SSL connection, the server sends a certificate indicating its identity. Curl
			 * verifies whether the certificate is authentic, i.e. that you can trust that the server is who the
			 * certificate says it is. This trust is based on a chain of digital signatures, rooted in certification
			 * authority (CA) certificates you supply. curl uses a default bundle of CA certificates (the path for that
			 * is determined at build time) and you can specify alternate certificates with the CURLOPT_CAINFO option
			 * or the CURLOPT_CAPATH option.
			 *
			 * See https://curl.haxx.se/libcurl/c/CURLOPT_SSL_VERIFYPEER.html
			 */
			curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, 1 );

			/*
			 * When CURLOPT_SSL_VERIFYHOST is 2, that certificate must indicate that the server is the server to which
			 * you meant to connect, or the connection fails. Simply put, it means it has to have the same name in the
			 * certificate as is in the URL you operate against.
			 *
			 * See https://curl.haxx.se/libcurl/c/CURLOPT_SSL_VERIFYHOST.html
			 */
			curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 2 );

			/*
			 * CURLOPT_FOLLOWLOCATION and CURLOPT_MAXREDIRS cannot be set when safe_mode or open_basedir are true.
			 */
			if ( ! ini_get( 'safe_mode' ) && ! ini_get( 'open_basedir' ) ) {

				curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 1 );
				curl_setopt( $ch, CURLOPT_MAXREDIRS, $this->curl_max_redirs );
			}

			$response    = curl_exec( $ch );
			$curl_errnum = curl_errno( $ch );
			$curl_errmsg = curl_error( $ch );	// See https://curl.se/libcurl/c/libcurl-errors.html.
			$http_code   = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );

			curl_close( $ch );

			$http_success_codes = array( 200, 201 );

			try {

				if ( ! empty( $curl_errnum ) ) {

					$error_msg = sprintf( __( '%1$s shortener API error: %2$s', 'wpsso' ), 'Bitly',
						$curl_errnum . ' ' . $curl_errmsg );

					throw new WpssoErrorException( $error_msg );

				} elseif ( ! in_array( $http_code, $http_success_codes ) ) {

					$resp_data  = json_decode( $response, $assoc = false );
					$json_error = '';

					if ( is_object( $resp_data ) ) {

						$json_error = trim( ( isset( $resp_data->message ) ? $resp_data->message : '' ) . ' ' .
							( isset( $resp_data->description ) ? $resp_data->description : '' ) );
					}

					if ( empty( $json_error ) ) {	// Fallback.

						$json_error = sprintf( __( 'JSON response decode error code %d.', 'wpsso' ), json_last_error() );
					}

					$error_msg = sprintf( __( '%1$s shortener API error: %2$s', 'wpsso' ), 'Bitly', $json_error );

					throw new WpssoErrorException( $error_msg );

				} else {

					$resp_data = json_decode( $response, $assoc = false );

					if ( null === $resp_data ) {

						$error_msg = sprintf( __( '%1$s shortener API error: %2$s', 'wpsso' ), 'Bitly',
							sprintf( __( 'JSON response decode error code %d.', 'wpsso' ), json_last_error() ) );

						throw new WpssoErrorException( $error_msg );

					} else {

						return $resp_data;
					}
				}

			} catch ( WpssoErrorException $e ) {

				return $e->errorMessage();
			}
		}
	}
}
