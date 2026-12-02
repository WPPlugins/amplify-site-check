<?php
/**
 * Turns crawled pages into a list of issues with how to fix them.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs the checks on crawled pages.
 */
class Amplify_Site_Check_Analyzer {

	/**
	 * Issues found so far.
	 *
	 * @var array
	 */
	private $issues = array();

	/**
	 * Link and image results keyed by dedupe key.
	 *
	 * @var array
	 */
	private $resources = array();

	/**
	 * Page status codes keyed by dedupe key.
	 *
	 * @var array
	 */
	private $page_status = array();

	/**
	 * Build a report from a crawl result.
	 *
	 * @param array $crawl Result of Amplify_Site_Check_Scanner::crawl().
	 * @return array
	 */
	public function analyze( array $crawl ) {
		$this->issues      = array();
		$this->resources   = array();
		$this->page_status = array();
		$notes             = $crawl['notes'];

		foreach ( $crawl['resources'] as $resource ) {
			$this->resources[ Amplify_Site_Check_Urls::dedupe_key( $resource['url'] ) ] = $resource;
		}
		foreach ( $crawl['pages'] as $page ) {
			$this->page_status[ Amplify_Site_Check_Urls::dedupe_key( $page['url'] ) ] = $page['status'];
		}

		$titles       = array();
		$descriptions = array();
		$summaries    = array();

		foreach ( $crawl['pages'] as $page ) {
			$summary = array(
				'url'         => $page['url'],
				'status'      => $page['status'],
				'title'       => '',
				'response_ms' => $page['response_ms'],
			);
			if ( $page['status'] < 200 || $page['status'] >= 300 ) {
				$this->add_http_error( $page );
				$summaries[] = $summary;
				continue;
			}
			if ( ! $this->is_html( $page ) ) {
				$summaries[] = $summary;
				continue;
			}
			$doc              = Amplify_Site_Check_Parser::parse( $page['html'], $page['url'] );
			$summary['title'] = $doc['title'];
			$summaries[]      = $summary;
			if ( $doc['images_truncated'] || $doc['links_truncated'] ) {
				$notes[] = sprintf(
					/* translators: 1: image limit, 2: link limit, 3: page address. */
					__( 'Only the first %1$d images and %2$d links were read on %3$s.', 'amplify-site-check' ),
					Amplify_Site_Check_Checks::MAX_IMAGES_PER_PAGE,
					Amplify_Site_Check_Checks::MAX_LINKS_PER_PAGE,
					$page['url']
				);
			}

			$this->text_issues( $page, $doc );
			$this->heading_issues( $page, $doc );
			$this->media_issues( $page, $doc );
			$this->link_issues( $page, $doc );
			$this->setup_issues( $page, $doc );
			$this->speed_issues( $page, $doc );

			if ( '' !== $doc['title'] ) {
				$titles[ $this->lower( $doc['title'] ) ][] = array( $page['url'], $doc['title'] );
			}
			if ( '' !== $doc['meta_description'] ) {
				$descriptions[ $this->lower( $doc['meta_description'] ) ][] = array( $page['url'], $doc['meta_description'] );
			}
		}

		foreach ( $titles as $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}
			$urls = wp_list_pluck( $group, 0 );
			$this->add(
				array(
					'check'       => 'title-duplicate',
					'severity'    => 'warning',
					/* translators: %d: number of pages. */
					'title'       => sprintf( __( '%d pages share a title', 'amplify-site-check' ), count( $group ) ),
					/* translators: %s: the shared title. */
					'explanation' => sprintf( __( 'These pages all use the title “%s”. In search results they look like the same page.', 'amplify-site-check' ), $this->clip( $group[0][1], 90 ) ),
					'fix'         => __( 'Give each page its own title. The title usually comes from the page or post title in the editor; if you use an SEO plugin, set a separate SEO title for each page there.', 'amplify-site-check' ),
					'pages'       => $urls,
					'evidence'    => $this->list_phrase( $urls, 10 ),
				)
			);
		}

		foreach ( $descriptions as $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}
			$urls = wp_list_pluck( $group, 0 );
			$this->add(
				array(
					'check'       => 'meta-description-duplicate',
					'severity'    => 'warning',
					/* translators: %d: number of pages. */
					'title'       => sprintf( __( '%d pages share a meta description', 'amplify-site-check' ), count( $group ) ),
					/* translators: %s: the shared description. */
					'explanation' => sprintf( __( 'These pages repeat the same description: “%s”.', 'amplify-site-check' ), $this->clip( $group[0][1], 110 ) ),
					'fix'         => __( 'Write a separate meta description for each page in your SEO plugin’s settings for that page. Describe what is on that page, not the whole site.', 'amplify-site-check' ),
					'pages'       => $urls,
					'evidence'    => $this->list_phrase( $urls, 10 ),
				)
			);
		}

		$rank = array(
			'error'   => 0,
			'warning' => 1,
			'info'    => 2,
		);
		usort(
			$this->issues,
			static function ( $a, $b ) use ( $rank ) {
				$by_severity = $rank[ $a['severity'] ] - $rank[ $b['severity'] ];
				if ( 0 !== $by_severity ) {
					return $by_severity;
				}
				$by_check = strcmp( $a['check'], $b['check'] );
				if ( 0 !== $by_check ) {
					return $by_check;
				}
				return strcmp( (string) $a['page'], (string) $b['page'] );
			}
		);

		$counts = array(
			'error'   => 0,
			'warning' => 0,
			'info'    => 0,
		);
		foreach ( $this->issues as $issue ) {
			++$counts[ $issue['severity'] ];
		}

		return array(
			'version'             => AMPLIFY_SITE_CHECK_VERSION,
			'scanned_at'          => time(),
			'site_url'            => $crawl['site_url'],
			'fetched_url'         => $crawl['fetched_url'],
			'pages'               => $summaries,
			'issues'              => $this->issues,
			'summary'             => $counts,
			'truncated'           => $crawl['truncated'],
			'notes'               => array_values( array_unique( $notes ) ),
			'resources_checked'   => $crawl['resources_checked'],
			'resources_unchecked' => $crawl['resources_unchecked'],
			'check_external'      => $crawl['check_external'],
		);
	}

	/**
	 * Add an issue.
	 *
	 * @param array $issue Issue fields.
	 */
	private function add( array $issue ) {
		$issue = wp_parse_args(
			$issue,
			array(
				'page'     => '',
				'pages'    => array(),
				'evidence' => '',
			)
		);
		if ( empty( $issue['pages'] ) && '' !== $issue['page'] ) {
			$issue['pages'] = array( $issue['page'] );
		}
		$issue['category'] = Amplify_Site_Check_Checks::category_of( $issue['check'] );
		$issue['id']       = $issue['check'] . '-' . ( count( $this->issues ) + 1 );
		$this->issues[]    = $issue;
	}

	/**
	 * Whether an address returned an error, was fine, or was not checked.
	 *
	 * @param string $url Address.
	 * @return string ok, broken, unchecked or unknown.
	 */
	private function lookup( $url ) {
		$key = Amplify_Site_Check_Urls::dedupe_key( $url );
		if ( isset( $this->resources[ $key ] ) ) {
			$resource = $this->resources[ $key ];
			return $resource['unchecked'] ? 'unchecked' : Amplify_Site_Check_Scanner::classify( $resource['status'] );
		}
		if ( isset( $this->page_status[ $key ] ) ) {
			return Amplify_Site_Check_Scanner::classify( $this->page_status[ $key ] );
		}
		return 'unknown';
	}

	/**
	 * Page that did not return 2xx.
	 *
	 * @param array $page Page.
	 */
	private function add_http_error( array $page ) {
		$status  = (int) $page['status'];
		$refused = in_array( $status, array( 401, 403, 429 ), true );
		$missing = in_array( $status, array( 404, 410 ), true );
		if ( $missing ) {
			$explanation = __( 'Site Check asked for this address and the site said it is not there. The other checks were skipped because an error page is not the real page.', 'amplify-site-check' );
			$fix         = __( 'Restore the page from Pages → Trash, publish a page at this address, or remove the links that point here. A redirect plugin can send visitors from the old address to a new one.', 'amplify-site-check' );
		} elseif ( $refused ) {
			/* translators: %d: HTTP status code. */
			$explanation = sprintf( __( 'Site Check received HTTP %d, so this page was not read. It is not marked as missing. A security plugin, firewall or maintenance mode may be refusing the scanner.', 'amplify-site-check' ), $status );
			$fix         = __( 'Make sure the page is published and public, and that a security or maintenance plugin is not blocking requests from the site to itself. Then scan again.', 'amplify-site-check' );
		} else {
			/* translators: %d: HTTP status code. */
			$explanation = sprintf( __( 'Site Check received HTTP %d for this address, so the page was not checked further.', 'amplify-site-check' ), $status );
			$fix         = __( 'Confirm the page is published and publicly reachable. For a 5xx error, check the PHP error log or turn off recently changed plugins, then scan again.', 'amplify-site-check' );
		}
		$this->add(
			array(
				'check'       => 'page-http-error',
				'severity'    => $refused ? 'warning' : 'error',
				/* translators: %d: HTTP status code. */
				'title'       => sprintf( __( 'Page returned HTTP %d', 'amplify-site-check' ), $status ),
				'explanation' => $explanation,
				'fix'         => $fix,
				'page'        => $page['url'],
				'evidence'    => 'HTTP ' . $status,
			)
		);
	}

	/**
	 * Title and meta description checks.
	 *
	 * @param array $page Page.
	 * @param array $doc  Parsed page.
	 */
	private function text_issues( array $page, array $doc ) {
		$min   = Amplify_Site_Check_Checks::TITLE_MIN;
		$max   = Amplify_Site_Check_Checks::TITLE_MAX;
		$title = $doc['title'];
		if ( '' === $title ) {
			$this->add(
				array(
					'check'       => 'title-missing',
					'severity'    => 'error',
					'title'       => __( 'Missing page title', 'amplify-site-check' ),
					'explanation' => __( 'This page has no title text. A search result may show the address instead of a name.', 'amplify-site-check' ),
					/* translators: 1: minimum characters, 2: maximum characters. */
					'fix'         => sprintf( __( 'Give the page a title in the editor, and check that your theme supports the “title-tag” feature. If you use an SEO plugin, set an SEO title of about %1$d–%2$d characters.', 'amplify-site-check' ), $min, $max ),
					'page'        => $page['url'],
				)
			);
		} else {
			if ( $doc['title_count'] > 1 ) {
				$this->add(
					array(
						'check'       => 'title-multiple',
						'severity'    => 'warning',
						'title'       => __( 'More than one title', 'amplify-site-check' ),
						/* translators: 1: number of title elements, 2: the first title. */
						'explanation' => sprintf( __( 'This page has %1$d title elements. The browser uses the first one: “%2$s”.', 'amplify-site-check' ), $doc['title_count'], $this->clip( $title, 90 ) ),
						'fix'         => __( 'This usually happens when the theme prints a title tag and an SEO plugin adds another. Keep one source of titles, or ask the theme author to use the “title-tag” theme feature.', 'amplify-site-check' ),
						'page'        => $page['url'],
						/* translators: %d: number of title elements. */
						'evidence'    => sprintf( __( '%d title elements', 'amplify-site-check' ), $doc['title_count'] ),
					)
				);
			}
			$length = $this->length( $title );
			if ( $length < $min || $length > $max ) {
				$this->add(
					array(
						'check'       => 'title-length',
						'severity'    => 'info',
						'title'       => $length < $min ? __( 'Title is very short', 'amplify-site-check' ) : __( 'Title is long', 'amplify-site-check' ),
						/* translators: 1: title length, 2: minimum, 3: maximum. */
						'explanation' => sprintf( __( 'The title is %1$d characters. Titles of about %2$d–%3$d characters fit a search result without being a fragment.', 'amplify-site-check' ), $length, $min, $max ),
						'fix'         => __( 'Edit the page title, or the SEO title in your SEO plugin, so it names the page and stays inside that range.', 'amplify-site-check' ),
						'page'        => $page['url'],
						/* translators: 1: title, 2: length. */
						'evidence'    => sprintf( __( '“%1$s” (%2$d characters)', 'amplify-site-check' ), $this->clip( $title, 90 ), $length ),
					)
				);
			}
		}

		$min         = Amplify_Site_Check_Checks::DESCRIPTION_MIN;
		$max         = Amplify_Site_Check_Checks::DESCRIPTION_MAX;
		$description = $doc['meta_description'];
		if ( '' === $description ) {
			$this->add(
				array(
					'check'       => 'meta-description-missing',
					'severity'    => 'warning',
					'title'       => __( 'Missing meta description', 'amplify-site-check' ),
					'explanation' => __( 'This page has no meta description. A search result may quote a random sentence from the page.', 'amplify-site-check' ),
					/* translators: 1: minimum characters, 2: maximum characters. */
					'fix'         => sprintf( __( 'WordPress does not add meta descriptions on its own. Use an SEO plugin and write a description of about %1$d–%2$d characters for this page that says what a visitor will find.', 'amplify-site-check' ), $min, $max ),
					'page'        => $page['url'],
				)
			);
		} else {
			if ( $doc['meta_description_count'] > 1 ) {
				$this->add(
					array(
						'check'       => 'meta-description-multiple',
						'severity'    => 'warning',
						'title'       => __( 'More than one meta description', 'amplify-site-check' ),
						/* translators: %d: number of meta descriptions. */
						'explanation' => sprintf( __( 'This page has %d meta descriptions. Search engines will pick one.', 'amplify-site-check' ), $doc['meta_description_count'] ),
						'fix'         => __( 'Two plugins, or a plugin and the theme, are both adding a description. Keep only one SEO plugin active, or turn off the description output in one of them.', 'amplify-site-check' ),
						'page'        => $page['url'],
						/* translators: %d: number of meta descriptions. */
						'evidence'    => sprintf( __( '%d meta descriptions', 'amplify-site-check' ), $doc['meta_description_count'] ),
					)
				);
			}
			$length = $this->length( $description );
			if ( $length < $min || $length > $max ) {
				$this->add(
					array(
						'check'       => 'meta-description-length',
						'severity'    => 'info',
						'title'       => $length < $min ? __( 'Meta description is short', 'amplify-site-check' ) : __( 'Meta description is long', 'amplify-site-check' ),
						/* translators: 1: length, 2: minimum, 3: maximum. */
						'explanation' => sprintf( __( 'The meta description is %1$d characters. About %2$d–%3$d characters is a useful length for search results.', 'amplify-site-check' ), $length, $min, $max ),
						'fix'         => __( 'Edit the description in your SEO plugin’s settings for this page.', 'amplify-site-check' ),
						'page'        => $page['url'],
						/* translators: 1: description, 2: length. */
						'evidence'    => sprintf( __( '“%1$s” (%2$d characters)', 'amplify-site-check' ), $this->clip( $description, 110 ), $length ),
					)
				);
			}
		}
	}

	/**
	 * Heading checks.
	 *
	 * @param array $page Page.
	 * @param array $doc  Parsed page.
	 */
	private function heading_issues( array $page, array $doc ) {
		$h1s = array_values(
			array_filter(
				$doc['headings'],
				static function ( $heading ) {
					return 1 === $heading['level'];
				}
			)
		);
		if ( empty( $h1s ) ) {
			$this->add(
				array(
					'check'       => 'heading-missing-h1',
					'severity'    => 'warning',
					'title'       => __( 'Missing H1', 'amplify-site-check' ),
					'explanation' => __( 'This page has no H1. The H1 should be the heading that names the page.', 'amplify-site-check' ),
					'fix'         => __( 'Most themes print the page title as the H1. If yours hides it, add a Heading block set to H1 at the top of the content, and use H2 and H3 under it.', 'amplify-site-check' ),
					'page'        => $page['url'],
				)
			);
		} elseif ( count( $h1s ) > 1 ) {
			$texts = array();
			foreach ( $h1s as $heading ) {
				$texts[] = '' !== $heading['text'] ? $heading['text'] : __( '(empty heading)', 'amplify-site-check' );
			}
			$this->add(
				array(
					'check'       => 'heading-multiple-h1',
					'severity'    => 'warning',
					'title'       => __( 'More than one H1', 'amplify-site-check' ),
					/* translators: %d: number of H1 headings. */
					'explanation' => sprintf( __( 'This page has %d H1 headings. One H1 should name the page; the others can be H2.', 'amplify-site-check' ), count( $h1s ) ),
					'fix'         => __( 'In the block editor, select the extra headings and change their level to H2 or H3. If the theme already prints the title as H1, don’t add another H1 in the content.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $texts ),
				)
			);
		}

		$skips    = array();
		$previous = 0;
		foreach ( $doc['headings'] as $index => $heading ) {
			$expected = 0 === $index ? 1 : $previous + 1;
			if ( $heading['level'] > $expected ) {
				$from    = 0 === $index ? __( 'the start of the page', 'amplify-site-check' ) : 'H' . $previous;
				$skips[] = sprintf(
					/* translators: 1: heading level, 2: heading text, 3: previous level or "the start of the page". */
					__( 'H%1$d “%2$s” follows %3$s', 'amplify-site-check' ),
					$heading['level'],
					$this->clip( '' !== $heading['text'] ? $heading['text'] : __( '(empty)', 'amplify-site-check' ), 40 ),
					$from
				);
			}
			$previous = $heading['level'];
		}
		if ( ! empty( $skips ) ) {
			$this->add(
				array(
					'check'       => 'heading-skipped-level',
					'severity'    => 'warning',
					'title'       => __( 'Heading level skipped', 'amplify-site-check' ),
					'explanation' => __( 'Headings jump a level, so the outline of the page is harder to follow. Headings in the theme’s header, footer or widgets count too.', 'amplify-site-check' ),
					'fix'         => __( 'In the block editor, open List View to see the heading outline, then set levels in order: H1, then H2, then H3. Don’t skip from H1 to H3 just for a smaller font; change the font size instead.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $skips, 6 ),
				)
			);
		}
	}

	/**
	 * Image checks.
	 *
	 * @param array $page Page.
	 * @param array $doc  Parsed page.
	 */
	private function media_issues( array $page, array $doc ) {
		$missing_alt  = array();
		$generic_alt  = array();
		$missing_src  = 0;
		$missing_size = array();
		$broken       = array();
		foreach ( $doc['images'] as $image ) {
			$label = $image['src'] ? $image['src'] : __( '(no address)', 'amplify-site-check' );
			if ( ! $image['has_source'] ) {
				++$missing_src;
			}
			if ( ! $image['has_alt'] ) {
				$missing_alt[] = $label;
			} elseif ( null !== $image['alt'] && Amplify_Site_Check_Parser::is_generic_alt( $image['alt'] ) ) {
				$generic_alt[] = $image['alt'] . ' (' . $label . ')';
			}
			if ( $image['has_source'] && ( ! $image['has_width'] || ! $image['has_height'] ) ) {
				$missing_size[] = $label;
			}
			if ( $image['src'] && 'broken' === $this->lookup( $image['src'] ) ) {
				$broken[] = $image['src'];
			}
		}

		if ( ! empty( $missing_alt ) ) {
			$this->add(
				array(
					'check'       => 'image-missing-alt',
					'severity'    => 'warning',
					/* translators: %d: number of images. */
					'title'       => sprintf( _n( '%d image missing alt text', '%d images missing alt text', count( $missing_alt ), 'amplify-site-check' ), count( $missing_alt ) ),
					'explanation' => __( 'These images have no alt attribute. Screen readers skip them, and search engines can’t tell what they show. An empty alt is fine when a picture is purely decorative.', 'amplify-site-check' ),
					'fix'         => __( 'Select each image in the block editor and fill in “Alternative text” in the block settings, or set it once in Media → Library. If the image adds no information, mark it decorative so it gets an empty alt on purpose.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $missing_alt ),
				)
			);
		}
		if ( ! empty( $generic_alt ) ) {
			$this->add(
				array(
					'check'       => 'image-generic-alt',
					'severity'    => 'info',
					'title'       => __( 'Generic alt text', 'amplify-site-check' ),
					'explanation' => __( 'Some alt text is a file name or a word like “image”. That doesn’t tell anyone what the picture shows.', 'amplify-site-check' ),
					'fix'         => __( 'Replace the alternative text with a short description of the picture, or leave it empty if the image is decorative.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $generic_alt ),
				)
			);
		}
		if ( $missing_src > 0 ) {
			$this->add(
				array(
					'check'       => 'image-missing-src',
					'severity'    => 'error',
					/* translators: %d: number of images. */
					'title'       => sprintf( _n( '%d image has no source', '%d images have no source', $missing_src, 'amplify-site-check' ), $missing_src ),
					'explanation' => __( 'An image tag on this page doesn’t point at a file, so visitors see a broken picture.', 'amplify-site-check' ),
					'fix'         => __( 'In the editor, replace the image or remove the empty Image block. Check custom HTML blocks too.', 'amplify-site-check' ),
					'page'        => $page['url'],
					/* translators: %d: number of images. */
					'evidence'    => sprintf( __( '%d img without src or srcset', 'amplify-site-check' ), $missing_src ),
				)
			);
		}
		if ( ! empty( $missing_size ) ) {
			$this->add(
				array(
					'check'       => 'image-missing-dimensions',
					'severity'    => 'info',
					'title'       => __( 'Image width and height not set', 'amplify-site-check' ),
					'explanation' => __( 'These images don’t set both width and height. The page can jump when they load. This is a hint from the HTML, not a measured layout-shift score.', 'amplify-site-check' ),
					'fix'         => __( 'Images added from the Media Library get width and height automatically. Re-insert images that were pasted as HTML or come from a page builder, or set their size in the block settings.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $missing_size ),
				)
			);
		}
		if ( ! empty( $broken ) ) {
			$external = $this->all_external( $page['url'], $broken );
			$this->add(
				array(
					'check'       => 'image-broken',
					'severity'    => $external ? 'warning' : 'error',
					/* translators: %d: number of images. */
					'title'       => sprintf( _n( '%d broken image', '%d broken images', count( $broken ), 'amplify-site-check' ), count( $broken ) ),
					'explanation' => $external ? __( 'These images are hosted on another site and returned an error. The other site may have moved or removed them.', 'amplify-site-check' ) : __( 'These image addresses returned an error when Site Check requested them.', 'amplify-site-check' ),
					'fix'         => __( 'Open the page in the editor, select the image and choose “Replace” to pick a file from the Media Library. If the file was deleted from the server, upload it again.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $broken ),
				)
			);
		}
		if ( ! empty( $doc['mixed_content'] ) ) {
			$this->add(
				array(
					'check'       => 'mixed-content',
					'severity'    => 'warning',
					'title'       => __( 'Insecure file on a secure page', 'amplify-site-check' ),
					'explanation' => __( 'This page is HTTPS, but it loads an image, script, stylesheet or frame over HTTP. Browsers may block that file.', 'amplify-site-check' ),
					'fix'         => __( 'Change the file address to https://. If old content still uses http:// addresses, check that Settings → General uses https for both addresses, then update the old links in your content.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $doc['mixed_content'] ),
				)
			);
		}
	}

	/**
	 * Link checks.
	 *
	 * @param array $page Page.
	 * @param array $doc  Parsed page.
	 */
	private function link_issues( array $page, array $doc ) {
		$empty_href = 0;
		$hash_links = 0;
		$nameless   = array();
		$broken     = array();
		foreach ( $doc['links'] as $link ) {
			if ( $link['empty_href'] ) {
				if ( '' !== $link['text'] && null !== $link['href'] ) {
					++$empty_href;
				}
				continue;
			}
			if ( $link['hash_only'] ) {
				if ( '' !== $link['text'] ) {
					++$hash_links;
				}
				continue;
			}
			$target = Amplify_Site_Check_Urls::resolve( $page['url'], $link['href'] );
			if ( ! $target ) {
				continue;
			}
			if ( '' === $link['text'] ) {
				$nameless[] = $target;
			}
			if ( 'broken' === $this->lookup( $target ) ) {
				$broken[] = $target;
			}
		}

		if ( $empty_href > 0 ) {
			$this->add(
				array(
					'check'       => 'link-empty-href',
					'severity'    => 'warning',
					/* translators: %d: number of links. */
					'title'       => sprintf( _n( '%d link with no destination', '%d links with no destination', $empty_href, 'amplify-site-check' ), $empty_href ),
					'explanation' => __( 'These links have text but no address, so a click doesn’t open a page.', 'amplify-site-check' ),
					'fix'         => __( 'In the editor, select the linked text or button and add the address, or remove the link.', 'amplify-site-check' ),
					'page'        => $page['url'],
					/* translators: %d: number of links. */
					'evidence'    => sprintf( _n( '%d link with an empty href', '%d links with an empty href', $empty_href, 'amplify-site-check' ), $empty_href ),
				)
			);
		}
		if ( ! empty( $nameless ) ) {
			$this->add(
				array(
					'check'       => 'link-empty-text',
					'severity'    => 'warning',
					/* translators: %d: number of links. */
					'title'       => sprintf( _n( '%d link with no name', '%d links with no name', count( $nameless ), 'amplify-site-check' ), count( $nameless ) ),
					'explanation' => __( 'These links have an address but no text, image description or aria-label, so screen readers can only read out the address.', 'amplify-site-check' ),
					'fix'         => __( 'Add visible text to the link. For an image or icon link, give the image alternative text that says where the link goes.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $nameless ),
				)
			);
		}
		if ( $hash_links > 0 ) {
			$this->add(
				array(
					'check'       => 'link-hash',
					'severity'    => 'info',
					/* translators: %d: number of links. */
					'title'       => sprintf( _n( '%d link points at #', '%d links point at #', $hash_links, 'amplify-site-check' ), $hash_links ),
					'explanation' => __( 'These links use # as the whole address, with no section id. They look clickable and stay put.', 'amplify-site-check' ),
					'fix'         => __( 'Point each link at a real page, or at a section with an HTML anchor (set under Advanced in the block settings), such as #pricing. Remove the link if it isn’t meant to go anywhere.', 'amplify-site-check' ),
					'page'        => $page['url'],
					/* translators: %d: number of links. */
					'evidence'    => sprintf( __( '%d × href="#"', 'amplify-site-check' ), $hash_links ),
				)
			);
		}
		if ( ! empty( $broken ) ) {
			$external = $this->all_external( $page['url'], $broken );
			$this->add(
				array(
					'check'       => 'link-broken',
					'severity'    => $external ? 'warning' : 'error',
					/* translators: %d: number of links. */
					'title'       => sprintf( _n( '%d broken link', '%d broken links', count( $broken ), 'amplify-site-check' ), count( $broken ) ),
					'explanation' => $external ? __( 'These links leave the site, and the other site returned an error.', 'amplify-site-check' ) : __( 'These addresses returned an error when Site Check requested them.', 'amplify-site-check' ),
					'fix'         => __( 'Edit the page, find the link or button that uses this address and point it at a page that exists, or remove it. Links in menus are under Appearance → Menus or in the Navigation block.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $broken ),
				)
			);
		}
	}

	/**
	 * Language, canonical, viewport, social, icon and structured data checks.
	 *
	 * @param array $page Page.
	 * @param array $doc  Parsed page.
	 */
	private function setup_issues( array $page, array $doc ) {
		if ( '' === $doc['lang'] ) {
			$this->add(
				array(
					'check'       => 'lang-missing',
					'severity'    => 'warning',
					'title'       => __( 'Page language is not set', 'amplify-site-check' ),
					'explanation' => __( 'The html element has no lang attribute, so browsers and search engines have to guess the language.', 'amplify-site-check' ),
					'fix'         => __( 'WordPress adds the language when the theme calls language_attributes() on the html tag. Check Settings → General → Site Language, and ask the theme author to add it if it is missing.', 'amplify-site-check' ),
					'page'        => $page['url'],
				)
			);
		}

		if ( empty( $doc['canonicals'] ) ) {
			$this->add(
				array(
					'check'       => 'canonical-missing',
					'severity'    => 'info',
					'title'       => __( 'Missing canonical link', 'amplify-site-check' ),
					'explanation' => __( 'This page doesn’t name a preferred address. That matters when more than one URL shows the same page.', 'amplify-site-check' ),
					'fix'         => __( 'WordPress adds a canonical link to single posts and pages. For the home page and archives, an SEO plugin can add one.', 'amplify-site-check' ),
					'page'        => $page['url'],
				)
			);
		} elseif ( count( $doc['canonicals'] ) > 1 ) {
			$this->add(
				array(
					'check'       => 'canonical-multiple',
					'severity'    => 'warning',
					'title'       => __( 'More than one canonical link', 'amplify-site-check' ),
					'explanation' => __( 'This page lists more than one canonical address. Search engines then have to guess which one you meant.', 'amplify-site-check' ),
					'fix'         => __( 'Two plugins, or a plugin and the theme, are both printing a canonical link. Keep one SEO plugin in charge of canonical links.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $this->list_phrase( $doc['canonicals'] ),
				)
			);
		}

		if ( ! $doc['has_viewport'] ) {
			$this->add(
				array(
					'check'       => 'viewport-missing',
					'severity'    => 'warning',
					'title'       => __( 'Missing viewport', 'amplify-site-check' ),
					'explanation' => __( 'This page doesn’t set a viewport, so a phone may show it zoomed out or wider than the screen.', 'amplify-site-check' ),
					'fix'         => __( 'Block themes and most modern themes add a viewport meta tag. If yours doesn’t, switch to a responsive theme or ask the theme author to add one.', 'amplify-site-check' ),
					'page'        => $page['url'],
				)
			);
		}

		$missing_og = array();
		foreach ( array(
			'title'       => 'og:title',
			'description' => 'og:description',
			'image'       => 'og:image',
		) as $key => $tag ) {
			if ( ! $doc['open_graph'][ $key ] ) {
				$missing_og[] = $tag;
			}
		}
		if ( ! empty( $missing_og ) ) {
			$this->add(
				array(
					'check'       => 'open-graph-missing',
					'severity'    => 'info',
					'title'       => __( 'Social preview tags missing', 'amplify-site-check' ),
					/* translators: %s: list of missing tags. */
					'explanation' => sprintf( __( 'This page is missing %s. A link shared in chat or social apps may show a thin preview.', 'amplify-site-check' ), implode( ', ', $missing_og ) ),
					'fix'         => __( 'WordPress does not add social preview tags on its own. Most SEO plugins add them; set a title, description and featured image for the page.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => implode( ', ', $missing_og ),
				)
			);
		}

		if ( ! $doc['has_favicon'] ) {
			$this->add(
				array(
					'check'       => 'favicon-missing',
					'severity'    => 'info',
					'title'       => __( 'Missing site icon', 'amplify-site-check' ),
					'explanation' => __( 'This page doesn’t link a favicon, so a browser tab may show a generic icon.', 'amplify-site-check' ),
					'fix'         => __( 'Upload a Site Icon: in a block theme go to Settings → General, or in a classic theme go to Appearance → Customize → Site Identity.', 'amplify-site-check' ),
					'page'        => $page['url'],
				)
			);
		}

		$invalid = 0;
		$typed   = false;
		foreach ( $doc['json_ld'] as $block ) {
			if ( ! $block['valid'] ) {
				++$invalid;
			} elseif ( $block['has_type'] ) {
				$typed = true;
			}
		}
		if ( $invalid > 0 ) {
			$this->add(
				array(
					'check'       => 'structured-data-invalid',
					'severity'    => 'error',
					'title'       => __( 'Structured data is not valid JSON', 'amplify-site-check' ),
					'explanation' => __( 'A JSON-LD block on this page doesn’t parse, so search engines ignore it.', 'amplify-site-check' ),
					'fix'         => __( 'Find the script of type application/ld+json, in a Custom HTML block, the theme or a plugin setting, and fix the JSON. It has to parse, and it should include @type.', 'amplify-site-check' ),
					'page'        => $page['url'],
					/* translators: %d: number of blocks. */
					'evidence'    => sprintf( _n( '%d JSON-LD block failed to parse', '%d JSON-LD blocks failed to parse', $invalid, 'amplify-site-check' ), $invalid ),
				)
			);
		}
		if ( ! $typed && ! $doc['has_microdata'] ) {
			if ( empty( $doc['json_ld'] ) ) {
				$this->add(
					array(
						'check'       => 'structured-data-missing',
						'severity'    => 'warning',
						'title'       => __( 'Missing structured data', 'amplify-site-check' ),
						'explanation' => __( 'This page has no JSON-LD and no microdata. A search result can still list the page, but it has less machine-readable detail.', 'amplify-site-check' ),
						'fix'         => __( 'Most SEO plugins add JSON-LD such as WebSite, Organization or Article. You can also add a script of type application/ld+json that matches the page. It must include @type.', 'amplify-site-check' ),
						'page'        => $page['url'],
					)
				);
			} elseif ( 0 === $invalid ) {
				$this->add(
					array(
						'check'       => 'structured-data-no-type',
						'severity'    => 'warning',
						'title'       => __( 'Structured data has no type', 'amplify-site-check' ),
						'explanation' => __( 'JSON-LD is present, but none of it has an @type, so it doesn’t name what the page is.', 'amplify-site-check' ),
						'fix'         => __( 'Add @type to the JSON-LD, for example WebSite, Organization, Article or LocalBusiness.', 'amplify-site-check' ),
						'page'        => $page['url'],
					)
				);
			}
		}
	}

	/**
	 * Speed hints.
	 *
	 * @param array $page Page.
	 * @param array $doc  Parsed page.
	 */
	private function speed_issues( array $page, array $doc ) {
		if ( $doc['blocking_scripts'] > 0 ) {
			$this->add(
				array(
					'check'       => 'render-blocking-scripts',
					'severity'    => 'info',
					/* translators: %d: number of scripts. */
					'title'       => sprintf( _n( '%d script blocks the first paint', '%d scripts block the first paint', $doc['blocking_scripts'], 'amplify-site-check' ), $doc['blocking_scripts'] ),
					'explanation' => __( 'These script files load in the head without async, defer or type=module, so the browser waits for them before drawing the page. This is a hint from the HTML, not a Lighthouse score.', 'amplify-site-check' ),
					'fix'         => __( 'Scripts come from the theme and plugins. Many performance plugins can defer them; plugin authors can load scripts in the footer or with the defer strategy in wp_enqueue_script().', 'amplify-site-check' ),
					'page'        => $page['url'],
					/* translators: %d: number of scripts. */
					'evidence'    => sprintf( _n( '%d blocking script in head', '%d blocking scripts in head', $doc['blocking_scripts'], 'amplify-site-check' ), $doc['blocking_scripts'] ),
				)
			);
		}

		$bytes = (int) $page['bytes'];
		if ( $page['truncated'] || $bytes > Amplify_Site_Check_Checks::LARGE_HTML_BYTES ) {
			$size = size_format( $bytes, 1 );
			$this->add(
				array(
					'check'       => 'html-large',
					'severity'    => 'info',
					'title'       => __( 'Large HTML document', 'amplify-site-check' ),
					/* translators: %s: size. */
					'explanation' => $page['truncated'] ? sprintf( __( 'Site Check stopped reading this page at %s, so later content was not checked. This is a file size, not a PageSpeed score.', 'amplify-site-check' ), $size ) : sprintf( __( 'The HTML of this page is %s, over the 500 KB hint. This is the document size, not a PageSpeed score.', 'amplify-site-check' ), $size ),
					'fix'         => __( 'Split very long pages, show fewer posts per archive page under Settings → Reading, and avoid pasting large blocks of inline code or base64 images.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $size,
				)
			);
		}

		if ( null !== $page['response_ms'] && $page['response_ms'] > Amplify_Site_Check_Checks::SLOW_RESPONSE_MS ) {
			$seconds = number_format_i18n( $page['response_ms'] / 1000, 1 );
			$this->add(
				array(
					'check'       => 'slow-response',
					'severity'    => 'info',
					'title'       => __( 'Slow response', 'amplify-site-check' ),
					/* translators: %s: seconds. */
					'explanation' => sprintf( __( 'This page took %s seconds to respond to Site Check. That is one request from the scanner, not a Core Web Vitals or PageSpeed result.', 'amplify-site-check' ), $seconds ),
					'fix'         => __( 'A page cache plugin, or caching at your host, usually helps most. Check for slow plugins if every page is slow.', 'amplify-site-check' ),
					'page'        => $page['url'],
					'evidence'    => $page['response_ms'] . ' ms',
				)
			);
		}
	}

	/**
	 * Whether a crawled page is an HTML document.
	 *
	 * @param array $page Page.
	 * @return bool
	 */
	private function is_html( array $page ) {
		$type = strtolower( (string) $page['content_type'] );
		if ( false !== strpos( $type, 'html' ) ) {
			return true;
		}
		if ( 0 === strpos( $type, 'image/' ) || false !== strpos( $type, 'pdf' ) || false !== strpos( $type, 'json' ) || false !== strpos( $type, 'css' ) ) {
			return false;
		}
		return (bool) preg_match( '/<!doctype\s+html|<html[\s>]|<head[\s>]|<body[\s>]/i', (string) $page['html'] );
	}

	/**
	 * Whether every address is on another site.
	 *
	 * @param string   $page_url Page address.
	 * @param string[] $urls     Addresses.
	 * @return bool
	 */
	private function all_external( $page_url, array $urls ) {
		foreach ( $urls as $url ) {
			if ( Amplify_Site_Check_Urls::same_site( $page_url, $url ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Multibyte-safe length.
	 *
	 * @param string $value Text.
	 * @return int
	 */
	private function length( $value ) {
		return (int) mb_strlen( (string) $value, 'UTF-8' );
	}

	/**
	 * Multibyte-safe lower case.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private function lower( $value ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $value, 'UTF-8' ) : strtolower( (string) $value );
	}

	/**
	 * Shorten text to a maximum length.
	 *
	 * @param string $value Text.
	 * @param int    $max   Maximum characters.
	 * @return string
	 */
	private function clip( $value, $max = 80 ) {
		$clean = Amplify_Site_Check_Urls::collapse( $value );
		if ( $this->length( $clean ) <= $max ) {
			return $clean;
		}
		return rtrim( mb_substr( $clean, 0, $max - 1, 'UTF-8' ) ) . '…';
	}

	/**
	 * Join a list for display, with "and N more" after the limit.
	 *
	 * @param string[] $items Items.
	 * @param int      $max   Items shown.
	 * @return string
	 */
	private function list_phrase( array $items, $max = 8 ) {
		$unique = array_values( array_unique( array_filter( $items, 'strlen' ) ) );
		$shown  = array();
		foreach ( array_slice( $unique, 0, $max ) as $item ) {
			$shown[] = $this->clip( $item, 120 );
		}
		$extra = count( $unique ) - count( $shown );
		if ( $extra <= 0 ) {
			return implode( ', ', $shown );
		}
		/* translators: 1: list of items, 2: number of further items. */
		return sprintf( __( '%1$s, and %2$d more', 'amplify-site-check' ), implode( ', ', $shown ), $extra );
	}
}
