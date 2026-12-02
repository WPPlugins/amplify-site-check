<?php
/**
 * Scan limits and the list of checks Site Check runs.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Limits and check definitions shared by the scanner, the analyzer and the admin page.
 */
class Amplify_Site_Check_Checks {

	/** Most pages one scan reads, the home page included. */
	const MAX_PAGES = 8;

	/** Most links and images one scan requests to see if they still work. */
	const MAX_RESOURCE_CHECKS = 12;

	/** Total web requests one scan may make, pages and link checks together. */
	const MAX_REQUESTS = 24;

	/** Requests kept back from page reading so some links and images get checked. */
	const RESOURCE_RESERVE = 8;

	/** Seconds to wait for one request. */
	const TIMEOUT = 8;

	/** Seconds after which the scan stops making new requests. */
	const SCAN_DEADLINE = 25;

	/** Most bytes read from one page. */
	const MAX_BYTES = 1500000;

	/**
	 * Largest body kept when only the status code is needed (HEAD or GET fallback).
	 * 1 MB, to avoid loading a large file into memory.
	 */
	const MAX_STATUS_BYTES = 1048576;

	/** Redirects followed for one address. */
	const MAX_REDIRECTS = 5;

	/** Links read per page. */
	const MAX_LINKS_PER_PAGE = 100;

	/** Images read per page. */
	const MAX_IMAGES_PER_PAGE = 50;

	/** A page slower than this, in milliseconds, gets a note. */
	const SLOW_RESPONSE_MS = 2000;

	/** HTML larger than this, in bytes, gets a note. */
	const LARGE_HTML_BYTES = 500000;

	const TITLE_MIN       = 15;
	const TITLE_MAX       = 60;
	const DESCRIPTION_MIN = 50;
	const DESCRIPTION_MAX = 160;

	/** Transient that holds the last report. */
	const TRANSIENT = 'amplify_site_check_report';

	/** How long the last report is kept, in seconds. */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Category labels keyed by slug.
	 *
	 * @return array<string,string>
	 */
	public static function categories() {
		return array(
			'links'      => __( 'Links and images', 'amplify-site-check' ),
			'text'       => __( 'Titles and descriptions', 'amplify-site-check' ),
			'headings'   => __( 'Headings', 'amplify-site-check' ),
			'structured' => __( 'Structured data', 'amplify-site-check' ),
			'setup'      => __( 'Page setup', 'amplify-site-check' ),
			'speed'      => __( 'Speed hints', 'amplify-site-check' ),
		);
	}

	/**
	 * Severity labels keyed by slug.
	 *
	 * @return array<string,string>
	 */
	public static function severities() {
		return array(
			'error'   => __( 'Error', 'amplify-site-check' ),
			'warning' => __( 'Warning', 'amplify-site-check' ),
			'info'    => __( 'Note', 'amplify-site-check' ),
		);
	}

	/**
	 * Every check the plugin runs: id => array( category, label ).
	 * If a check is not in this list, the plugin and the readme must not claim it.
	 *
	 * @return array<string,array{category:string,label:string}>
	 */
	public static function definitions() {
		return array(
			'page-http-error'            => array(
				'category' => 'links',
				'label'    => __( 'Page could not be read', 'amplify-site-check' ),
			),
			'title-missing'              => array(
				'category' => 'text',
				'label'    => __( 'Missing page title', 'amplify-site-check' ),
			),
			'title-multiple'             => array(
				'category' => 'text',
				'label'    => __( 'More than one title', 'amplify-site-check' ),
			),
			'title-length'               => array(
				'category' => 'text',
				'label'    => __( 'Title length', 'amplify-site-check' ),
			),
			'title-duplicate'            => array(
				'category' => 'text',
				'label'    => __( 'Duplicate page title', 'amplify-site-check' ),
			),
			'meta-description-missing'   => array(
				'category' => 'text',
				'label'    => __( 'Missing meta description', 'amplify-site-check' ),
			),
			'meta-description-multiple'  => array(
				'category' => 'text',
				'label'    => __( 'More than one meta description', 'amplify-site-check' ),
			),
			'meta-description-length'    => array(
				'category' => 'text',
				'label'    => __( 'Meta description length', 'amplify-site-check' ),
			),
			'meta-description-duplicate' => array(
				'category' => 'text',
				'label'    => __( 'Duplicate meta description', 'amplify-site-check' ),
			),
			'image-missing-alt'          => array(
				'category' => 'links',
				'label'    => __( 'Missing alt text', 'amplify-site-check' ),
			),
			'image-generic-alt'          => array(
				'category' => 'links',
				'label'    => __( 'Generic alt text', 'amplify-site-check' ),
			),
			'image-missing-src'          => array(
				'category' => 'links',
				'label'    => __( 'Image missing a source', 'amplify-site-check' ),
			),
			'image-broken'               => array(
				'category' => 'links',
				'label'    => __( 'Broken image', 'amplify-site-check' ),
			),
			'image-missing-dimensions'   => array(
				'category' => 'speed',
				'label'    => __( 'Image size not set', 'amplify-site-check' ),
			),
			'mixed-content'              => array(
				'category' => 'links',
				'label'    => __( 'Insecure embedded file', 'amplify-site-check' ),
			),
			'link-empty-href'            => array(
				'category' => 'links',
				'label'    => __( 'Link with no destination', 'amplify-site-check' ),
			),
			'link-empty-text'            => array(
				'category' => 'links',
				'label'    => __( 'Link with no name', 'amplify-site-check' ),
			),
			'link-hash'                  => array(
				'category' => 'links',
				'label'    => __( 'Link that goes nowhere', 'amplify-site-check' ),
			),
			'link-broken'                => array(
				'category' => 'links',
				'label'    => __( 'Broken link', 'amplify-site-check' ),
			),
			'heading-missing-h1'         => array(
				'category' => 'headings',
				'label'    => __( 'Missing H1', 'amplify-site-check' ),
			),
			'heading-multiple-h1'        => array(
				'category' => 'headings',
				'label'    => __( 'More than one H1', 'amplify-site-check' ),
			),
			'heading-skipped-level'      => array(
				'category' => 'headings',
				'label'    => __( 'Heading level skipped', 'amplify-site-check' ),
			),
			'structured-data-missing'    => array(
				'category' => 'structured',
				'label'    => __( 'Missing structured data', 'amplify-site-check' ),
			),
			'structured-data-invalid'    => array(
				'category' => 'structured',
				'label'    => __( 'Structured data is invalid JSON', 'amplify-site-check' ),
			),
			'structured-data-no-type'    => array(
				'category' => 'structured',
				'label'    => __( 'Structured data has no type', 'amplify-site-check' ),
			),
			'lang-missing'               => array(
				'category' => 'setup',
				'label'    => __( 'Missing language', 'amplify-site-check' ),
			),
			'canonical-missing'          => array(
				'category' => 'setup',
				'label'    => __( 'Missing canonical link', 'amplify-site-check' ),
			),
			'canonical-multiple'         => array(
				'category' => 'setup',
				'label'    => __( 'More than one canonical link', 'amplify-site-check' ),
			),
			'viewport-missing'           => array(
				'category' => 'setup',
				'label'    => __( 'Missing viewport', 'amplify-site-check' ),
			),
			'open-graph-missing'         => array(
				'category' => 'setup',
				'label'    => __( 'Missing social preview tags', 'amplify-site-check' ),
			),
			'favicon-missing'            => array(
				'category' => 'setup',
				'label'    => __( 'Missing site icon', 'amplify-site-check' ),
			),
			'render-blocking-scripts'    => array(
				'category' => 'speed',
				'label'    => __( 'Scripts block the first paint', 'amplify-site-check' ),
			),
			'html-large'                 => array(
				'category' => 'speed',
				'label'    => __( 'Large HTML', 'amplify-site-check' ),
			),
			'slow-response'              => array(
				'category' => 'speed',
				'label'    => __( 'Slow response', 'amplify-site-check' ),
			),
		);
	}

	/**
	 * Category slug for a check id.
	 *
	 * @param string $check_id Check id.
	 * @return string
	 */
	public static function category_of( $check_id ) {
		$definitions = self::definitions();
		return isset( $definitions[ $check_id ] ) ? $definitions[ $check_id ]['category'] : 'setup';
	}
}
