<?php
/**
 * Reads the parts of an HTML page that the checks need.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML reader built on DOMDocument.
 */
class Amplify_Site_Check_Parser {

	/**
	 * Script types that run as JavaScript.
	 *
	 * @var string[]
	 */
	private static $js_types = array( '', 'text/javascript', 'application/javascript', 'application/ecmascript', 'text/ecmascript' );

	/**
	 * Whether the PHP DOM extension is available.
	 *
	 * @return bool
	 */
	public static function available() {
		return class_exists( 'DOMDocument' ) && class_exists( 'DOMXPath' );
	}

	/**
	 * Parse a page.
	 *
	 * @param string $html     Page HTML.
	 * @param string $page_url Address the HTML came from.
	 * @return array
	 */
	public static function parse( $html, $page_url ) {
		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$xpath = new DOMXPath( $doc );

		$titles = array();
		foreach ( $xpath->query( '//title[not(ancestor::svg)]' ) as $node ) {
			$titles[] = Amplify_Site_Check_Urls::collapse( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}

		$descriptions = array();
		$og           = array(
			'title'       => false,
			'description' => false,
			'image'       => false,
		);
		$has_viewport = false;
		foreach ( $xpath->query( '//meta' ) as $node ) {
			$name     = strtolower( trim( $node->getAttribute( 'name' ) ) );
			$property = strtolower( trim( $node->getAttribute( 'property' ) ) );
			$content  = trim( $node->getAttribute( 'content' ) );
			if ( 'description' === $name ) {
				$descriptions[] = Amplify_Site_Check_Urls::collapse( $content );
			}
			if ( 'viewport' === $name && '' !== $content ) {
				$has_viewport = true;
			}
			$key = '' !== $property ? $property : $name;
			if ( '' !== $content ) {
				if ( 'og:title' === $key ) {
					$og['title'] = true;
				} elseif ( 'og:description' === $key ) {
					$og['description'] = true;
				} elseif ( 'og:image' === $key ) {
					$og['image'] = true;
				}
			}
		}

		$lang     = '';
		$html_tag = $doc->getElementsByTagName( 'html' )->item( 0 );
		if ( $html_tag instanceof DOMElement ) {
			$lang = Amplify_Site_Check_Urls::collapse( $html_tag->getAttribute( 'lang' ) );
		}

		$canonicals  = array();
		$has_favicon = false;
		foreach ( $xpath->query( '//link' ) as $node ) {
			$rel = self::rel_tokens( $node );
			if ( in_array( 'canonical', $rel, true ) ) {
				$href = trim( $node->getAttribute( 'href' ) );
				if ( '' !== $href ) {
					$canonicals[] = $href;
				}
			}
			if ( in_array( 'icon', $rel, true ) || in_array( 'apple-touch-icon', $rel, true ) ) {
				$has_favicon = true;
			}
		}

		$headings = array();
		foreach ( $xpath->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $node ) {
			$headings[] = array(
				'level' => (int) substr( strtolower( $node->nodeName ), 1 ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				'text'  => Amplify_Site_Check_Urls::collapse( $node->textContent ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			);
		}

		$image_nodes = $xpath->query( '//img' );
		$images      = array();
		$count       = 0;
		foreach ( $image_nodes as $node ) {
			if ( $count >= Amplify_Site_Check_Checks::MAX_IMAGES_PER_PAGE ) {
				break;
			}
			++$count;
			$raw = trim( $node->getAttribute( 'src' ) );
			if ( '' === $raw ) {
				$raw = (string) Amplify_Site_Check_Urls::first_srcset_url( $node->getAttribute( 'srcset' ) );
			}
			$images[] = array(
				'src'        => '' !== $raw ? Amplify_Site_Check_Urls::resolve( $page_url, $raw ) : null,
				'has_source' => '' !== $raw,
				'has_alt'    => $node->hasAttribute( 'alt' ),
				'alt'        => $node->hasAttribute( 'alt' ) ? $node->getAttribute( 'alt' ) : null,
				'has_width'  => '' !== trim( $node->getAttribute( 'width' ) ),
				'has_height' => '' !== trim( $node->getAttribute( 'height' ) ),
			);
		}

		$link_nodes = $xpath->query( '//a' );
		$links      = array();
		$count      = 0;
		foreach ( $link_nodes as $node ) {
			if ( $count >= Amplify_Site_Check_Checks::MAX_LINKS_PER_PAGE ) {
				break;
			}
			++$count;
			$has_href = $node->hasAttribute( 'href' );
			$href     = $has_href ? $node->getAttribute( 'href' ) : null;
			$trimmed  = trim( (string) $href );
			$links[]  = array(
				'href'       => $href,
				'text'       => self::link_text( $node ),
				'hash_only'  => '#' === $trimmed,
				'empty_href' => '' === $trimmed,
			);
		}

		$json_ld = array();
		foreach ( $xpath->query( '//script' ) as $node ) {
			if ( 'application/ld+json' !== strtolower( trim( $node->getAttribute( 'type' ) ) ) ) {
				continue;
			}
			$text = trim( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( '' === $text ) {
				continue;
			}
			$data = json_decode( $text, true );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				$json_ld[] = array(
					'valid'    => false,
					'has_type' => false,
				);
			} else {
				$json_ld[] = array(
					'valid'    => true,
					'has_type' => self::json_ld_has_type( $data ),
				);
			}
		}

		$blocking = 0;
		foreach ( $xpath->query( '//head//script' ) as $node ) {
			if ( self::is_blocking_script( $node ) ) {
				++$blocking;
			}
		}

		$mixed = array();
		if ( 0 === strpos( $page_url, 'https:' ) ) {
			$consider = static function ( $raw ) use ( $page_url, &$mixed ) {
				$resolved = Amplify_Site_Check_Urls::resolve( $page_url, $raw );
				if ( $resolved && 0 === strpos( $resolved, 'http://' ) ) {
					$mixed[] = $resolved;
				}
			};
			foreach ( $image_nodes as $node ) {
				$raw = trim( $node->getAttribute( 'src' ) );
				$consider( '' !== $raw ? $raw : Amplify_Site_Check_Urls::first_srcset_url( $node->getAttribute( 'srcset' ) ) );
			}
			foreach ( $xpath->query( '//script[@src]|//iframe[@src]|//video[@src]|//audio[@src]|//source[@src]' ) as $node ) {
				$consider( $node->getAttribute( 'src' ) );
			}
			foreach ( $xpath->query( '//link' ) as $node ) {
				if ( in_array( 'stylesheet', self::rel_tokens( $node ), true ) ) {
					$consider( $node->getAttribute( 'href' ) );
				}
			}
		}

		return array(
			'title'                  => isset( $titles[0] ) ? $titles[0] : '',
			'title_count'            => count( $titles ),
			'meta_description'       => isset( $descriptions[0] ) ? $descriptions[0] : '',
			'meta_description_count' => count( $descriptions ),
			'lang'                   => $lang,
			'canonicals'             => $canonicals,
			'open_graph'             => $og,
			'has_viewport'           => $has_viewport,
			'has_favicon'            => $has_favicon,
			'headings'               => $headings,
			'images'                 => $images,
			'links'                  => $links,
			'json_ld'                => $json_ld,
			'has_microdata'          => $xpath->query( '//*[@itemscope]' )->length > 0,
			'blocking_scripts'       => $blocking,
			'mixed_content'          => array_values( array_unique( $mixed ) ),
			'images_truncated'       => $image_nodes->length > Amplify_Site_Check_Checks::MAX_IMAGES_PER_PAGE,
			'links_truncated'        => $link_nodes->length > Amplify_Site_Check_Checks::MAX_LINKS_PER_PAGE,
		);
	}

	/**
	 * Whether alt text is a placeholder such as "image" or a file name.
	 *
	 * @param string $alt Alt text.
	 * @return bool
	 */
	public static function is_generic_alt( $alt ) {
		$value = strtolower( trim( (string) $alt ) );
		if ( '' === $value ) {
			return false;
		}
		if ( in_array( $value, array( 'image', 'img', 'photo', 'picture', 'pic', 'icon', 'banner', 'graphic', 'placeholder', 'untitled', 'screenshot' ), true ) ) {
			return true;
		}
		if ( preg_match( '/^\d+$/', $value ) ) {
			return true;
		}
		if ( preg_match( '/\.(png|jpe?g|gif|webp|svg|avif)$/i', $value ) ) {
			return true;
		}
		return (bool) preg_match( '/^(img|image|photo|picture|dsc|screenshot)[-_ ]?\d*$/i', $value );
	}

	/**
	 * Lower-case rel tokens of a link element.
	 *
	 * @param DOMElement $node Element.
	 * @return string[]
	 */
	private static function rel_tokens( $node ) {
		$rel = strtolower( trim( $node->getAttribute( 'rel' ) ) );
		return '' === $rel ? array() : preg_split( '/\s+/', $rel );
	}

	/**
	 * Accessible name of a link: aria-label, image alt, or text.
	 *
	 * @param DOMElement $anchor Link element.
	 * @return string
	 */
	private static function link_text( $anchor ) {
		$label = Amplify_Site_Check_Urls::collapse( $anchor->getAttribute( 'aria-label' ) );
		if ( '' !== $label ) {
			return $label;
		}
		foreach ( $anchor->getElementsByTagName( 'img' ) as $image ) {
			$alt = Amplify_Site_Check_Urls::collapse( $image->getAttribute( 'alt' ) );
			if ( '' !== $alt ) {
				return $alt;
			}
		}
		return Amplify_Site_Check_Urls::collapse( $anchor->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * Whether a head script runs before the first paint.
	 *
	 * @param DOMElement $script Script element.
	 * @return bool
	 */
	private static function is_blocking_script( $script ) {
		$type = strtolower( trim( $script->getAttribute( 'type' ) ) );
		if ( 'module' === $type || ! in_array( $type, self::$js_types, true ) ) {
			return false;
		}
		if ( ! $script->hasAttribute( 'src' ) ) {
			return false;
		}
		return ! ( $script->hasAttribute( 'async' ) || $script->hasAttribute( 'defer' ) );
	}

	/**
	 * Whether decoded JSON-LD names an @type anywhere at the top level or in @graph.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return bool
	 */
	private static function json_ld_has_type( $data ) {
		if ( ! is_array( $data ) ) {
			return false;
		}
		if ( array_keys( $data ) === range( 0, count( $data ) - 1 ) ) {
			foreach ( $data as $item ) {
				if ( self::json_ld_has_type( $item ) ) {
					return true;
				}
			}
			return false;
		}
		if ( isset( $data['@type'] ) ) {
			if ( is_string( $data['@type'] ) && '' !== trim( $data['@type'] ) ) {
				return true;
			}
			if ( is_array( $data['@type'] ) ) {
				foreach ( $data['@type'] as $type ) {
					if ( is_string( $type ) && '' !== trim( $type ) ) {
						return true;
					}
				}
			}
		}
		if ( isset( $data['@graph'] ) ) {
			return self::json_ld_has_type( $data['@graph'] );
		}
		return false;
	}
}
