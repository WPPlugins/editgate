<?php
/**
 * Private frontend previews of saved and current Elementor content.
 *
 * @package EditGate
 */

namespace EditGate;

use Elementor\Core\Files\CSS\Post as Post_CSS;
use Elementor\Modules\AtomicWidgets\Styles\Atomic_Widget_Styles;
use Elementor\Modules\AtomicWidgets\Styles\Styles_Renderer;
use Elementor\Plugin as Elementor;

defined( 'ABSPATH' ) || exit;

final class Snapshot_Preview {

	/**
	 * Builds a frontend URL for a saved snapshot or the current page (ID 0).
	 *
	 * @param int $post_id     Elementor document ID.
	 * @param int $snapshot_id Snapshot ID or zero for current content.
	 * @return string
	 */
	public static function url( $post_id, $snapshot_id = 0 ) {
		return (string) get_preview_post_link(
			$post_id,
			array(
				'editgate_snapshot_preview' => $snapshot_id,
				'_editgate_preview_nonce'   => wp_create_nonce( "editgate_preview_{$post_id}_{$snapshot_id}" ),
			)
		);
	}

	/**
	 * Authorizes the preview and installs render overrides for this request.
	 *
	 * @return void
	 */
	public static function prepare() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by caching plugins.
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );

		$post_id = get_queried_object_id();
		$value   = isset( $_GET['editgate_snapshot_preview'] ) && is_string( $_GET['editgate_snapshot_preview'] ) ? sanitize_text_field( wp_unslash( $_GET['editgate_snapshot_preview'] ) ) : '';
		$nonce   = isset( $_GET['_editgate_preview_nonce'] ) && is_string( $_GET['_editgate_preview_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_editgate_preview_nonce'] ) ) : '';
		$id      = (int) $value;

		if ( ! is_singular() || (string) $id !== $value || $id < 0 || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) || ! wp_verify_nonce( $nonce, "editgate_preview_{$post_id}_{$id}" ) ) {
			wp_die( esc_html__( 'This preview link is unavailable or expired. Open a new preview from EditGate.', 'editgate' ), '', array( 'response' => 403 ) );
		}
		if ( ! class_exists( Elementor::class ) || ! ( $document = Elementor::$instance->documents->get( $post_id ) ) || ! $document->is_built_with_elementor() ) {
			wp_die( esc_html__( 'This page is unavailable for Elementor preview.', 'editgate' ), '', array( 'response' => 404 ) );
		}

		if ( $id > 0 ) {
			$row = Snapshot_Manager::get( $id );
			if ( ! $row || (int) $row['post_id'] !== $post_id ) {
				wp_die( esc_html__( 'This snapshot is unavailable for this page.', 'editgate' ), '', array( 'response' => 404 ) );
			}
			$data = json_decode( $row['data_json'], true );
			if ( ! is_array( $data ) ) {
				wp_die( esc_html__( 'This snapshot could not be read.', 'editgate' ), '', array( 'response' => 404 ) );
			}
			self::use_snapshot( $post_id, $data );
		}

		show_admin_bar( false );
		add_filter( 'pre_option_elementor_element_cache_ttl', static function () { return 'disable'; } );
		add_filter( 'post_password_required', static function ( $required, $post ) use ( $post_id ) {
			return (int) $post->ID === $post_id ? false : $required;
		}, 10, 2 );
		add_action( 'wp_body_open', static function () use ( $id ) {
			$label = $id > 0 ? sprintf( /* translators: %d: snapshot ID */ __( 'Snapshot #%d preview · Uses current theme and global styles', 'editgate' ), $id ) : __( 'Live page preview', 'editgate' );
			printf( '<div role="note" class="editgate-preview-notice">%s</div>', esc_html( $label ) );
		} );
		add_action( 'wp_enqueue_scripts', static function () {
			wp_register_style( 'editgate-preview-notice', false, array(), EDITGATE_VERSION );
			wp_enqueue_style( 'editgate-preview-notice' );
			wp_add_inline_style( 'editgate-preview-notice', '.editgate-preview-notice{padding:9px 16px;background:#14142b;color:#fff;text-align:center;font:600 13px/1.5 system-ui,sans-serif}' );
			wp_register_script( 'editgate-preview-readonly', false, array(), EDITGATE_VERSION, true );
			wp_enqueue_script( 'editgate-preview-readonly' );
			wp_add_inline_script( 'editgate-preview-readonly', 'document.addEventListener("submit", function (event) { event.preventDefault(); event.stopImmediatePropagation(); }, true);' );
		} );
	}

	private static function use_snapshot( $post_id, array $data ) {
		add_filter( 'elementor/frontend/builder_content_data', static function ( $elements, $render_id ) use ( $post_id, $data ) {
			return (int) $render_id === $post_id ? $data : $elements;
		}, PHP_INT_MAX, 2 );

		if ( ! $data ) {
			// Elementor otherwise falls back to the WordPress body when its layout is empty.
			add_filter( 'the_content', static function ( $content ) use ( $post_id ) {
				return get_the_ID() === $post_id ? '' : $content;
			}, PHP_INT_MAX );
		}

		// Suppress the live document stylesheet without changing its stored CSS.
		add_filter( 'get_post_metadata', static function ( $value, $id, $key ) use ( $post_id ) {
			return (int) $id === $post_id && Post_CSS::META_KEY === $key ? array( array( 'status' => Post_CSS::CSS_STATUS_EMPTY ) ) : $value;
		}, 10, 3 );
		add_filter( 'style_loader_tag', static function ( $tag, $handle ) use ( $post_id ) {
			return 0 === strpos( $handle, "local-{$post_id}-" ) ? '' : $tag;
		}, 10, 2 );

		add_action( 'wp_enqueue_scripts', static function () use ( $post_id, $data ) {
			$stylesheet = new class( $post_id, $data ) extends Post_CSS {
				private $data;

				public function __construct( $post_id, array $data ) {
					$this->data = $data;
					parent::__construct( $post_id );
				}

				protected function get_data() {
					return $this->data;
				}
			};
			$css = $stylesheet->get_content() . self::atomic_css( $data, $post_id );
			foreach ( (array) $stylesheet->get_meta( 'fonts' ) as $font ) {
				Elementor::$instance->frontend->enqueue_font( $font );
			}
			wp_register_style( 'editgate-snapshot-layout', false, array( 'elementor-frontend' ), EDITGATE_VERSION );
			wp_enqueue_style( 'editgate-snapshot-layout' );
			wp_add_inline_style( 'editgate-snapshot-layout', $css );
		}, 100 );
	}

	private static function atomic_css( array $data, $post_id ) {
		if ( ! is_callable( array( Styles_Renderer::class, 'make' ) ) || ! is_callable( array( Atomic_Widget_Styles::class, 'get_license_based_filtered_styles' ) ) ) {
			return '';
		}

		$styles = self::atomic_styles( $data );
		return Styles_Renderer::make( Elementor::$instance->breakpoints->get_breakpoints_config(), ".elementor-{$post_id}" )
			->on_font_enqueue( array( Elementor::$instance->frontend, 'enqueue_font' ) )
			->render( Atomic_Widget_Styles::get_license_based_filtered_styles( $styles ) );
	}

	private static function atomic_styles( array $nodes ) {
		$styles = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if ( isset( $node['styles'] ) && is_array( $node['styles'] ) ) {
				$styles = array_replace( $styles, $node['styles'] );
			}
			if ( isset( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$styles = array_replace( $styles, self::atomic_styles( $node['elements'] ) );
			}
		}
		return $styles;
	}
}
