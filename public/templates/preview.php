<?php
/**
 * Dedicated DraftPin guest preview template.
 * Preserves active theme styling and Gutenberg block rendering without loading the admin bar.
 *
 * @package DraftPin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( $draftpin_preview ) || ! $draftpin_preview instanceof DraftPin_Preview ) {
	exit;
}

$dp_context = $draftpin_preview->get_context();
if ( null === $dp_context || empty( $dp_context['post'] ) ) {
	exit;
}

/** @var WP_Post $dp_post */
$dp_post = $dp_context['post'];

global $post, $wp_query;
$post = $dp_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
setup_postdata( $dp_post );

$dp_review_mode = ! empty( $dp_context['settings']['default_review_mode'] );
$dp_fb_count    = is_array( $dp_context['feedback'] ) ? count( $dp_context['feedback'] ) : 0;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow, noarchive, nosnippet" />
	<title><?php echo esc_html( get_the_title( $dp_post ) . ' — ' . __( 'Private Draft Preview', 'draftpin' ) ); ?></title>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'draftpin-preview-body' . ( $dp_review_mode ? ' draftpin-review-active' : '' ) ); ?>>
<?php wp_body_open(); ?>

<div class="draftpin-notice-banner" role="status">
	<?php esc_html_e( "You're viewing a private draft preview. Your feedback will be shared with the content author.", 'draftpin' ); ?>
</div>

<main id="draftpin-preview-root" class="draftpin-preview-container">
	<article id="post-<?php echo esc_attr( (string) $dp_post->ID ); ?>" <?php post_class( 'draftpin-article', $dp_post ); ?>>
		<header class="draftpin-article-header">
			<h1 class="draftpin-article-title entry-title" data-draftpin-target="heading"><?php echo esc_html( get_the_title( $dp_post ) ); ?></h1>
			<?php if ( has_post_thumbnail( $dp_post ) ) : ?>
				<figure class="draftpin-featured-media" data-draftpin-target="image">
					<?php echo get_the_post_thumbnail( $dp_post, 'large' ); ?>
				</figure>
			<?php endif; ?>
		</header>

		<div class="draftpin-article-content entry-content">
			<?php
			// Render Gutenberg blocks and shortcodes exactly as WordPress does on the frontend.
			echo apply_filters( 'the_content', (string) $dp_post->post_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
	</article>
</main>

<div id="draftpin-pins-layer" aria-live="polite"></div>

<div id="draftpin-toolbar" class="draftpin-toolbar-bar" role="region" aria-label="<?php esc_attr_e( 'DraftPin review toolbar', 'draftpin' ); ?>">
	<div class="draftpin-toolbar-brand">
		<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
			<path d="M12 2C7.86 2 4.5 5.36 4.5 9.5C4.5 14.89 12 22 12 22C12 22 19.5 14.89 19.5 9.5C19.5 5.36 16.14 2 12 2Z" fill="#4F46E5"/>
			<circle cx="12" cy="9.5" r="3" fill="#FFFFFF"/>
		</svg>
		<span><?php esc_html_e( 'DraftPin', 'draftpin' ); ?></span>
	</div>

	<div class="draftpin-toolbar-controls">
		<button type="button" id="dp-toggle-review" class="dp-tb-btn <?php echo $dp_review_mode ? 'is-active' : ''; ?>" aria-pressed="<?php echo $dp_review_mode ? 'true' : 'false'; ?>">
			<?php esc_html_e( 'Review Mode', 'draftpin' ); ?>
		</button>
		<button type="button" id="dp-add-general" class="dp-tb-btn dp-tb-primary">
			<?php esc_html_e( 'Add Feedback', 'draftpin' ); ?>
		</button>
		<button type="button" id="dp-toggle-drawer" class="dp-tb-btn">
			<?php esc_html_e( 'Feedback', 'draftpin' ); ?> (<span id="dp-feedback-count"><?php echo esc_html( (string) $dp_fb_count ); ?></span>)
		</button>
		<input type="text" id="dp-toolbar-name" class="dp-tb-input" maxlength="120" placeholder="<?php esc_attr_e( 'Your name (optional)', 'draftpin' ); ?>" aria-label="<?php esc_attr_e( 'Reviewer name', 'draftpin' ); ?>" />
		<button type="button" id="dp-help-btn" class="dp-tb-btn dp-tb-icon-btn" aria-label="<?php esc_attr_e( 'Review instructions', 'draftpin' ); ?>">?</button>
	</div>
</div>

<div id="draftpin-toast" class="draftpin-toast" role="alert" hidden></div>

<?php
wp_reset_postdata();
wp_footer();
?>
</body>
</html>
