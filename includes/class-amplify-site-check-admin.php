<?php
/**
 * The Tools → Site Check screen.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page, scan handler and assets.
 */
class Amplify_Site_Check_Admin {

	const SLUG       = 'amplify-site-check';
	const CAPABILITY = 'manage_options';
	const SCAN       = 'amplify_site_check_scan';
	const CLEAR      = 'amplify_site_check_clear';

	/**
	 * Screen hook suffix returned by add_management_page().
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_' . self::SCAN, array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_' . self::CLEAR, array( __CLASS__, 'handle_clear' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AMPLIFY_SITE_CHECK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add Tools → Site Check.
	 */
	public static function menu() {
		self::$hook = (string) add_management_page(
			__( 'Amplify Site Check', 'amplify-site-check' ),
			__( 'Site Check', 'amplify-site-check' ),
			self::CAPABILITY,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Link to the screen from the Plugins list.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		if ( current_user_can( self::CAPABILITY ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Run a scan', 'amplify-site-check' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Load CSS and JS on this screen only.
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'amplify-site-check', AMPLIFY_SITE_CHECK_URL . 'assets/admin.css', array(), AMPLIFY_SITE_CHECK_VERSION );
		wp_enqueue_script( 'amplify-site-check', AMPLIFY_SITE_CHECK_URL . 'assets/admin.js', array(), AMPLIFY_SITE_CHECK_VERSION, true );
	}

	/**
	 * Address of the screen.
	 *
	 * @return string
	 */
	private static function page_url() {
		return admin_url( 'tools.php?page=' . self::SLUG );
	}

	/**
	 * Run a scan, cache the report, and go back to the screen.
	 */
	public static function handle_scan() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to run Site Check.', 'amplify-site-check' ), 403 );
		}
		check_admin_referer( self::SCAN );

		$check_external = isset( $_POST['check_external'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['check_external'] ) );

		if ( ! Amplify_Site_Check_Parser::available() ) {
			$report = array(
				'error'      => __( 'Site Check needs the PHP DOM extension, which is not available on this server. Ask your host to enable it.', 'amplify-site-check' ),
				'scanned_at' => time(),
			);
		} else {
			try {
				$scanner  = new Amplify_Site_Check_Scanner();
				$analyzer = new Amplify_Site_Check_Analyzer();
				$report   = $analyzer->analyze( $scanner->crawl( array( 'check_external' => $check_external ) ) );
			} catch ( Amplify_Site_Check_Scan_Exception $e ) {
				$report = array(
					'error'      => sprintf(
						/* translators: %s: reason. */
						__( 'Site Check could not open the home page of this site. %s Some hosts block requests from a site to itself; a security plugin or maintenance mode can do the same.', 'amplify-site-check' ),
						$e->getMessage()
					),
					'scanned_at' => time(),
				);
			}
		}

		set_transient( Amplify_Site_Check_Checks::TRANSIENT, $report, Amplify_Site_Check_Checks::CACHE_TTL );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Forget the cached report.
	 */
	public static function handle_clear() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to run Site Check.', 'amplify-site-check' ), 403 );
		}
		check_admin_referer( self::CLEAR );
		delete_transient( Amplify_Site_Check_Checks::TRANSIENT );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to run Site Check.', 'amplify-site-check' ), 403 );
		}
		$report = get_transient( Amplify_Site_Check_Checks::TRANSIENT );
		if ( ! is_array( $report ) ) {
			$report = null;
		}
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$port = wp_parse_url( home_url( '/' ), PHP_URL_PORT );
		if ( $port ) {
			$host .= ':' . $port;
		}
		?>
		<div class="wrap amplify-sc">
			<div class="amplify-sc__header">
				<img class="amplify-sc__logo" src="<?php echo esc_url( AMPLIFY_SITE_CHECK_URL . 'assets/icon-64.png' ); ?>" width="40" height="40" alt="" />
				<div class="amplify-sc__titles">
					<p class="amplify-sc__eyebrow"><?php esc_html_e( 'Amplify', 'amplify-site-check' ); ?></p>
					<h1 class="amplify-sc__title"><?php esc_html_e( 'Site Check', 'amplify-site-check' ); ?></h1>
				</div>
				<div class="amplify-sc__actions">
					<?php if ( $report && empty( $report['error'] ) && ! empty( $report['issues'] ) ) : ?>
						<a class="amplify-sc__amplify-link" href="https://amplify.is" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get Amplify to fix it', 'amplify-site-check' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'amplify-site-check' ); ?></span></a>
					<?php endif; ?>
					<?php
					if ( $report ) {
						self::scan_form( __( 'Scan again', 'amplify-site-check' ), ! empty( $report['check_external'] ), true );
					}
					?>
				</div>
			</div>
			<hr class="wp-header-end" />

			<p class="amplify-sc__lead">
				<?php
				printf(
					/* translators: 1: site host, 2: page limit. */
					esc_html__( 'Checks up to %2$d published pages of %1$s for broken links and images, missing titles, descriptions and alt text, and other common problems. The scan only reads public pages; it does not change your site and sends nothing to Amplify.', 'amplify-site-check' ),
					'<strong>' . esc_html( $host ) . '</strong>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in place.
					(int) Amplify_Site_Check_Checks::MAX_PAGES
				);
				?>
			</p>

			<?php
			if ( ! $report ) {
				self::render_start();
			} elseif ( ! empty( $report['error'] ) ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( $report['error'] ) . '</p></div>';
				self::render_start();
			} else {
				self::render_report( $report );
			}
			?>
			<div class="amplify-sc__progress" hidden>
				<span class="spinner is-active"></span>
				<?php esc_html_e( 'Scanning… this can take up to 30 seconds.', 'amplify-site-check' ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Scan button form.
	 *
	 * @param string $label    Button label.
	 * @param bool   $external Whether the external-links box starts ticked.
	 * @param bool   $compact  Whether to show the compact header form.
	 */
	private static function scan_form( $label, $external, $compact ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="amplify-sc__scan-form<?php echo $compact ? ' is-compact' : ''; ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SCAN ); ?>" />
			<?php wp_nonce_field( self::SCAN ); ?>
			<?php if ( $compact ) : ?>
				<input type="hidden" name="check_external" value="<?php echo $external ? '1' : '0'; ?>" />
			<?php else : ?>
				<label class="amplify-sc__checkbox">
					<input type="checkbox" name="check_external" value="1" <?php checked( $external ); ?> />
					<?php esc_html_e( 'Also check links to other sites', 'amplify-site-check' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Off by default. When ticked, Site Check sends one request to each linked address on another site to see if it still works.', 'amplify-site-check' ); ?></p>
			<?php endif; ?>
			<button type="submit" class="button <?php echo $compact ? 'button-secondary' : 'button-primary button-hero'; ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Screen before the first scan.
	 */
	private static function render_start() {
		?>
		<div class="amplify-sc__start">
			<h2><?php esc_html_e( 'Run your first scan', 'amplify-site-check' ); ?></h2>
			<ul class="amplify-sc__bullets">
				<li><?php esc_html_e( 'Reads the home page, published pages and recent posts, up to 8 pages.', 'amplify-site-check' ); ?></li>
				<li><?php esc_html_e( 'Checks up to 12 links and images on this site to see if they still work.', 'amplify-site-check' ); ?></li>
				<li><?php esc_html_e( 'Lists each problem by severity, with how to fix it in WordPress.', 'amplify-site-check' ); ?></li>
				<li><?php esc_html_e( 'The last report is kept for one hour so you can come back to it. Nothing else is stored.', 'amplify-site-check' ); ?></li>
			</ul>
			<?php self::scan_form( __( 'Scan this site', 'amplify-site-check' ), false, false ); ?>
		</div>
		<?php
	}

	/**
	 * Render a finished report.
	 *
	 * @param array $report Report.
	 */
	private static function render_report( array $report ) {
		$severities = Amplify_Site_Check_Checks::severities();
		$categories = Amplify_Site_Check_Checks::categories();
		$summary    = $report['summary'];
		$total      = count( $report['issues'] );
		$used       = array();
		foreach ( $report['issues'] as $issue ) {
			$used[ $issue['category'] ] = true;
		}
		?>
		<div class="amplify-sc__cards">
			<div class="amplify-sc__card is-error"><span class="amplify-sc__count"><?php echo esc_html( number_format_i18n( $summary['error'] ) ); ?></span> <?php echo esc_html( _n( 'Error', 'Errors', $summary['error'], 'amplify-site-check' ) ); ?></div>
			<div class="amplify-sc__card is-warning"><span class="amplify-sc__count"><?php echo esc_html( number_format_i18n( $summary['warning'] ) ); ?></span> <?php echo esc_html( _n( 'Warning', 'Warnings', $summary['warning'], 'amplify-site-check' ) ); ?></div>
			<div class="amplify-sc__card is-info"><span class="amplify-sc__count"><?php echo esc_html( number_format_i18n( $summary['info'] ) ); ?></span> <?php echo esc_html( _n( 'Note', 'Notes', $summary['info'], 'amplify-site-check' ) ); ?></div>
			<div class="amplify-sc__card"><span class="amplify-sc__count"><?php echo esc_html( number_format_i18n( count( $report['pages'] ) ) ); ?></span> <?php echo esc_html( _n( 'Page read', 'Pages read', count( $report['pages'] ), 'amplify-site-check' ) ); ?></div>
		</div>

		<p class="amplify-sc__meta">
			<?php
			printf(
				/* translators: 1: time since the scan, 2: number of links and images checked. */
				esc_html__( 'Scanned %1$s ago. %2$s', 'amplify-site-check' ),
				esc_html( human_time_diff( (int) $report['scanned_at'] ) ),
				esc_html(
					sprintf(
						/* translators: %d: number of links and images. */
						_n( '%d link or image checked.', '%d links and images checked.', (int) $report['resources_checked'], 'amplify-site-check' ),
						(int) $report['resources_checked']
					)
				)
			);
			?>
		</p>

		<?php if ( 0 === $total ) : ?>
			<div class="amplify-sc__empty">
				<h2><?php esc_html_e( 'No issues found', 'amplify-site-check' ); ?></h2>
				<p><?php esc_html_e( 'Site Check found nothing to fix on the pages it read. Scan again after you publish changes.', 'amplify-site-check' ); ?></p>
			</div>
		<?php else : ?>
			<div class="amplify-sc__filters" role="group" aria-label="<?php esc_attr_e( 'Filter issues', 'amplify-site-check' ); ?>">
				<div class="amplify-sc__pills">
					<button type="button" class="amplify-sc__pill is-active" data-severity="" aria-pressed="true"><?php esc_html_e( 'All', 'amplify-site-check' ); ?> <span><?php echo esc_html( number_format_i18n( $total ) ); ?></span></button>
					<?php foreach ( $severities as $key => $label ) : ?>
						<button type="button" class="amplify-sc__pill is-<?php echo esc_attr( $key ); ?>" data-severity="<?php echo esc_attr( $key ); ?>" aria-pressed="false">
							<?php
							$plural = array(
								'error'   => __( 'Errors', 'amplify-site-check' ),
								'warning' => __( 'Warnings', 'amplify-site-check' ),
								'info'    => __( 'Notes', 'amplify-site-check' ),
							);
							echo esc_html( $plural[ $key ] );
							?>
							<span><?php echo esc_html( number_format_i18n( $summary[ $key ] ) ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
				<label class="amplify-sc__select">
					<span><?php esc_html_e( 'Type', 'amplify-site-check' ); ?></span>
					<select data-filter="category">
						<option value=""><?php esc_html_e( 'All types', 'amplify-site-check' ); ?></option>
						<?php foreach ( $categories as $key => $label ) : ?>
							<?php if ( isset( $used[ $key ] ) ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="amplify-sc__select">
					<span><?php esc_html_e( 'Page', 'amplify-site-check' ); ?></span>
					<select data-filter="page">
						<option value=""><?php esc_html_e( 'All pages', 'amplify-site-check' ); ?></option>
						<?php foreach ( $report['pages'] as $page ) : ?>
							<option value="<?php echo esc_attr( $page['url'] ); ?>"><?php echo esc_html( Amplify_Site_Check_Urls::display( $page['url'] ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>

			<p class="amplify-sc__none" hidden><?php esc_html_e( 'No issues match these filters.', 'amplify-site-check' ); ?></p>

			<ul class="amplify-sc__issues">
				<?php foreach ( $report['issues'] as $issue ) : ?>
					<li class="amplify-sc__issue is-<?php echo esc_attr( $issue['severity'] ); ?>" data-severity="<?php echo esc_attr( $issue['severity'] ); ?>" data-category="<?php echo esc_attr( $issue['category'] ); ?>" data-pages="<?php echo esc_attr( (string) wp_json_encode( array_values( $issue['pages'] ) ) ); ?>">
						<div class="amplify-sc__issue-head">
							<span class="amplify-sc__badge is-<?php echo esc_attr( $issue['severity'] ); ?>"><?php echo esc_html( $severities[ $issue['severity'] ] ); ?></span>
							<h3 class="amplify-sc__issue-title"><?php echo esc_html( $issue['title'] ); ?></h3>
							<span class="amplify-sc__category"><?php echo esc_html( isset( $categories[ $issue['category'] ] ) ? $categories[ $issue['category'] ] : '' ); ?></span>
						</div>
						<?php if ( ! empty( $issue['page'] ) ) : ?>
							<a class="amplify-sc__page" href="<?php echo esc_url( $issue['page'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( Amplify_Site_Check_Urls::display( $issue['page'] ) ); ?></a>
						<?php endif; ?>
						<p><?php echo esc_html( $issue['explanation'] ); ?></p>
						<p class="amplify-sc__fix"><strong><?php esc_html_e( 'How to fix it:', 'amplify-site-check' ); ?></strong> <?php echo esc_html( $issue['fix'] ); ?></p>
						<?php if ( '' !== $issue['evidence'] ) : ?>
							<p class="amplify-sc__evidence"><?php echo esc_html( $issue['evidence'] ); ?></p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( ! empty( $report['notes'] ) ) : ?>
			<div class="amplify-sc__notes">
				<h2><?php esc_html_e( 'About this scan', 'amplify-site-check' ); ?></h2>
				<ul>
					<?php foreach ( $report['notes'] as $note ) : ?>
						<li><?php echo esc_html( $note ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<details class="amplify-sc__pages">
			<summary><?php esc_html_e( 'Pages read', 'amplify-site-check' ); ?></summary>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Address', 'amplify-site-check' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'amplify-site-check' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Title', 'amplify-site-check' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Response', 'amplify-site-check' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $report['pages'] as $page ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( $page['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( Amplify_Site_Check_Urls::display( $page['url'] ) ); ?></a></td>
							<td><?php echo esc_html( (string) $page['status'] ); ?></td>
							<td><?php echo esc_html( $page['title'] ); ?></td>
							<td>
							<?php
							/* translators: %d: milliseconds. */
							echo esc_html( sprintf( __( '%d ms', 'amplify-site-check' ), (int) $page['response_ms'] ) );
							?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</details>

		<div class="amplify-sc__footer">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR ); ?>" />
				<?php wp_nonce_field( self::CLEAR ); ?>
				<button type="submit" class="button-link"><?php esc_html_e( 'Clear this report', 'amplify-site-check' ); ?></button>
			</form>
			<?php if ( $total > 0 ) : ?>
				<p>
					<?php esc_html_e( 'Rather not fix these yourself?', 'amplify-site-check' ); ?>
					<a href="https://amplify.is" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Amplify can do it for you.', 'amplify-site-check' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'amplify-site-check' ); ?></span></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
