<?php
/**
 * Address helpers.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small helpers for comparing and resolving addresses.
 */
class Amplify_Site_Check_Urls {

	/**
	 * File extensions that are never HTML pages.
	 *
	 * @var string[]
	 */
	private static $non_html = array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif', 'ico', 'css', 'js', 'mjs', 'pdf', 'zip', 'gz', 'mp4', 'mp3', 'webm', 'woff', 'woff2', 'ttf', 'eot', 'json', 'xml', 'txt', 'rss', 'atom', 'map' );

	/**
	 * Collapse runs of whitespace into one space and trim.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	public static function collapse( $value ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $value ) );
	}

	/**
	 * Parse an http(s) address. Returns null for anything else.
	 *
	 * @param string $value Address.
	 * @return array|null
	 */
	public static function parse( $value ) {
		$parts = wp_parse_url( (string) $value );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return null;
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return null;
		}
		$parts['scheme'] = $scheme;
		$parts['host']   = strtolower( $parts['host'] );
		return $parts;
	}

	/**
	 * Host used to decide "this site", ignoring a leading www.
	 *
	 * @param string $host Host name.
	 * @return string
	 */
	public static function site_host( $host ) {
		return (string) preg_replace( '/^www\./', '', strtolower( (string) $host ) );
	}

	/**
	 * Whether two addresses are on the same site (same host, www ignored).
	 *
	 * @param string $a First address.
	 * @param string $b Second address.
	 * @return bool
	 */
	public static function same_site( $a, $b ) {
		$left  = self::parse( $a );
		$right = self::parse( $b );
		if ( ! $left || ! $right ) {
			return false;
		}
		$left_port  = isset( $left['port'] ) ? (int) $left['port'] : 0;
		$right_port = isset( $right['port'] ) ? (int) $right['port'] : 0;
		return self::site_host( $left['host'] ) === self::site_host( $right['host'] ) && $left_port === $right_port;
	}

	/**
	 * Key used to tell whether two addresses are the same page.
	 *
	 * @param string $value Address.
	 * @return string
	 */
	public static function dedupe_key( $value ) {
		$parts = self::parse( $value );
		if ( ! $parts ) {
			return (string) $value;
		}
		$path = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';
		if ( '' === $path ) {
			$path = '/';
		}
		$query = '';
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $params );
			foreach ( array_keys( $params ) as $key ) {
				$lower = strtolower( (string) $key );
				if ( 0 === strpos( $lower, 'utm_' ) || in_array( $lower, array( 'fbclid', 'gclid', 'mc_cid', 'mc_eid', 'igshid' ), true ) ) {
					unset( $params[ $key ] );
				}
			}
			ksort( $params );
			$query = http_build_query( $params );
		}
		$port = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return $parts['scheme'] . '://' . self::site_host( $parts['host'] ) . $port . $path . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * Whether the address looks like it could be an HTML page.
	 *
	 * @param string $value Address.
	 * @return bool
	 */
	public static function looks_like_html( $value ) {
		$parts = self::parse( $value );
		if ( ! $parts ) {
			return false;
		}
		if ( ! empty( $parts['query'] ) ) {
			return false;
		}
		$path = isset( $parts['path'] ) ? strtolower( $parts['path'] ) : '/';
		if ( false !== strpos( $path, '/wp-admin' ) || false !== strpos( $path, '/wp-login.php' ) || false !== strpos( $path, '/wp-json' ) || false !== strpos( $path, '/feed' ) ) {
			return false;
		}
		if ( preg_match( '/\.([a-z0-9]+)$/', $path, $match ) ) {
			return ! in_array( $match[1], self::$non_html, true );
		}
		return true;
	}

	/**
	 * Resolve a link or image reference against the page address.
	 * Returns null for fragments, mailto, tel, javascript, data and blob references.
	 *
	 * @param string      $from Page address.
	 * @param string|null $raw  Reference as written in the HTML.
	 * @return string|null
	 */
	public static function resolve( $from, $raw ) {
		if ( null === $raw ) {
			return null;
		}
		$trimmed = trim( (string) $raw );
		if ( '' === $trimmed || '#' === $trimmed[0] ) {
			return null;
		}
		if ( preg_match( '/^(mailto|tel|sms|javascript|data|blob):/i', $trimmed ) ) {
			return null;
		}
		$hash = strpos( $trimmed, '#' );
		if ( false !== $hash ) {
			$trimmed = substr( $trimmed, 0, $hash );
		}
		if ( 0 === strpos( $trimmed, '//' ) ) {
			$base    = self::parse( $from );
			$trimmed = ( $base ? $base['scheme'] : 'https' ) . ':' . $trimmed;
		}
		$absolute = WP_Http::make_absolute_url( $trimmed, $from );
		$parts    = self::parse( $absolute );
		if ( ! $parts ) {
			return null;
		}
		return $absolute;
	}

	/**
	 * First address in a srcset attribute.
	 *
	 * @param string|null $srcset Attribute value.
	 * @return string|null
	 */
	public static function first_srcset_url( $srcset ) {
		if ( null === $srcset || '' === trim( $srcset ) ) {
			return null;
		}
		$first = trim( (string) strtok( $srcset, ',' ) );
		if ( '' === $first ) {
			return null;
		}
		$pieces = preg_split( '/\s+/', $first );
		return ! empty( $pieces[0] ) ? $pieces[0] : null;
	}

	/**
	 * Short form of an address for display: host and path.
	 *
	 * @param string $value Address.
	 * @return string
	 */
	public static function display( $value ) {
		$parts = self::parse( $value );
		if ( ! $parts ) {
			return (string) $value;
		}
		$port = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		$out  = $parts['host'] . $port . ( '/' === $path ? '' : $path );
		if ( ! empty( $parts['query'] ) ) {
			$out .= '?' . $parts['query'];
		}
		return $out;
	}
}
