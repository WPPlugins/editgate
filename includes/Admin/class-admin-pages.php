<?php
/**
 * EditGate admin screens (site + network), "Client Lens" design.
 *
 * Layout: WordPress notices first (above everything), then the EditGate header card with tabs,
 * then the active screen. Every form posts to the handlers in Admin_Controller.
 *
 * @package EditGate
 */

namespace EditGate\Admin;

use EditGate\Core\Presets;
use EditGate\Snapshot_Manager;
use EditGate\Snapshot_Preview;
use EditGate\Settings;

defined( 'ABSPATH' ) || exit;

final class Admin_Pages {

	/**
	 * Old tab slugs that still resolve (bookmarks, old redirects).
	 */
	const LEGACY_TABS = array(
		'history' => 'snapshots',
	);

	/**
	 * Cached settings for this request.
	 *
	 * @var array
	 */
	private $settings = array();

	/* --------------------------------------------------------------------- */
	/* Entry points                                                          */
	/* --------------------------------------------------------------------- */

	/**
	 * Renders the site-level EditGate screen.
	 *
	 * @param string $tab Requested tab slug.
	 * @return void
	 */
	public function render_site( $tab ) {
		$this->load_settings();
		$tabs           = $this->site_tabs();
		if ( isset( self::LEGACY_TABS[ $tab ] ) ) {
			$tab = self::LEGACY_TABS[ $tab ];
		}
		if ( 'plans' !== $tab && ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}

		$this->open_wrap();
		$this->header( $tab, $tabs, false );
		echo '<div class="eg-body">';
		switch ( $tab ) {
			case 'pages':
				$this->tab_pages();
				break;
			case 'roles':
				$this->tab_roles();
				break;
			case 'snapshots':
				$this->tab_snapshots();
				break;
			case 'settings':
				$this->tab_settings();
				break;
			case 'plans':
				$this->tab_plans();
				break;
			default:
				$this->tab_overview();
				break;
		}
		echo '</div></div>';
	}

	/**
	 * Renders the Network Admin EditGate screen.
	 *
	 * @param string $tab Requested tab slug.
	 * @return void
	 */
	public function render_network( $tab ) {
		$this->load_settings();
		$tabs           = array(
			'sites'    => array(
				'label'   => __( 'Sites', 'editgate' ),
				'feature' => '',
			),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'sites';
		}

		$this->open_wrap();
		$this->header( $tab, $tabs, true );
		echo '<div class="eg-body">';
		$this->network_sites();
		echo '</div></div>';
	}

	/* --------------------------------------------------------------------- */
	/* Frame: wrap, notices, header                                          */
	/* --------------------------------------------------------------------- */

	/**
	 * Loads settings and makes sure the keys the screens read exist.
	 *
	 * @return void
	 */
	private function load_settings() {
		$this->settings = Settings::get_all();
		if ( ! isset( $this->settings['roles'] ) || ! is_array( $this->settings['roles'] ) ) {
			$this->settings['roles'] = array();
		}
	}

	/**
	 * Site tabs: slug => label.
	 *
	 * @return array
	 */
	private function site_tabs() {
		$tabs = array(
			'overview' => array( 'label' => __( 'Overview', 'editgate' ), 'feature' => '' ),
			'pages'    => array( 'label' => __( 'Protected pages', 'editgate' ), 'feature' => '' ),
			'roles'    => array( 'label' => __( 'Role guardrails', 'editgate' ), 'feature' => '' ),
		);
		$tabs['snapshots'] = array( 'label' => __( 'Snapshots', 'editgate' ), 'feature' => '' );
		$tabs['settings'] = array( 'label' => __( 'Settings', 'editgate' ), 'feature' => '' );
		return $tabs;
	}

	/**
	 * Opens the wrap. The header-end marker comes first so WordPress (and Freemius) place every
	 * admin notice above the EditGate dashboard instead of inside it.
	 *
	 * @return void
	 */
	private function open_wrap() {
		echo '<div class="wrap eg-wrap">';
		echo '<hr class="wp-header-end" />';
		$this->notices();
	}

	/**
	 * Prints EditGate's own result notices (above the header, with the rest).
	 *
	 * @return void
	 */
	private function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$messages = array();
		if ( ! empty( $_GET['updated'] ) ) {
			$messages[] = array( 'success', __( 'EditGate settings saved.', 'editgate' ) );
		}
		if ( ! empty( $_GET['restored'] ) ) {
			$messages[] = array( 'success', __( 'Snapshot restored and Elementor CSS cache cleared.', 'editgate' ) );
		}
		if ( isset( $_GET['protected'] ) ) {
			$count      = (int) $_GET['protected'];
			$messages[] = array(
				'success',
				/* translators: %d: number of pages */
				sprintf( _n( '%d page protected.', '%d pages protected.', $count, 'editgate' ), $count ),
			);
		}
		if ( ! empty( $_GET['error'] ) ) {
			$messages[] = array( 'error', rawurldecode( sanitize_text_field( (string) wp_unslash( $_GET['error'] ) ) ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		foreach ( $messages as $m ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $m[0] ),
				esc_html( $m[1] )
			);
		}
	}

	/**
	 * Header card: brand, status, primary action, and the tab bar.
	 *
	 * @param string $active  Active tab slug.
	 * @param array  $tabs    Tabs.
	 * @param bool   $network Network Admin variant.
	 * @return void
	 */
	private function header( $active, array $tabs, $network ) {
		$brand   = 'EditGate';
		$enabled = ! empty( $this->settings['enabled'] );
		?>
		<header class="eg-head">
			<div class="eg-head__top">
				<div class="eg-head__brand">
						<img class="eg-head__logo" src="<?php echo esc_url( EDITGATE_URL . 'assets/img/editgate.png' ); ?>" alt="" width="40" height="40" />
					<div class="eg-head__text">
						<div class="eg-head__line">
							<h1 class="eg-head__name"><?php echo esc_html( $brand ); ?></h1>
							<?php if ( $network ) : ?>
								<span class="eg-head__badge"><?php esc_html_e( 'Network admin', 'editgate' ); ?></span>
							<?php endif; ?>
						</div>
						<p class="eg-head__sub">
							<?php esc_html_e( 'Client guardrails for Elementor', 'editgate' ); ?>
								<span aria-hidden="true">·</span> <?php esc_html_e( 'by Persjay Apps', 'editgate' ); ?>
						</p>
					</div>
				</div>
				<div class="eg-head__meta">
					<?php if ( ! $network ) : ?>
						<?php if ( $enabled ) : ?>
							<span class="eg-pill eg-pill--ok"><span class="eg-dot eg-dot--ok" aria-hidden="true"></span><?php esc_html_e( 'Save Guard on', 'editgate' ); ?></span>
						<?php else : ?>
							<a class="eg-pill eg-pill--warn" href="<?php echo esc_url( $this->url( 'settings' ) ); ?>"><span class="eg-dot eg-dot--warn" aria-hidden="true"></span><?php esc_html_e( 'Guardrails paused', 'editgate' ); ?></a>
						<?php endif; ?>
						<a class="eg-pill eg-pill--plan" href="<?php echo esc_url( $this->url( 'plans' ) ); ?>"><?php esc_html_e( 'EditGate Pro', 'editgate' ); ?></a>
						<?php $this->header_action(); ?>
					<?php endif; ?>
				</div>
			</div>
			<nav class="eg-tabs" aria-label="<?php esc_attr_e( 'EditGate sections', 'editgate' ); ?>">
				<?php foreach ( $tabs as $slug => $tab ) : ?>
					<?php
					$href = $network
						? add_query_arg( array( 'page' => 'editgate', 'tab' => $slug ), network_admin_url( 'admin.php' ) )
						: $this->url( $slug );
					?>
					<a class="eg-tab<?php echo $active === $slug ? ' is-active' : ''; ?>" href="<?php echo esc_url( $href ); ?>"<?php echo $active === $slug ? ' aria-current="page"' : ''; ?>>
						<?php echo esc_html( $tab['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
		</header>
		<?php
	}

	/**
	 * Header primary action: a shortcut to protect a page while none is protected.
	 *
	 * @return void
	 */
	private function header_action() {
		$ids = Settings::get_protected_page_ids();
		if ( empty( $ids ) ) {
			printf(
				'<a class="eg-btn eg-btn--primary" href="%s">%s</a>',
				esc_url( $this->url( 'pages' ) ),
				esc_html__( 'Protect a page', 'editgate' )
			);
			return;
		}
	}

	/* --------------------------------------------------------------------- */
	/* Overview                                                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Overview: open-page warning, stats, client lens, recent activity.
	 *
	 * @return void
	 */
	private function tab_overview() {
		$pages         = $this->elementor_pages();
		$protected_ids = Settings::get_protected_page_ids();
		$open          = array();
		foreach ( $pages as $p ) {
			if ( ! in_array( (int) $p->ID, $protected_ids, true ) ) {
				$open[] = $p;
			}
		}
		$roles      = $this->role_names();
		$restricted = array();
		foreach ( $this->settings['roles'] as $slug => $rule ) {
			if ( ! empty( $rule['enabled'] ) && isset( $roles[ $slug ] ) ) {
				$restricted[ $slug ] = $roles[ $slug ];
			}
		}
		$can_snap  = class_exists( 'EditGate\\Snapshot_Manager' );
		$snaps     = $can_snap ? \EditGate\Snapshot_Manager::list_recent( 0, 4 ) : array();
		$snapshot_total = $can_snap ? array_sum( Snapshot_Manager::page_counts() ) : 0;
		$total = count( $pages );
		$pct   = $total > 0 ? (int) round( ( $total - count( $open ) ) / $total * 100 ) : 0;
		?>
		<?php if ( ! empty( $open ) ) : ?>
			<div class="eg-alert">
				<span class="dashicons dashicons-unlock" aria-hidden="true"></span>
				<p>
					<strong>
						<?php
						/* translators: %d: number of pages */
						echo esc_html( sprintf( _n( '%d Elementor page is still open.', '%d Elementor pages are still open.', count( $open ), 'editgate' ), count( $open ) ) );
						?>
					</strong>
					<?php
					$names = wp_list_pluck( array_slice( $open, 0, 3 ), 'post_title' );
					/* translators: %s: page titles */
					echo esc_html( sprintf( __( 'Page-specific protection is off for %s.', 'editgate' ), implode( ', ', array_map( array( $this, 'title_or_untitled' ), $names ) ) . ( count( $open ) > 3 ? '…' : '' ) ) );
					?>
				</p>
				<a class="eg-btn eg-btn--dark" href="<?php echo esc_url( $this->url( 'pages', array( 'status' => 'open' ) ) ); ?>"><?php esc_html_e( 'Protect them', 'editgate' ); ?></a>
			</div>
		<?php endif; ?>

		<div class="eg-stats eg-stats--3">
			<div class="eg-stat">
				<div class="eg-stat__label"><?php esc_html_e( 'Protected pages', 'editgate' ); ?></div>
				<div class="eg-stat__value"><?php echo (int) ( $total - count( $open ) ); ?> <small>/ <?php echo (int) $total; ?></small></div>
				<div class="eg-meter" aria-hidden="true"><span style="width:<?php echo (int) $pct; ?>%"></span></div>
			</div>
			<div class="eg-stat">
				<div class="eg-stat__label"><?php esc_html_e( 'Restricted roles', 'editgate' ); ?></div>
				<div class="eg-stat__value"><?php echo (int) count( $restricted ); ?></div>
				<div class="eg-stat__note"><?php echo esc_html( empty( $restricted ) ? __( 'None yet', 'editgate' ) : implode( ', ', array_map( 'translate_user_role', $restricted ) ) ); ?></div>
			</div>
			<div class="eg-stat">
				<div class="eg-stat__label"><?php esc_html_e( 'Snapshots', 'editgate' ); ?></div>
				<?php if ( $can_snap ) : ?>
					<div class="eg-stat__value"><?php echo (int) $snapshot_total; ?></div>
					<div class="eg-stat__note">
						<?php
						echo empty( $snaps )
							? esc_html__( 'None captured yet', 'editgate' )
							/* translators: %s: human time difference */
							: esc_html( sprintf( __( 'Latest %s ago', 'editgate' ), $this->ago( $snaps[0]['created_at'] ) ) );
						?>
					</div>
				<?php else : ?>
					<div class="eg-stat__value eg-stat__value--muted">—</div>
					<div class="eg-stat__note"><?php esc_html_e( 'Snapshots unavailable', 'editgate' ); ?></div>
				<?php endif; ?>
			</div>
		</div>

		<?php $this->client_lens( $roles ); ?>

		<div class="eg-split">

			<section class="eg-card">
				<div class="eg-card__head">
					<h2><?php esc_html_e( 'Latest snapshots', 'editgate' ); ?></h2>
					<?php if ( $can_snap ) : ?>
						<a href="<?php echo esc_url( $this->url( 'snapshots' ) ); ?>"><?php esc_html_e( 'All snapshots →', 'editgate' ); ?></a>
					<?php endif; ?>
				</div>
				<?php if ( ! $can_snap ) : ?>
					<p class="eg-muted"><?php esc_html_e( 'Snapshot storage is unavailable.', 'editgate' ); ?></p>
				<?php elseif ( empty( $snaps ) ) : ?>
					<p class="eg-muted"><?php esc_html_e( 'No snapshots yet. One is captured right before a restricted user saves a page.', 'editgate' ); ?></p>
				<?php else : ?>
					<ol class="eg-timeline">
						<?php foreach ( array_slice( $snaps, 0, 4 ) as $i => $snap ) : ?>
							<li class="<?php echo 0 === $i ? 'is-latest' : ''; ?>">
								<strong><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'editgate' ), $this->ago( $snap['created_at'] ) ) ); ?></strong>
								<span class="eg-muted eg-small"><?php echo esc_html( $this->post_title( (int) $snap['post_id'] ) ); ?></span>
								<a class="eg-small" href="<?php echo esc_url( $this->url( 'snapshots', array( 'snap_post' => (int) $snap['post_id'] ) ) ); ?>"><?php esc_html_e( 'View', 'editgate' ); ?></a>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Client lens: pick a role, flip its guardrails (saved instantly) and watch a mock Elementor
	 * editor show what each one does.
	 *
	 * @param array $roles Role slug => name (no administrator).
	 * @return void
	 */
	private function client_lens( array $roles ) {
		$master = ! empty( $this->settings['enabled'] );
		$first  = (string) key( $roles );
		foreach ( $roles as $slug => $name ) {
			if ( ! empty( $this->settings['roles'][ $slug ]['enabled'] ) ) {
				$first = (string) $slug;
				break;
			}
		}
		// key => [label, '' or the paid feature it needs, hint].
		$rows = array(
			'hide_style_tab'        => array( __( 'Hide Style tab', 'editgate' ), '' ),
			'hide_advanced_tab'     => array( __( 'Hide Advanced tab', 'editgate' ), '' ),
			'hide_site_settings'    => array( __( 'Hide Site Settings', 'editgate' ), '', __( 'Global colors, fonts & theme styles. Page Settings stay editable.', 'editgate' ) ),
			'lock_page_layout'      => array( __( 'Lock page layout', 'editgate' ), '', __( 'Page template (e.g. Canvas) and Hide Title in Page Settings', 'editgate' ) ),
			'enforce_save_guard'    => array( __( 'Server-side Save Guard', 'editgate' ), '' ),
		);
		?>
		<section class="eg-card eg-lens" data-eg-lens data-eg-master="<?php echo $master ? '1' : '0'; ?>">
			<div class="eg-lens__head">
				<div>
					<h2><?php esc_html_e( 'Client lens', 'editgate' ); ?></h2>
					<p class="eg-muted"><?php esc_html_e( 'Flip a guardrail and watch what it does in the editor. Changes save right away.', 'editgate' ); ?></p>
				</div>
				<div class="eg-seg" role="group" aria-label="<?php esc_attr_e( 'See the editor as', 'editgate' ); ?>">
					<?php foreach ( $roles as $slug => $name ) : ?>
						<button type="button" class="eg-seg__btn" data-eg-lens-role="<?php echo esc_attr( $slug ); ?>" aria-pressed="<?php echo $slug === $first ? 'true' : 'false'; ?>"><?php echo esc_html( translate_user_role( $name ) ); ?></button>
					<?php endforeach; ?>
				</div>
			</div>
			<?php if ( ! $master ) : ?>
				<p class="eg-lens__off eg-lens__off--bar">
					<?php esc_html_e( 'EditGate is paused for every role, so the preview shows the editor without guardrails.', 'editgate' ); ?>
					<a href="<?php echo esc_url( $this->url( 'settings' ) ); ?>"><?php esc_html_e( 'Turn it back on in Settings', 'editgate' ); ?></a>
				</p>
			<?php endif; ?>
			<?php foreach ( $roles as $slug => $name ) : ?>
				<?php
				$rule    = isset( $this->settings['roles'][ $slug ] ) ? $this->settings['roles'][ $slug ] : array_merge( Settings::default_role_rule(), array( 'enabled' => false ) );
				$role_on = $master && ! empty( $rule['enabled'] );
				$label   = translate_user_role( $name );
				?>
				<div class="eg-lens__body" data-eg-lens-panel="<?php echo esc_attr( $slug ); ?>"<?php echo $slug === $first ? '' : ' hidden'; ?>>
					<div class="eg-lens__rules">
						<label class="eg-toggle eg-toggle--role">
							<span class="eg-toggle__text">
								<span class="eg-toggle__label">
									<?php
									/* translators: %s: role name */
									echo esc_html( sprintf( __( 'Guardrails for %s', 'editgate' ), $label ) );
									?>
								</span>
								<span class="eg-muted eg-small"><?php esc_html_e( 'Off means this role can edit everything Elementor allows', 'editgate' ); ?></span>
							</span>
							<input type="checkbox" data-eg-lens-field="enabled" data-role="<?php echo esc_attr( $slug ); ?>" <?php checked( ! empty( $rule['enabled'] ) ); ?> />
						</label>
						<div class="eg-toggles eg-lens__list" data-eg-lens-list>
							<?php foreach ( $rows as $key => $row ) : ?>
								<label class="eg-toggle" data-eg-spot="<?php echo esc_attr( $key ); ?>">
									<span class="eg-toggle__text">
										<span class="eg-toggle__label"><?php echo esc_html( $row[0] ); ?>
										</span>
										<?php if ( isset( $row[2] ) && '' !== $row[2] ) : ?>
											<span class="eg-muted eg-small"><?php echo esc_html( $row[2] ); ?></span>
										<?php endif; ?>
									</span>
									<input type="checkbox" data-eg-lens-field="<?php echo esc_attr( $key ); ?>" data-role="<?php echo esc_attr( $slug ); ?>" <?php checked( ! empty( $rule[ $key ] ) ); ?> />
								</label>
							<?php endforeach; ?>
						</div>
						<div class="eg-lens__foot">
							<a class="eg-link-strong" href="<?php echo esc_url( $this->url( 'roles', array( 'role' => $slug ) ) ); ?>">
								<?php
								/* translators: %s: role name */
								echo esc_html( sprintf( __( 'All guardrails for %s →', 'editgate' ), $label ) );
								?>
							</a>
							<span class="eg-lens__status" data-eg-lens-status role="status" aria-live="polite"></span>
						</div>
					</div>

					<div class="eg-lens__preview" aria-hidden="true">
						<div class="eg-lens__kicker"><?php esc_html_e( 'Elementor editor preview', 'editgate' ); ?></div>

						<div class="eg-mock__menu <?php echo esc_attr( $this->demo_on( $role_on, $rule, 'hide_site_settings' ) ); ?>" data-eg-demo="hide_site_settings">
							<span class="eg-mock__menu-icon"><span class="dashicons dashicons-menu"></span></span>
							<span class="eg-mock__menu-item eg-mock__menu-item--site"><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'Site Settings', 'editgate' ); ?><em class="eg-when-on"><?php esc_html_e( 'hidden', 'editgate' ); ?></em></span>
							<span class="eg-mock__menu-item"><span class="dashicons dashicons-admin-appearance"></span><?php esc_html_e( 'Theme Builder', 'editgate' ); ?></span>
						</div>

						<div class="eg-mock">
							<div class="eg-mock__panel">
								<div class="eg-mock__tabs">
									<span class="is-on"><?php esc_html_e( 'Content', 'editgate' ); ?></span>
									<span class="eg-mock__tab <?php echo esc_attr( $this->demo_on( $role_on, $rule, 'hide_style_tab' ) ); ?>" data-eg-demo="hide_style_tab"><?php esc_html_e( 'Style', 'editgate' ); ?></span>
									<span class="eg-mock__tab <?php echo esc_attr( $this->demo_on( $role_on, $rule, 'hide_advanced_tab' ) ); ?>" data-eg-demo="hide_advanced_tab"><?php esc_html_e( 'Advanced', 'editgate' ); ?></span>
								</div>
								<div class="eg-mock__fields">
									<div><small><?php esc_html_e( 'Heading', 'editgate' ); ?></small><span class="eg-mock__input"><?php esc_html_e( 'Your heading', 'editgate' ); ?></span></div>
								</div>
							</div>

							<div class="eg-mock__page">
								<span class="eg-mock__bar"></span>
								<strong class="eg-mock__editable"><?php esc_html_e( 'Your heading', 'editgate' ); ?></strong>
								<span class="eg-mock__btn eg-mock__editable"><?php esc_html_e( 'Get started', 'editgate' ); ?></span>
							</div>
						</div>

						<div class="eg-mock__save <?php echo esc_attr( $this->demo_on( $role_on, $rule, 'enforce_save_guard' ) ); ?>" data-eg-demo="enforce_save_guard">
							<span class="eg-mock__save-btn"><?php esc_html_e( 'Publish', 'editgate' ); ?></span>
							<span class="eg-when-on"><span class="dashicons dashicons-shield"></span><?php esc_html_e( 'Checked on the server: locked changes are put back, even if the editor is bypassed', 'editgate' ); ?></span>
							<span class="eg-when-off"><?php esc_html_e( 'Saved exactly as sent', 'editgate' ); ?></span>
						</div>

						<div class="eg-lens__legend"><?php esc_html_e( 'Dashed amber = what this role may change on a protected page. Hover a guardrail to find it here.', 'editgate' ); ?></div>
					</div>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
	}

	/**
	 * Class for a preview demo element: "is-on" when the guardrail is in effect for the role.
	 *
	 * @param bool   $role_on Role guardrails on (and EditGate active).
	 * @param array  $rule    Role rule.
	 * @param string $key     Rule key.
	 * @return string
	 */
	private function demo_on( $role_on, array $rule, $key ) {
		return $role_on && ! empty( $rule[ $key ] ) ? 'is-on' : '';
	}

	/* --------------------------------------------------------------------- */
	/* Protected pages                                                       */
	/* --------------------------------------------------------------------- */

	/**
	 * Protected pages table with filters and bulk protect.
	 *
	 * @return void
	 */
	private function tab_pages() {
		$pages         = $this->elementor_pages();
		$protected_ids = Settings::get_protected_page_ids();
		$roles         = $this->role_names();
		$locked_count  = 0;
		foreach ( $pages as $p ) {
			if ( in_array( (int) $p->ID, $protected_ids, true ) ) {
				++$locked_count;
			}
		}
		$open_count = count( $pages ) - $locked_count;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['status'] ) ? sanitize_key( (string) wp_unslash( $_GET['status'] ) ) : 'all';
		$status = in_array( $status, array( 'all', 'locked', 'open' ), true ) ? $status : 'all';
		?>
		<div class="eg-titlebar">
			<div>
				<h2 class="eg-title"><?php esc_html_e( 'Protected pages', 'editgate' ); ?></h2>
				<p class="eg-muted">
					<?php
					esc_html_e( 'Lock a finished page so restricted users can only change the elements you mark.', 'editgate' );
					?>
				</p>
			</div>
		</div>

		<ol class="eg-steps">
			<li><span class="eg-steps__n">1</span><span><strong><?php esc_html_e( 'Protect the page', 'editgate' ); ?></strong><br /><span class="eg-muted"><?php esc_html_e( 'Everything becomes read-only for the client role.', 'editgate' ); ?></span></span></li>
			<li><span class="eg-steps__n">2</span><span><strong><?php esc_html_e( 'Right-click a widget in Elementor', 'editgate' ); ?></strong><br /><span class="eg-muted"><?php esc_html_e( 'Choose “Let Client Edit Content”.', 'editgate' ); ?></span></span></li>
				<li><span class="eg-steps__n eg-steps__n--amber">3</span><span><strong><?php esc_html_e( 'Check the handoff', 'editgate' ); ?></strong><br /><span class="eg-muted"><?php esc_html_e( 'Log in as a test user with the client role before you send the login.', 'editgate' ); ?></span></span></li>
		</ol>

		<?php if ( empty( $pages ) ) : ?>
			<div class="eg-card eg-empty">
				<span class="dashicons dashicons-welcome-write-blog" aria-hidden="true"></span>
				<p><?php esc_html_e( 'No Elementor pages found yet. Create or edit a page with Elementor to protect it here.', 'editgate' ); ?></p>
			</div>
			<?php
			return;
		endif;
		?>


		<div class="eg-toolbar" data-eg-filters>
			<label class="eg-search">
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<span class="screen-reader-text"><?php esc_html_e( 'Search pages', 'editgate' ); ?></span>
				<input type="search" data-eg-filter-search placeholder="<?php esc_attr_e( 'Search Elementor pages', 'editgate' ); ?>" />
			</label>
			<div class="eg-seg" role="group" aria-label="<?php esc_attr_e( 'Filter by status', 'editgate' ); ?>">
				<button type="button" class="eg-seg__btn" data-eg-filter-status="all" aria-pressed="<?php echo 'all' === $status ? 'true' : 'false'; ?>"><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'All %d', 'editgate' ), count( $pages ) ) ); ?></button>
				<button type="button" class="eg-seg__btn" data-eg-filter-status="locked" aria-pressed="<?php echo 'locked' === $status ? 'true' : 'false'; ?>"><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Locked %d', 'editgate' ), $locked_count ) ); ?></button>
				<button type="button" class="eg-seg__btn" data-eg-filter-status="open" aria-pressed="<?php echo 'open' === $status ? 'true' : 'false'; ?>"><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Open %d', 'editgate' ), $open_count ) ); ?></button>
			</div>
			<?php if ( $open_count > 0 ) : ?>
				<form id="eg-bulk-form" class="eg-bulk" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'editgate_bulk_protect' ); ?>
					<input type="hidden" name="action" value="editgate_bulk_protect" />
					<label>
						<span class="screen-reader-text"><?php esc_html_e( 'Client role for selected pages', 'editgate' ); ?></span>
						<select name="client_role">
							<?php foreach ( $roles as $rslug => $rname ) : ?>
								<option value="<?php echo esc_attr( $rslug ); ?>" <?php selected( 'editor', $rslug ); ?>><?php echo esc_html( translate_user_role( $rname ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<button type="submit" class="eg-btn eg-btn--primary" data-eg-bulk-submit disabled><span><?php esc_html_e( 'Protect selected', 'editgate' ); ?> (<span data-eg-bulk-count>0</span>)</span></button>
				</form>
			<?php endif; ?>
		</div>

		<div class="eg-card eg-card--flush eg-table-wrap">
			<table class="eg-table" data-eg-filter-table>
				<thead>
					<tr>
						<th class="eg-col-check"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'editgate' ); ?></span></th>
						<th><?php esc_html_e( 'Page', 'editgate' ); ?></th>
						<th><?php esc_html_e( 'Gate', 'editgate' ); ?></th>
						<th><?php esc_html_e( 'Client may edit', 'editgate' ); ?></th>
						<th><?php esc_html_e( 'Client role', 'editgate' ); ?></th>
						<th><?php esc_html_e( 'Modified', 'editgate' ); ?></th>
						<th class="eg-col-actions"><?php esc_html_e( 'Actions', 'editgate' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $pages as $p ) : ?>
						<?php
						$pp      = Settings::get_page_policy( $p->ID );
						$active  = ! empty( $pp['enabled'] );
						$fields  = is_array( $pp['editable_fields'] ) ? count( $pp['editable_fields'] ) : 0;
						$title   = $this->title_or_untitled( $p->post_title );
						$path    = wp_parse_url( (string) get_permalink( $p ), PHP_URL_PATH );
						$role_nm = isset( $roles[ $pp['client_role'] ] ) ? translate_user_role( $roles[ $pp['client_role'] ] ) : (string) $pp['client_role'];
						?>
						<tr class="<?php echo $active ? '' : 'is-open'; ?>" data-title="<?php echo esc_attr( strtolower( $title ) ); ?>" data-status="<?php echo $active ? 'locked' : 'open'; ?>">
							<td class="eg-col-check">
								<?php if ( ! $active ) : ?>
									<input type="checkbox" form="eg-bulk-form" name="post_ids[]" value="<?php echo (int) $p->ID; ?>" data-eg-bulk-item aria-label="<?php echo esc_attr( sprintf( /* translators: %s: page title */ __( 'Select %s', 'editgate' ), $title ) ); ?>" />
								<?php endif; ?>
							</td>
							<td>
								<strong class="eg-strong"><?php echo esc_html( $title ); ?></strong>
								<div class="eg-muted eg-small"><?php echo esc_html( ( $path ? $path : '' ) . ' · #' . (int) $p->ID . ( 'publish' !== $p->post_status ? ' · ' . $p->post_status : '' ) ); ?></div>
							</td>
							<td>
								<?php if ( $active ) : ?>
									<span class="eg-badge eg-badge--locked"><?php esc_html_e( 'Locked', 'editgate' ); ?></span>
								<?php else : ?>
									<span class="eg-badge eg-badge--open"><?php esc_html_e( 'Open', 'editgate' ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! $active ) : ?>
									<span class="eg-muted"><?php esc_html_e( 'Everything', 'editgate' ); ?></span>
								<?php elseif ( 0 === $fields ) : ?>
									<span class="eg-warn-text"><?php esc_html_e( 'No elements marked yet', 'editgate' ); ?></span>
								<?php else : ?>
									<?php
									/* translators: %d: number of elements */
									echo esc_html( sprintf( _n( '%d element', '%d elements', $fields, 'editgate' ), $fields ) );
									?>
								<?php endif; ?>
							</td>
							<td><?php echo $active ? esc_html( $role_nm ) : '<span class="eg-muted">&mdash;</span>'; ?></td>
							<td class="eg-muted"><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'editgate' ), human_time_diff( (int) get_post_modified_time( 'U', true, $p ), time() ) ) ); ?></td>
							<td class="eg-col-actions">
								<div class="eg-row-actions">
									<a class="eg-btn eg-btn--sm" href="<?php echo esc_url( admin_url( 'post.php?post=' . (int) $p->ID . '&action=elementor' ) ); ?>"><?php echo $active && 0 === $fields ? esc_html__( 'Mark elements', 'editgate' ) : esc_html__( 'Edit with Elementor', 'editgate' ); ?></a>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="eg-inline">
										<?php wp_nonce_field( 'editgate_toggle_page_protect' ); ?>
										<input type="hidden" name="action" value="editgate_toggle_page_protect" />
										<input type="hidden" name="post_id" value="<?php echo (int) $p->ID; ?>" />
										<input type="hidden" name="enable" value="<?php echo $active ? '0' : '1'; ?>" />
										<?php if ( ! $active ) : ?>
											<label>
												<span class="screen-reader-text"><?php esc_html_e( 'Client role', 'editgate' ); ?></span>
												<select name="client_role" class="eg-select-sm">
													<?php foreach ( $roles as $rslug => $rname ) : ?>
														<option value="<?php echo esc_attr( $rslug ); ?>" <?php selected( $pp['client_role'], $rslug ); ?>><?php echo esc_html( translate_user_role( $rname ) ); ?></option>
													<?php endforeach; ?>
												</select>
											</label>
											<button type="submit" class="eg-btn eg-btn--sm eg-btn--primary"><?php esc_html_e( 'Protect', 'editgate' ); ?></button>
										<?php else : ?>
											<input type="hidden" name="client_role" value="<?php echo esc_attr( $pp['client_role'] ); ?>" />
											<button type="submit" class="eg-btn eg-btn--sm eg-btn--ghost"><?php esc_html_e( 'Unlock', 'editgate' ); ?></button>
										<?php endif; ?>
									</form>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="eg-table-empty" data-eg-filter-empty hidden><?php esc_html_e( 'No pages match this filter.', 'editgate' ); ?></p>
		</div>

		<?php
	}


	/* --------------------------------------------------------------------- */
	/* Role guardrails                                                       */
	/* --------------------------------------------------------------------- */

	/**
	 * Role list on the left, the selected role's guardrails on the right. Every role's panel is
	 * in the one form (hidden ones too) so saving never drops another role's rules.
	 *
	 * @return void
	 */
	private function tab_roles() {
		$roles    = $this->role_names();
		$presets  = Presets::all();
		$counts   = count_users();
		$panel    = array(
			'hide_advanced_tab'       => array( __( 'Hide Advanced tab', 'editgate' ), '', '' ),
			'hide_style_tab'          => array( __( 'Hide Style tab', 'editgate' ), '', '' ),
			'hide_site_settings'      => array( __( 'Hide Site Settings', 'editgate' ), '', __( 'Global colors, fonts & theme styles (the Elementor Kit). Page Settings stay editable.', 'editgate' ) ),
			'lock_page_layout'        => array( __( 'Lock page layout', 'editgate' ), '', __( 'Clients can’t change the page template (e.g. to Canvas) or Hide Title in Page Settings', 'editgate' ) ),
			'block_media_global_meta' => array( __( 'Warn on global media alt-text edits', 'editgate' ), '', '' ),
			'hide_pro_upsells'        => array( __( 'Hide Pro & AI upsells', 'editgate' ), '', '' ),
		);
		$design   = array(
			'enforce_save_guard'    => array( __( 'Server-side Save Guard', 'editgate' ), '', __( 'Rejects saves that break the rules, even through the REST API', 'editgate' ) ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$selected = isset( $_GET['role'] ) ? sanitize_key( (string) wp_unslash( $_GET['role'] ) ) : '';
		if ( ! isset( $roles[ $selected ] ) ) {
			$selected = (string) key( $roles );
			foreach ( $roles as $slug => $name ) {
				if ( ! empty( $this->settings['roles'][ $slug ]['enabled'] ) ) {
					$selected = $slug;
					break;
				}
			}
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="eg-roles" data-eg-roles>
			<?php wp_nonce_field( 'editgate_save_settings' ); ?>
			<input type="hidden" name="action" value="editgate_save_settings" />
			<input type="hidden" name="editgate_tab" value="roles" />
			<input type="hidden" name="editgate_role" value="<?php echo esc_attr( $selected ); ?>" data-eg-role-current />

			<aside class="eg-card eg-rolelist">
				<div class="eg-kicker"><?php esc_html_e( 'Roles', 'editgate' ); ?></div>
				<?php
				foreach ( $roles as $slug => $name ) :
					$rule = isset( $this->settings['roles'][ $slug ] ) ? $this->settings['roles'][ $slug ] : array();
					$n    = 0;
					if ( ! empty( $rule['enabled'] ) ) {
						foreach ( array_merge( $panel, $design ) as $k => $row ) {
							$n += ! empty( $rule[ $k ] ) ? 1 : 0;
						}
					}
					?>
					<button type="button" class="eg-rolelist__item" data-eg-role="<?php echo esc_attr( $slug ); ?>" aria-pressed="<?php echo $slug === $selected ? 'true' : 'false'; ?>">
						<span><?php echo esc_html( translate_user_role( $name ) ); ?></span>
						<?php if ( $n > 0 ) : ?>
							<span class="eg-count">
								<?php
								/* translators: %d: number of guardrails */
								echo esc_html( sprintf( __( '%d on', 'editgate' ), $n ) );
								?>
							</span>
						<?php else : ?>
							<span class="eg-muted eg-small"><?php esc_html_e( 'Off', 'editgate' ); ?></span>
						<?php endif; ?>
					</button>
				<?php endforeach; ?>
				<div class="eg-rolelist__item is-static">
					<span><?php echo esc_html( translate_user_role( 'Administrator' ) ); ?></span>
					<span class="eg-muted eg-small"><?php esc_html_e( 'Never restricted', 'editgate' ); ?></span>
				</div>
			</aside>

			<div class="eg-roles__main">
				<?php
				foreach ( $roles as $slug => $name ) :
					$rule  = isset( $this->settings['roles'][ $slug ] ) ? $this->settings['roles'][ $slug ] : array_merge( Settings::default_role_rule(), array( 'enabled' => false ) );
					$field = 'editgate[roles][' . $slug . ']';
					$users = isset( $counts['avail_roles'][ $slug ] ) ? (int) $counts['avail_roles'][ $slug ] : 0;
					?>
					<div class="eg-role-card" data-role="<?php echo esc_attr( $slug ); ?>" data-eg-role-panel="<?php echo esc_attr( $slug ); ?>"<?php echo $slug === $selected ? '' : ' hidden'; ?>>
						<div class="eg-card eg-rolehead">
							<div class="eg-rolehead__text">
								<h2 class="eg-title"><?php echo esc_html( translate_user_role( $name ) ); ?> <code><?php echo esc_html( $slug ); ?></code></h2>
								<p class="eg-muted">
									<?php
									/* translators: %d: number of users */
									echo esc_html( sprintf( _n( '%d user has this role', '%d users have this role', $users, 'editgate' ), $users ) );
									?>
								</p>
							</div>
							<label class="eg-field-inline">
								<?php esc_html_e( 'Preset', 'editgate' ); ?>
								<select class="eg-preset-select" name="<?php echo esc_attr( $field ); ?>[preset]" data-role="<?php echo esc_attr( $slug ); ?>">
									<option value="custom"><?php esc_html_e( 'Custom', 'editgate' ); ?></option>
									<?php foreach ( $presets as $pkey => $pdata ) : ?>
										<option value="<?php echo esc_attr( $pkey ); ?>" <?php selected( isset( $rule['preset'] ) ? $rule['preset'] : '', $pkey ); ?>><?php echo esc_html( $pdata['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="eg-switch">
								<input type="checkbox" name="<?php echo esc_attr( $field ); ?>[enabled]" value="1" <?php checked( ! empty( $rule['enabled'] ) ); ?> />
								<span><?php esc_html_e( 'Guardrails on', 'editgate' ); ?></span>
							</label>
						</div>

						<div class="eg-grid-2">
							<section class="eg-card">
								<h3 class="eg-h3"><?php esc_html_e( 'Panel & tab visibility', 'editgate' ); ?></h3>
								<?php $this->toggle_rows( $panel, $rule, $field ); ?>
							</section>
							<section class="eg-card">
								<h3 class="eg-h3"><?php esc_html_e( 'Save protection', 'editgate' ); ?></h3>
								<?php $this->toggle_rows( $design, $rule, $field ); ?>
							</section>
						</div>

					</div>
				<?php endforeach; ?>

				<div class="eg-savebar">
					<span><?php esc_html_e( 'Changes apply the next time a restricted user opens Elementor.', 'editgate' ); ?></span>
					<button type="submit" class="eg-btn eg-btn--amber"><?php esc_html_e( 'Save guardrails', 'editgate' ); ?></button>
				</div>
			</div>
		</form>
		<?php
	}

	/**
	 * Prints a list of switch rows for role rule fields.
	 *
	 * @param array  $rows   key => [label, '' or the paid feature it needs, hint].
	 * @param array  $rule   Role rule.
	 * @param string $field  Field name prefix.
	 * @return void
	 */
	private function toggle_rows( array $rows, array $rule, $field ) {
		echo '<div class="eg-toggles">';
		foreach ( $rows as $key => $row ) {
			?>
			<label class="eg-toggle">
				<span class="eg-toggle__text">
					<span class="eg-toggle__label"><?php echo esc_html( $row[0] ); ?>
					</span>
					<?php if ( '' !== $row[2] ) : ?>
						<span class="eg-muted eg-small"><?php echo esc_html( $row[2] ); ?></span>
					<?php endif; ?>
				</span>
				<input type="checkbox" data-field="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $field . '[' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $rule[ $key ] ) ); ?> />
			</label>
			<?php
		}
		echo '</div>';
	}




	/* --------------------------------------------------------------------- */
	/* Snapshots                                                             */
	/* --------------------------------------------------------------------- */

	/**
	 * Snapshots grouped by page, with a live comparison and restore actions.
	 *
	 * @return void
	 */
	private function tab_snapshots() {
		$groups = Snapshot_Manager::page_counts();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sel = isset( $_GET['snap_post'] ) ? (int) $_GET['snap_post'] : 0;
		if ( ! isset( $groups[ $sel ] ) ) {
			$sel = (int) key( $groups );
		}
		$keep      = max( 1, (int) $this->settings['snapshot_retention_count'] );
		$total     = array_sum( $groups );
		$fill      = min( 100, (int) round( $total / max( 1, count( $groups ) * $keep ) * 100 ) );
		$per_page  = 25;
		$last_page = max( 1, (int) ceil( ( $groups[ $sel ] ?? 0 ) / $per_page ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$history_page = isset( $_GET['snap_history'] ) ? max( 1, min( $last_page, (int) $_GET['snap_history'] ) ) : 1;
		$rows = $sel > 0 ? Snapshot_Manager::list_recent( $sel, $per_page, false, ( $history_page - 1 ) * $per_page ) : array();
		?>
		<div class="eg-titlebar eg-snapshots-title">
			<div>
				<h2 class="eg-title"><?php esc_html_e( 'Snapshots', 'editgate' ); ?></h2>
				<p class="eg-muted"><?php esc_html_e( 'EditGate saves a copy of the page right before a restricted user saves. Restore any snapshot in one click.', 'editgate' ); ?></p>
			</div>
			<a class="eg-storage" href="<?php echo esc_url( $this->url( 'settings' ) ); ?>">
				<span class="eg-muted eg-small"><?php esc_html_e( 'Storage', 'editgate' ); ?></span>
				<span class="eg-meter eg-meter--sm" aria-hidden="true"><span style="width:<?php echo (int) $fill; ?>%"></span></span>
				<strong class="eg-small"><?php echo esc_html( sprintf( /* translators: 1: total snapshots, 2: retention limit per page */ __( '%1$s · max %2$s per page', 'editgate' ), number_format_i18n( $total ), number_format_i18n( $keep ) ) ); ?></strong>
			</a>
		</div>

		<?php if ( empty( $rows ) ) : ?>
			<div class="eg-card eg-empty">
				<span class="dashicons dashicons-backup" aria-hidden="true"></span>
				<p><?php esc_html_e( 'No snapshots recorded yet. Snapshots are captured automatically before restricted users save.', 'editgate' ); ?></p>
			</div>
			<?php
			return;
		endif;

		$rows = array_column( $rows, null, 'id' );
		foreach ( $rows as $id => &$snap ) {
			$snap['summary'] = $snap['label'];
		}
		unset( $snap );
		?>

		<div class="eg-snapshots">
			<nav class="eg-card eg-rolelist" aria-label="<?php esc_attr_e( 'Pages with snapshots', 'editgate' ); ?>">
				<label class="eg-search" data-eg-snapshot-search hidden>
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Filter pages', 'editgate' ); ?></span>
					<input type="search" placeholder="<?php esc_attr_e( 'Filter pages', 'editgate' ); ?>" />
				</label>
				<?php foreach ( $groups as $pid => $count ) : ?>
					<a class="eg-rolelist__item" data-eg-snapshot-page href="<?php echo esc_url( $this->url( 'snapshots', array( 'snap_post' => $pid ) ) ); ?>"<?php echo $pid === $sel ? ' aria-current="page"' : ''; ?>>
						<span><?php echo esc_html( $this->post_title( $pid ) ); ?></span>
						<span class="eg-count eg-count--plain"><?php echo (int) $count; ?></span>
					</a>
				<?php endforeach; ?>
				<p class="eg-muted eg-small" data-eg-snapshot-empty role="status" hidden><?php esc_html_e( 'No matching pages.', 'editgate' ); ?></p>
			</nav>

			<div class="eg-snapshots__main">
					<div class="eg-card eg-snapshot-compare__head">
						<h3 class="eg-h3"><?php echo esc_html( $this->post_title( $sel ) ); ?></h3>
						<?php $this->snapshot_preview_link( $sel, 0, __( 'Preview live page', 'editgate' ) ); ?>
					</div>
				<section class="eg-card eg-card--flush" aria-label="<?php esc_attr_e( 'Snapshot history', 'editgate' ); ?>">
				<div class="eg-table-wrap eg-snapshots__history" role="region" aria-label="<?php esc_attr_e( 'Snapshot history table', 'editgate' ); ?>" tabindex="0">
					<table class="eg-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Snapshot history', 'editgate' ); ?></caption>
						<thead>
							<tr>
								<th><?php esc_html_e( 'Snapshot', 'editgate' ); ?></th>
								<th><?php esc_html_e( 'Captured', 'editgate' ); ?></th>
								<th><?php esc_html_e( 'Before save by', 'editgate' ); ?></th>
								<th><?php esc_html_e( 'Label', 'editgate' ); ?></th>
								<th class="eg-col-actions"><?php esc_html_e( 'Actions', 'editgate' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $id => $snap ) : ?>
								<tr>
									<th scope="row">
										<strong class="eg-strong">#<?php echo (int) $id; ?></strong>
										<?php if ( '' !== (string) $snap['label'] ) : ?>
											<span class="screen-reader-text"><?php echo esc_html( $snap['label'] ); ?></span>
										<?php endif; ?>
									</th>
									<td>
										<time datetime="<?php echo esc_attr( mysql2date( DATE_W3C, $snap['created_at'], false ) ); ?>" title="<?php echo esc_attr( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $snap['created_at'] ) ); ?>">
											<?php echo esc_html( $this->snapshot_time( $snap['created_at'] ) ); ?>
										</time>
									</td>
									<td><?php echo esc_html( $this->user_name( (int) $snap['user_id'] ) ); ?></td>
									<td class="eg-muted"><?php echo esc_html( $snap['summary'] ); ?></td>
									<td class="eg-col-actions eg-snapshots__actions">
										<?php $this->snapshot_preview_link( $sel, $id, __( 'Preview', 'editgate' ), sprintf( /* translators: %d: snapshot ID */ __( 'Preview snapshot #%d', 'editgate' ), $id ) ); ?>
										<span aria-hidden="true"> · </span>
											<?php $this->snapshot_restore_form( $id, false ); ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php if ( $last_page > 1 ) : ?>
					<nav class="eg-card__note eg-snapshots__pagination" aria-label="<?php esc_attr_e( 'Snapshot history pages', 'editgate' ); ?>">
						<?php if ( $history_page > 1 ) : ?>
							<a href="<?php echo esc_url( $this->url( 'snapshots', array( 'snap_post' => $sel, 'snap_history' => $history_page - 1 ) ) ); ?>"><?php esc_html_e( 'Newer', 'editgate' ); ?></a>
						<?php endif; ?>
						<span><?php echo esc_html( sprintf( /* translators: 1: current page, 2: total pages */ __( 'Page %1$d of %2$d', 'editgate' ), $history_page, $last_page ) ); ?></span>
						<?php if ( $history_page < $last_page ) : ?>
							<a href="<?php echo esc_url( $this->url( 'snapshots', array( 'snap_post' => $sel, 'snap_history' => $history_page + 1 ) ) ); ?>"><?php esc_html_e( 'Older', 'editgate' ); ?></a>
						<?php endif; ?>
					</nav>
				<?php endif; ?>
				</section>
			</div>
		</div>
		<?php
	}


	/**
	 * Link that opens a snapshot (or the live page, for ID 0) in a new tab.
	 *
	 * @param int    $post_id     Page ID.
	 * @param int    $snapshot_id Snapshot ID, 0 for the live page.
	 * @param string $text        Link text.
	 * @param string $label       Accessible label ('' = link text).
	 * @return void
	 */
	private function snapshot_preview_link( $post_id, $snapshot_id, $text, $label = '' ) {
		?>
		<a class="eg-snapshot-preview-link" href="<?php echo esc_url( Snapshot_Preview::url( $post_id, $snapshot_id ) ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( '' !== $label ? $label : $text ); ?>"><?php echo esc_html( $text ); ?></a>
		<?php
	}

	private function snapshot_restore_form( $id, $primary ) {
		$label = sprintf( /* translators: %d: snapshot ID */ __( 'Restore #%d', 'editgate' ), $id );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="eg-inline">
			<?php wp_nonce_field( 'editgate_restore_snapshot' ); ?>
			<input type="hidden" name="action" value="editgate_restore_snapshot" />
			<input type="hidden" name="snapshot_id" value="<?php echo (int) $id; ?>" />
			<button type="submit" class="<?php echo $primary ? 'eg-btn eg-btn--sm eg-btn--amber' : 'eg-snapshot-restore'; ?>" aria-label="<?php echo esc_attr( $label ); ?>">
				<?php echo esc_html( $primary ? $label : __( 'Restore', 'editgate' ) ); ?>
			</button>
		</form>
		<?php
	}


	private function snapshot_time( $mysql ) {
		$day = mysql2date( 'Y-m-d', $mysql, false );
		$now = current_datetime();
		if ( $day === $now->format( 'Y-m-d' ) ) {
			return sprintf( /* translators: %s: time */ __( '%s ago', 'editgate' ), $this->ago( $mysql ) );
		}
		if ( $day === $now->modify( '-1 day' )->format( 'Y-m-d' ) ) {
			return sprintf( /* translators: %s: time of day */ __( 'Yesterday %s', 'editgate' ), mysql2date( get_option( 'time_format' ), $mysql ) );
		}
		return mysql2date( $day && substr( $day, 0, 4 ) === $now->format( 'Y' ) ? _x( 'M j', 'snapshot history date within the current year', 'editgate' ) : get_option( 'date_format' ), $mysql );
	}





	/* --------------------------------------------------------------------- */
	/* Settings                                                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Main switch, storage, uninstall and help.
	 *
	 * @return void
	 */
	private function tab_settings() {
		$s            = $this->settings;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'editgate_save_settings' ); ?>
			<input type="hidden" name="action" value="editgate_save_settings" />
			<input type="hidden" name="editgate_tab" value="settings" />

			<div class="eg-titlebar">
				<h2 class="eg-title"><?php esc_html_e( 'Settings', 'editgate' ); ?></h2>
				<button type="submit" class="eg-btn eg-btn--primary"><?php esc_html_e( 'Save settings', 'editgate' ); ?></button>
			</div>

			<section class="eg-master">
					<img src="<?php echo esc_url( EDITGATE_URL . 'assets/img/editgate.png' ); ?>" alt="" width="44" height="44" />
				<div class="eg-master__text">
					<strong><?php esc_html_e( 'Editor guardrails & Save Guard', 'editgate' ); ?></strong>
					<span><?php esc_html_e( 'Turn off to pause every rule without losing your settings.', 'editgate' ); ?></span>
				</div>
				<label class="eg-master__switch">
					<input type="checkbox" name="editgate[enabled]" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?> />
					<span><?php esc_html_e( 'Active', 'editgate' ); ?></span>
				</label>
			</section>

			<div class="eg-grid-2">
				<section class="eg-card">
					<h3 class="eg-h3"><?php esc_html_e( 'Storage', 'editgate' ); ?></h3>
					<p class="eg-muted"><?php esc_html_e( 'How much history EditGate keeps.', 'editgate' ); ?></p>
					<div class="eg-numrow">
						<label for="eg-snap-keep"><strong class="eg-strong"><?php esc_html_e( 'Snapshots per page', 'editgate' ); ?></strong><span class="eg-muted eg-small eg-block"><?php esc_html_e( 'Oldest are removed first', 'editgate' ); ?></span></label>
						<input id="eg-snap-keep" type="number" min="1" max="100" name="editgate[snapshot_retention_count]" value="<?php echo (int) $s['snapshot_retention_count']; ?>" />
					</div>
				</section>

				<section class="eg-card eg-card--danger">
					<h3 class="eg-h3 eg-h3--danger"><?php esc_html_e( 'Uninstall', 'editgate' ); ?></h3>
					<label class="eg-toggle">
						<span class="eg-toggle__text">
							<span class="eg-toggle__label"><?php esc_html_e( 'Clean uninstall', 'editgate' ); ?></span>
							<span class="eg-muted eg-small"><?php esc_html_e( 'Delete all EditGate settings and snapshots when the plugin is deleted', 'editgate' ); ?></span>
						</span>
						<input type="checkbox" name="editgate[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $s['delete_data_on_uninstall'] ) ); ?> />
					</label>
				</section>
			</div>
		</form>

		<div class="eg-grid-2">
			<section class="eg-card">
				<h3 class="eg-h3"><?php esc_html_e( 'EditGate Pro', 'editgate' ); ?></h3>
				<p class="eg-muted"><?php esc_html_e( 'EditGate Pro is a separate plugin with extra guardrails for agencies.', 'editgate' ); ?></p>
				<div class="eg-actions">
					<a class="eg-btn" href="<?php echo esc_url( $this->url( 'plans' ) ); ?>"><?php esc_html_e( 'What Pro adds', 'editgate' ); ?></a>
				</div>
			</section>

			<section class="eg-card">
				<h3 class="eg-h3"><?php esc_html_e( 'Help', 'editgate' ); ?></h3>
				<p class="eg-muted"><?php esc_html_e( 'Guides and support from Persjay Apps.', 'editgate' ); ?></p>
				<ul class="eg-links">
					<li><a href="https://persjay.com/plugins/editgate/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'EditGate guide', 'editgate' ); ?></a></li>
					<li><a href="mailto:support@persjay.com">support@persjay.com</a></li>
				</ul>
			</section>
		</div>
		<?php
	}

	// ---- EditGate Pro (separate plugin) ----

	// What the separate EditGate Pro plugin adds (opened from the header link).
	private function tab_plans() {
		$items = array(
			__( 'Per-user overrides and post type rules', 'editgate' ),
			__( 'Granular section hiding and global colors & fonts only', 'editgate' ),
			__( 'Right-click per-element locking and approved button styles', 'editgate' ),
			__( 'Elementor V4 global class & variable protection', 'editgate' ),
			__( 'Repeatable zones, editable zones and a paste sanitizer', 'editgate' ),
			__( 'Snapshot compare, preview as client and bulk page policies', 'editgate' ),
			__( 'Audit log, white-label, JSON profiles and multisite network defaults', 'editgate' ),
		);
		$this->titlebar( __( 'EditGate Pro', 'editgate' ), __( 'Everything on the other tabs is free and has no limits. EditGate Pro is a separate plugin that adds more guardrails for agencies.', 'editgate' ) );
		?>
		<section class="eg-card">
			<ul class="eg-links">
				<?php foreach ( $items as $item ) : ?>
					<li><?php echo esc_html( $item ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p><a class="eg-btn eg-btn--primary" href="https://persjay.com/plugins/editgate/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more about EditGate Pro', 'editgate' ); ?></a></p>
		</section>
		<?php
	}

	/* --------------------------------------------------------------------- */
	/* Network                                                               */
	/* --------------------------------------------------------------------- */

	/**
	 * Network: per-site status table.
	 *
	 * @return void
	 */
	private function network_sites() {
		$sites      = function_exists( 'get_sites' ) ? get_sites( array( 'number' => 100 ) ) : array();
		$rows       = array();
		$total_prot = 0;
		$active     = 0;
		foreach ( $sites as $site ) {
			$id = (int) $site->blog_id;
			switch_to_blog( $id );
			$s     = Settings::get_all();
			$prot  = count( Settings::get_protected_page_ids() );
			$roles = array();
			foreach ( $s['roles'] as $slug => $rule ) {
				if ( ! empty( $rule['enabled'] ) ) {
					$roles[] = $slug;
				}
			}
			$own = ! empty( $s['customized'] );
			restore_current_blog();

			$details = get_blog_details( $id );
			$rows[]  = array(
				'id'      => $id,
				'name'    => $details ? $details->blogname : $site->domain . $site->path,
				'url'     => $site->domain . $site->path,
				'enabled' => ! empty( $s['enabled'] ),
				'prot'    => $prot,
				'roles'   => $roles,
				'own'     => $own,
			);
			$total_prot += $prot;
			$active     += ! empty( $s['enabled'] ) ? 1 : 0;
		}
		$this->titlebar( __( 'Sites on this network', 'editgate' ), __( 'Guardrails are set on each site. Open a site to change its roles and protected pages.', 'editgate' ) );
		?>
		<div class="eg-stats eg-stats--2">
			<div class="eg-stat"><div class="eg-stat__label"><?php esc_html_e( 'Sites with guardrails on', 'editgate' ); ?></div><div class="eg-stat__value"><?php echo (int) $active; ?> <small>/ <?php echo (int) count( $rows ); ?></small></div></div>
			<div class="eg-stat"><div class="eg-stat__label"><?php esc_html_e( 'Protected pages', 'editgate' ); ?></div><div class="eg-stat__value"><?php echo (int) $total_prot; ?></div></div>
		</div>
		<section class="eg-card eg-card--flush eg-table-wrap">
			<table class="eg-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Site', 'editgate' ); ?></th>
						<th><?php esc_html_e( 'Status', 'editgate' ); ?></th>
						<th><?php esc_html_e( 'Protected pages', 'editgate' ); ?></th>
						<th><?php esc_html_e( 'Restricted roles', 'editgate' ); ?></th>
						<th><?php esc_html_e( 'Rules', 'editgate' ); ?></th>
						<th class="eg-col-actions"></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $r ) : ?>
						<tr>
							<td><strong class="eg-strong"><?php echo esc_html( $r['name'] ); ?></strong><div class="eg-muted eg-small"><?php echo esc_html( $r['url'] ); ?></div></td>
							<td>
								<?php if ( $r['enabled'] ) : ?>
									<span class="eg-badge eg-badge--ok"><?php esc_html_e( 'Active', 'editgate' ); ?></span>
								<?php else : ?>
									<span class="eg-badge eg-badge--muted"><?php esc_html_e( 'Paused', 'editgate' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo (int) $r['prot']; ?></td>
							<td><?php echo esc_html( empty( $r['roles'] ) ? '—' : implode( ', ', $r['roles'] ) ); ?></td>
							<td class="eg-muted"><?php echo $r['own'] ? esc_html__( 'Own rules', 'editgate' ) : esc_html__( 'Defaults', 'editgate' ); ?></td>
							<td class="eg-col-actions"><a class="eg-btn eg-btn--sm" href="<?php echo esc_url( get_admin_url( $r['id'], 'admin.php?page=editgate' ) ); ?>"><?php esc_html_e( 'Open EditGate', 'editgate' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
		<?php
	}


	/* --------------------------------------------------------------------- */
	/* Helpers                                                               */
	/* --------------------------------------------------------------------- */

	/**
	 * URL of a site tab.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	private function url( $tab, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'editgate', 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}



	/**
	 * Title + description row.
	 *
	 * @param string $title Title.
	 * @param string $desc  Description.
	 * @return void
	 */
	private function titlebar( $title, $desc ) {
		?>
		<div class="eg-titlebar">
			<div>
				<h2 class="eg-title"><?php echo esc_html( $title ); ?></h2>
				<p class="eg-muted"><?php echo esc_html( $desc ); ?></p>
			</div>
		</div>
		<?php
	}



	/**
	 * Elementor pages, plus every protected page.
	 *
	 * @return \WP_Post[]
	 */
	private function elementor_pages() {
		$protected_ids = Settings::get_protected_page_ids();
		$post_types    = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment', 'elementor_library' ) ) );
		$pages         = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'meta_key'       => '_elementor_edit_mode', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin-only list of Elementor pages.
				'meta_value'     => 'builder', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin-only list of Elementor pages.
			)
		);
		$extra = array_diff( $protected_ids, array_map( 'intval', wp_list_pluck( $pages, 'ID' ) ) );
		if ( ! empty( $extra ) ) {
			$pages = array_merge(
				get_posts(
					array(
						'post__in'       => array_values( $extra ),
						'post_type'      => 'any',
						'post_status'    => 'any',
						'posts_per_page' => count( $extra ),
					)
				),
				$pages
			);
		}
		return $pages;
	}

	/**
	 * Editable roles without administrator.
	 *
	 * @return array slug => name
	 */
	private function role_names() {
		$names = wp_roles()->get_names();
		unset( $names['administrator'] );
		return $names;
	}

	/**
	 * Post title or a fallback.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function post_title( $post_id ) {
		if ( $post_id <= 0 ) {
			return __( 'Site-wide', 'editgate' );
		}
		$post = get_post( $post_id );
		return $post ? $this->title_or_untitled( $post->post_title ) : sprintf( '#%d', $post_id );
	}

	/**
	 * Title or "(no title)".
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public function title_or_untitled( $title ) {
		$title = trim( (string) $title );
		return '' === $title ? __( '(no title)', 'editgate' ) : $title;
	}

	/**
	 * User display name or a fallback.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function user_name( $user_id ) {
		$u = $user_id > 0 ? get_userdata( $user_id ) : false;
		return $u ? (string) $u->display_name : __( 'Unknown user', 'editgate' );
	}

	/**
	 * Human time since a local MySQL datetime.
	 *
	 * @param string $mysql Datetime in site time.
	 * @return string
	 */
	private function ago( $mysql ) {
		$then = strtotime( (string) $mysql );
		$now  = strtotime( current_time( 'mysql' ) );
		return human_time_diff( $then ? $then : $now, $now );
	}


}
