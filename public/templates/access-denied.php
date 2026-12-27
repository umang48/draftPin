<?php
/**
 * Access-denied template for invalid, expired, or revoked DraftPin preview links.
 * Never reveals unpublished post titles, slugs, or content.
 *
 * @package DraftPin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dp_reason = isset( $reason ) ? (string) $reason : 'invalid';

$dp_heading = __( 'Preview Link Unavailable', 'draftpin' );
$dp_message = __( 'This preview link is not valid. Please ask the content author for a fresh DraftPin preview link.', 'draftpin' );

if ( 'expired' === $dp_reason ) {
	$dp_heading = __( 'This Preview Link Has Expired', 'draftpin' );
	$dp_message = __( 'The temporary access window for this draft has ended. Contact the content author if you still need to review it.', 'draftpin' );
} elseif ( 'revoked' === $dp_reason ) {
	$dp_heading = __( 'This Preview Link Was Revoked', 'draftpin' );
	$dp_message = __( 'The author turned off access for this preview link. Any feedback submitted earlier remains safely stored.', 'draftpin' );
} elseif ( 'published' === $dp_reason ) {
	$dp_heading = __( 'This Post Is Already Published', 'draftpin' );
	$dp_message = __( 'Guest preview links are reserved for unpublished drafts. Visit the live website to view published articles.', 'draftpin' );
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow, noarchive, nosnippet" />
	<title><?php echo esc_html( $dp_heading ); ?></title>
	<style>
		body {
			margin: 0;
			min-height: 100vh;
			display: flex;
			align-items: center;
			justify-content: center;
			background: #f8fafc;
			color: #1e293b;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
			padding: 24px;
			box-sizing: border-box;
		}
		.dp-denied-card {
			width: 100%;
			max-width: 440px;
			background: #ffffff;
			border: 1px solid #e2e8f0;
			border-radius: 12px;
			padding: 36px 32px;
			text-align: center;
			box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
		}
		.dp-denied-mark {
			width: 44px;
			height: 44px;
			margin: 0 auto 18px;
			border-radius: 10px;
			background: #eef2ff;
			display: flex;
			align-items: center;
			justify-content: center;
		}
		h1 {
			font-size: 20px;
			margin: 0 0 10px;
			color: #0f172a;
		}
		p {
			font-size: 14px;
			line-height: 1.6;
			color: #475569;
			margin: 0 0 24px;
		}
		a {
			display: inline-block;
			padding: 10px 18px;
			background: #4f46e5;
			color: #ffffff;
			text-decoration: none;
			border-radius: 8px;
			font-size: 14px;
			font-weight: 600;
		}
		a:hover {
			background: #4338ca;
		}
	</style>
</head>
<body>
	<main class="dp-denied-card">
		<div class="dp-denied-mark" aria-hidden="true">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none">
				<path d="M12 2C7.86 2 4.5 5.36 4.5 9.5C4.5 14.89 12 22 12 22C12 22 19.5 14.89 19.5 9.5C19.5 5.36 16.14 2 12 2Z" fill="#4F46E5"/>
				<circle cx="12" cy="9.5" r="3" fill="#FFFFFF"/>
			</svg>
		</div>
		<h1><?php echo esc_html( $dp_heading ); ?></h1>
		<p><?php echo esc_html( $dp_message ); ?></p>
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return to Home', 'draftpin' ); ?></a>
	</main>
</body>
</html>
