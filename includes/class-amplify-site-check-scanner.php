<?php
/**
 * Reads the site's own published pages and checks their links and images.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crawler. Every request goes through wp_safe_remote_request() with a timeout,
 * and pages are only read from this site's own host.
 */
class Amplify_Site_Check_Scanner {

	/**
	 * Requests left in this scan.
	 *
	 * @var int
	 */
	private $remaining = Amplify_Site_Check_Checks::MAX_REQUESTS;

	/**
	 * Time after which no new request starts.
	 *
	 * @var float
	 */
	private $deadline = 0.0;

	/**
	 * Home page address.
	 *
	 * @var string
	 */
	private $home = '';

	/**
	 * Run a scan.
	 *
	 * @param array $options { check_external: bool }.
	 * @return array Crawl result for Amplify_Site_Check_Analyzer::analyze().
	 * @throws Amplify_Site_Check_Scan_Exception When the home page cannot be read.
	 */
	public function crawl( array $options = array() ) {
		$check_external = ! empty( $options['check_external'] );
		$this->deadline = microtime( true ) + Amplify_Site_Check_Checks::SCAN_DEADLINE;
		$this->home     = home_url( '/' );

		$max_pages = Amplify_Site_Check_Checks::MAX_PAGES;
		$notes     = array();
		$truncated = false;
		$pages     = array();
		$seen      = array();
		$queue     = array();
		$queued    = array();

		$homepage = $this->fetch( $this->home, 'GET', true, false );
		$origin   = $homepage['final_url'];
		$pages[]  = $this->to_page( $homepage );
		$seen[ Amplify_Site_Check_Urls::dedupe_key( $origin ) ]   = true;
		$queued[ Amplify_Site_Check_Urls::dedupe_key( $origin ) ] = true;

		$consider = function ( $candidate ) use ( $origin, $max_pages, &$pages, &$queue, &$queued, &$seen, &$truncated ) {
			if ( ! $candidate || ! Amplify_Site_Check_Urls::same_site( $origin, $candidate ) || ! Amplify_Site_Check_Urls::looks_like_html( $candidate ) ) {
				return;
			}
			$key = Amplify_Site_Check_Urls::dedupe_key( $candidate );
			if ( isset( $queued[ $key ] ) || isset( $seen[ $key ] ) ) {
				return;
			}
			if ( count( $pages ) + count( $queue ) >= $max_pages ) {
				$truncated = true;
				return;
			}
			$queued[ $key ] = true;
			$queue[]        = $candidate;
		};

		$discover = function ( $html, $page_url ) use ( $consider ) {
			$doc = Amplify_Site_Check_Parser::parse( $html, $page_url );
			foreach ( $doc['links'] as $link ) {
				$consider( Amplify_Site_Check_Urls::resolve( $page_url, $link['href'] ) );
			}
		};

		if ( $this->is_html( $homepage['content_type'], $homepage['body'] ) && $homepage['status'] >= 200 && $homepage['status'] < 300 ) {
			$discover( $homepage['body'], $origin );
		}

		// The same list the WordPress sitemap is built from: published, public pages, then recent posts.
		foreach ( $this->published_urls() as $url ) {
			$consider( $url );
		}

		$stopped_for_budget = false;
		$page_count         = count( $pages );
		while ( ! empty( $queue ) && $page_count < $max_pages ) {
			if ( $this->remaining <= Amplify_Site_Check_Checks::RESOURCE_RESERVE || microtime( true ) > $this->deadline - 8 ) {
				$stopped_for_budget = true;
				break;
			}
			$next = array_shift( $queue );
			try {
				$document = $this->fetch( $next, 'GET', true, false );
				$key      = Amplify_Site_Check_Urls::dedupe_key( $document['final_url'] );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				// A page that redirected to another site is not one of this site's pages.
				if ( ! Amplify_Site_Check_Urls::same_site( $origin, $document['final_url'] ) ) {
					continue;
				}
				$pages[] = $this->to_page( $document );
				++$page_count;
				if ( $document['status'] >= 200 && $document['status'] < 300 && $this->is_html( $document['content_type'], $document['body'] ) ) {
					$discover( $document['body'], $document['final_url'] );
				}
			} catch ( Amplify_Site_Check_Budget_Exception $e ) {
				$stopped_for_budget = true;
				array_unshift( $queue, $next );
				break;
			} catch ( Amplify_Site_Check_Scan_Exception $e ) {
				/* translators: 1: page address, 2: reason. */
				$notes[] = sprintf( __( 'Skipped %1$s. %2$s', 'amplify-site-check' ), $next, $e->getMessage() );
			}
		}
		if ( ! empty( $queue ) ) {
			$truncated = true;
		}
		if ( $stopped_for_budget && ! empty( $queue ) ) {
			$notes[] = sprintf(
				/* translators: 1: number of pages read, 2: number of pages left. */
				_n( 'Read %1$d page and left %2$d for a later scan, to keep the scan short.', 'Read %1$d pages and left %2$d for a later scan, to keep the scan short.', count( $pages ), 'amplify-site-check' ),
				count( $pages ),
				count( $queue )
			);
		}

		// Links and images to request.
		$candidates     = array();
		$skipped_remote = 0;
		foreach ( $pages as $page ) {
			if ( $page['status'] < 200 || $page['status'] >= 300 || '' === $page['html'] || ! $this->is_html( $page['content_type'], $page['html'] ) ) {
				continue;
			}
			$doc      = Amplify_Site_Check_Parser::parse( $page['html'], $page['url'] );
			$remember = function ( $url, $kind, $rank ) use ( &$candidates, &$seen, &$skipped_remote, $page, $origin, $check_external ) {
				$key = Amplify_Site_Check_Urls::dedupe_key( $url );
				if ( isset( $seen[ $key ] ) ) {
					return;
				}
				if ( ! $check_external && ! Amplify_Site_Check_Urls::same_site( $origin, $url ) ) {
					++$skipped_remote;
					return;
				}
				if ( isset( $candidates[ $key ] ) ) {
					if ( ! in_array( $page['url'], $candidates[ $key ]['from'], true ) ) {
						$candidates[ $key ]['from'][] = $page['url'];
					}
					$candidates[ $key ]['rank'] = min( $candidates[ $key ]['rank'], $rank );
					if ( 'image' === $kind ) {
						$candidates[ $key ]['kind'] = 'image';
					}
					return;
				}
				$candidates[ $key ] = array(
					'url'  => $url,
					'from' => array( $page['url'] ),
					'kind' => $kind,
					'rank' => $rank,
				);
			};
			foreach ( $doc['images'] as $image ) {
				if ( $image['src'] ) {
					$remember( $image['src'], 'image', Amplify_Site_Check_Urls::same_site( $origin, $image['src'] ) ? 0 : 2 );
				}
			}
			foreach ( $doc['links'] as $link ) {
				$target = Amplify_Site_Check_Urls::resolve( $page['url'], $link['href'] );
				if ( $target ) {
					$remember( $target, 'link', Amplify_Site_Check_Urls::same_site( $origin, $target ) ? 1 : 3 );
				}
			}
		}

		$ordered = array_values( $candidates );
		usort(
			$ordered,
			static function ( $a, $b ) {
				if ( $a['rank'] !== $b['rank'] ) {
					return $a['rank'] - $b['rank'];
				}
				return strcmp( $a['url'], $b['url'] );
			}
		);
		$max_checks = Amplify_Site_Check_Checks::MAX_RESOURCE_CHECKS;
		if ( count( $ordered ) > $max_checks ) {
			$truncated = true;
			$notes[]   = sprintf(
				/* translators: 1: number checked, 2: number left. */
				__( 'Checked %1$d links and images and left %2$d for a later scan.', 'amplify-site-check' ),
				$max_checks,
				count( $ordered ) - $max_checks
			);
		}

		$resources      = array();
		$checked        = 0;
		$unchecked      = 0;
		$budget_skipped = 0;
		$unreachable    = false;
		foreach ( array_slice( $ordered, 0, $max_checks ) as $candidate ) {
			$entry = array(
				'url'       => $candidate['url'],
				'from'      => $candidate['from'],
				'kind'      => $candidate['kind'],
				'status'    => null,
				'unchecked' => true,
			);
			try {
				$document = $this->fetch( $candidate['url'], 'HEAD', false, $check_external );
				if ( in_array( $document['status'], array( 400, 403, 405, 501 ), true ) ) {
					$document = $this->fetch( $candidate['url'], 'GET', false, $check_external );
				}
				$entry['status']    = $document['status'];
				$entry['unchecked'] = 'unchecked' === self::classify( $document['status'] );
			} catch ( Amplify_Site_Check_Budget_Exception $e ) {
				++$budget_skipped;
			} catch ( Amplify_Site_Check_Scan_Exception $e ) {
				$unreachable = true;
			}
			if ( $entry['unchecked'] ) {
				++$unchecked;
			} else {
				++$checked;
			}
			$resources[] = $entry;
		}

		if ( $budget_skipped > 0 ) {
			$truncated = true;
			$notes[]   = sprintf(
				/* translators: %d: number of links and images. */
				_n( '%d link or image was not checked, to keep the scan short. It was not marked as broken.', '%d links and images were not checked, to keep the scan short. They were not marked as broken.', $budget_skipped, 'amplify-site-check' ),
				$budget_skipped
			);
		}
		if ( $unreachable ) {
			$notes[] = __( 'Some links could not be checked because they did not answer or are not public. They were not marked as broken.', 'amplify-site-check' );
		}
		if ( $skipped_remote > 0 ) {
			$notes[] = __( 'Links and images on other sites were not checked. Tick “Also check links to other sites” to include them.', 'amplify-site-check' );
		}
		if ( count( $pages ) >= $max_pages && $truncated ) {
			/* translators: %d: page limit. */
			$notes[] = sprintf( __( 'Stopped after %d pages.', 'amplify-site-check' ), $max_pages );
		}

		return array(
			'site_url'            => $this->home,
			'fetched_url'         => $origin,
			'pages'               => $pages,
			'resources'           => $resources,
			'truncated'           => $truncated,
			'notes'               => array_values( array_unique( $notes ) ),
			'resources_checked'   => $checked,
			'resources_unchecked' => $unchecked,
			'check_external'      => $check_external,
		);
	}

	/**
	 * Map a status code to ok, broken, or unchecked.
	 * 401, 403, 408 and 429 mean the scanner was refused, which is not proof the address is broken.
	 *
	 * @param int|null $status HTTP status.
	 * @return string
	 */
	public static function classify( $status ) {
		if ( null === $status ) {
			return 'unchecked';
		}
		$status = (int) $status;
		if ( $status >= 200 && $status < 300 ) {
			return 'ok';
		}
		if ( in_array( $status, array( 401, 403, 408, 429 ), true ) || ( $status >= 300 && $status < 400 ) ) {
			return 'unchecked';
		}
		return $status >= 400 ? 'broken' : 'unchecked';
	}

	/**
	 * Addresses of published, public pages and the most recent posts.
	 *
	 * @return string[]
	 */
	private function published_urls() {
		$urls  = array();
		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'has_password'     => false,
				'numberposts'      => Amplify_Site_Check_Checks::MAX_PAGES * 2,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
				'suppress_filters' => false,
				'fields'           => 'ids',
			)
		);
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'has_password'     => false,
				'numberposts'      => Amplify_Site_Check_Checks::MAX_PAGES,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => false,
				'fields'           => 'ids',
			)
		);
		foreach ( array_merge( $pages, $posts ) as $post_id ) {
			if ( ! is_post_publicly_viewable( $post_id ) ) {
				continue;
			}
			$link = get_permalink( $post_id );
			if ( $link ) {
				$urls[] = $link;
			}
		}
		return $urls;
	}

	/**
	 * Request an address. Redirects are followed hop by hop with redirection
	 * disabled on each request; a hop to another host is only followed when
	 * $allow_offsite is true. Every response is size-capped.
	 *
	 * @param string $start         Address.
	 * @param string $method        GET or HEAD.
	 * @param bool   $read_body     Whether the body is needed.
	 * @param bool   $allow_offsite Whether the address, or a redirect target, may be on another host.
	 * @return array
	 * @throws Amplify_Site_Check_Budget_Exception When the request or time budget is used.
	 * @throws Amplify_Site_Check_Scan_Exception   When the address cannot be opened.
	 */
	private function fetch( $start, $method, $read_body, $allow_offsite ) {
		$current = $start;
		$started = microtime( true );
		$visited = array();

		for ( $hop = 0; $hop <= Amplify_Site_Check_Checks::MAX_REDIRECTS; $hop++ ) {
			if ( isset( $visited[ $current ] ) ) {
				throw new Amplify_Site_Check_Scan_Exception( esc_html__( 'The site redirected in a loop.', 'amplify-site-check' ) );
			}
			$visited[ $current ] = true;
			if ( ! $allow_offsite && ! Amplify_Site_Check_Urls::same_site( $this->home, $current ) ) {
				throw new Amplify_Site_Check_Scan_Exception( esc_html__( 'The address is on another site.', 'amplify-site-check' ) );
			}
			if ( $this->remaining <= 0 || microtime( true ) > $this->deadline ) {
				throw new Amplify_Site_Check_Budget_Exception( esc_html__( 'The scan reached its request limit.', 'amplify-site-check' ) );
			}
			--$this->remaining;

			$args     = array(
				'method'              => $method,
				'timeout'             => Amplify_Site_Check_Checks::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => $read_body ? Amplify_Site_Check_Checks::MAX_BYTES : Amplify_Site_Check_Checks::MAX_STATUS_BYTES,
				'user-agent'          => 'AmplifySiteCheck/' . AMPLIFY_SITE_CHECK_VERSION . ' (WordPress; +https://wordpress.org/plugins/amplify-site-check/)',
				'headers'             => array( 'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8' ),
			);
			$response = wp_safe_remote_request( $current, $args );
			if ( is_wp_error( $response ) ) {
				$message = strtolower( $response->get_error_message() );
				if ( false !== strpos( $message, 'timed out' ) || false !== strpos( $message, 'timeout' ) ) {
					/* translators: %d: seconds. */
					throw new Amplify_Site_Check_Scan_Exception( esc_html( sprintf( __( 'No answer within %d seconds.', 'amplify-site-check' ), Amplify_Site_Check_Checks::TIMEOUT ) ) );
				}
				if ( 'http_request_not_executed' === $response->get_error_code() || false !== strpos( $message, 'valid url' ) ) {
					throw new Amplify_Site_Check_Scan_Exception( esc_html__( 'WordPress does not allow requests to this address.', 'amplify-site-check' ) );
				}
				throw new Amplify_Site_Check_Scan_Exception( esc_html__( 'The connection failed before the site answered.', 'amplify-site-check' ) );
			}

			$status   = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( is_array( $location ) ) {
				$location = end( $location );
			}
			if ( $status >= 300 && $status < 400 && $location && $hop < Amplify_Site_Check_Checks::MAX_REDIRECTS ) {
				$next = Amplify_Site_Check_Urls::resolve( $current, $location );
				if ( ! $next ) {
					break;
				}
				if ( ! $allow_offsite && ! Amplify_Site_Check_Urls::same_site( $this->home, $next ) ) {
					// Report the redirect itself; the target is not one of this site's pages.
					return $this->document( $current, $status, $response, false, $started );
				}
				$current = $next;
				if ( 303 === $status ) {
					$method = 'GET';
				}
				continue;
			}
			return $this->document( $current, $status, $response, $read_body, $started );
		}

		throw new Amplify_Site_Check_Scan_Exception( esc_html__( 'The site redirected too many times.', 'amplify-site-check' ) );
	}

	/**
	 * Shape a response.
	 *
	 * @param string $url       Final address.
	 * @param int    $status    HTTP status.
	 * @param array  $response  Response from the HTTP API.
	 * @param bool   $read_body Whether to keep the body.
	 * @param float  $started   Start time.
	 * @return array
	 */
	private function document( $url, $status, $response, $read_body, $started ) {
		$body   = $read_body ? (string) wp_remote_retrieve_body( $response ) : '';
		$length = strlen( $body );
		$header = (int) wp_remote_retrieve_header( $response, 'content-length' );
		$type   = wp_remote_retrieve_header( $response, 'content-type' );
		return array(
			'final_url'    => $url,
			'status'       => $status,
			'content_type' => is_array( $type ) ? (string) end( $type ) : (string) $type,
			'body'         => $body,
			'bytes'        => max( $length, $header ),
			'truncated'    => $read_body && $length >= Amplify_Site_Check_Checks::MAX_BYTES,
			'response_ms'  => (int) round( ( microtime( true ) - $started ) * 1000 ),
		);
	}

	/**
	 * Turn a fetched document into a page entry.
	 *
	 * @param array $document Fetched document.
	 * @return array
	 */
	private function to_page( array $document ) {
		return array(
			'url'          => $document['final_url'],
			'html'         => $document['body'],
			'status'       => $document['status'],
			'content_type' => $document['content_type'],
			'response_ms'  => $document['response_ms'],
			'bytes'        => $document['bytes'],
			'truncated'    => $document['truncated'],
		);
	}

	/**
	 * Whether a response is an HTML document.
	 *
	 * @param string $content_type Content-Type header.
	 * @param string $body         Body.
	 * @return bool
	 */
	private function is_html( $content_type, $body ) {
		$type = strtolower( (string) $content_type );
		if ( false !== strpos( $type, 'html' ) ) {
			return true;
		}
		if ( false !== strpos( $type, 'xml' ) || false !== strpos( $type, 'json' ) || 0 === strpos( $type, 'image/' ) ) {
			return false;
		}
		return (bool) preg_match( '/<!doctype\s+html|<html[\s>]|<head[\s>]|<body[\s>]/i', (string) $body );
	}
}
