<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only tutorial directory in the WBR Settings screen.
 *
 * Videos open on YouTube only after a user follows a link. No embeds, tracking
 * scripts, external thumbnail requests, options or booking hooks are added.
 */
final class VideoTutorialsTab {

	private const PLAYLIST_URL = 'https://www.youtube.com/playlist?list=PLASiL2XAuWRU';

	/**
	 * @return array<int, array{title: string, url: string}>
	 */
	private static function episodes(): array {
		return array(
			1 => array(
				'title' => __( 'Install DevAgent WBR', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/dhtdLT9qekY',
			),
			2 => array(
				'title' => __( 'First Simple Booking', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/xkruv8Z5R9w',
			),
			3 => array(
				'title' => __( 'Variable Booking Products', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/ZNfMsf2Bn1U',
			),
			4 => array(
				'title' => __( 'Day vs Night Bookings', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/M2isO1CpIwQ',
			),
			5 => array(
				'title' => __( 'Availability & Capacity', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/ZsSmjSuKIX0',
			),
			6 => array(
				'title' => __( 'Booking Flow', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/HjFLfz_FPzI',
			),
			7 => array(
				'title' => __( 'Orders & Emails', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/JjuTB2P2x1w',
			),
			8 => array(
				'title' => __( 'Calendar & Bookings', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/LgJoqZGdiJ0',
			),
			9 => array(
				'title' => __( 'Limits & Next Tools', 'devagent-wbr-rentals-bookings' ),
				'url'   => 'https://youtu.be/e0zRAF-8rgQ',
			),
		);
	}

	/**
	 * Render a thumbnail from the plugin package, or a branded text fallback.
	 * No third-party asset is requested from the WordPress admin.
	 */
	private static function thumbnail( int $number, string $title ): void {
		$relative = 'assets/images/tutorials/WBR-video-part' . $number . '.webp';
		if ( is_file( DEVAWBRENTBK_PLUGIN_DIR . '/' . $relative ) ) {
			echo '<img class="devawbrentbk-tutorials__image" src="' . esc_url( DEVAWBRENTBK_PLUGIN_URL . $relative ) . '" alt="' . esc_attr( $title ) . '" width="640" height="360" loading="lazy" decoding="async" />';
			return;
		}

		/* translators: %d: episode number. */
		$part_label = sprintf( __( 'Part %d of 9', 'devagent-wbr-rentals-bookings' ), $number );

		echo '<span class="devawbrentbk-tutorials__image-fallback" aria-hidden="true">';
		echo '<span class="devawbrentbk-tutorials__fallback-brand">DevAgent WBR</span>';
		echo '<span class="devawbrentbk-tutorials__fallback-title">' . esc_html( $title ) . '</span>';
		echo '<span class="devawbrentbk-tutorials__fallback-part">' . esc_html( $part_label ) . '</span>';
		echo '</span>';
	}

	public static function render(): void {
		$episodes = self::episodes();

		echo '<div class="devawbrentbk-tutorials">';
		echo '<section class="devawbrentbk-tutorials__hero" aria-labelledby="devawbrentbk-tutorials-heading">';
		echo '<div class="devawbrentbk-tutorials__hero-text">';
		echo '<p class="devawbrentbk-tutorials__eyebrow">' . esc_html__( 'Official video guide · 9 episodes', 'devagent-wbr-rentals-bookings' ) . '</p>';
		echo '<h2 id="devawbrentbk-tutorials-heading">' . esc_html__( 'Learn DevAgent WBR step by step', 'devagent-wbr-rentals-bookings' ) . '</h2>';
		echo '<p>' . esc_html__( 'Follow the complete video series to install the plugin, create booking products, configure availability, and manage reservations in WooCommerce.', 'devagent-wbr-rentals-bookings' ) . '</p>';
		echo '<p><a class="button button-primary devawbrentbk-tutorials__primary-button" href="' . esc_url( self::PLAYLIST_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Watch the full playlist', 'devagent-wbr-rentals-bookings' ) . ' <span aria-hidden="true">↗</span></a></p>';
		echo '</div>';
		echo '<a class="devawbrentbk-tutorials__hero-cover" href="' . esc_url( $episodes[1]['url'] ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__( 'Watch episode 1 on YouTube (opens in a new tab)', 'devagent-wbr-rentals-bookings' ) . '">';
		self::thumbnail( 1, $episodes[1]['title'] );
		echo '<span class="devawbrentbk-tutorials__play" aria-hidden="true">▶</span></a>';
		echo '</section>';

		echo '<div class="devawbrentbk-tutorials__episodes-head">';
		echo '<h2>' . esc_html__( 'Tutorial episodes', 'devagent-wbr-rentals-bookings' ) . '</h2>';
		echo '<p>' . esc_html__( 'Choose any lesson to watch on YouTube. Videos are not embedded in your WordPress dashboard.', 'devagent-wbr-rentals-bookings' ) . '</p></div>';
		echo '<div class="devawbrentbk-tutorials__grid">';
		foreach ( $episodes as $number => $episode ) {
			/* translators: %d: episode number. */
			$part_label    = sprintf( __( 'Part %d of 9', 'devagent-wbr-rentals-bookings' ), $number );
			$accessibility = sprintf(
				/* translators: 1: episode number, 2: episode name. */
				__( 'Watch episode %1$d: %2$s on YouTube (opens in a new tab)', 'devagent-wbr-rentals-bookings' ),
				$number,
				$episode['title']
			);
			echo '<a class="devawbrentbk-tutorials__card" href="' . esc_url( $episode['url'] ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $accessibility ) . '">';
			echo '<span class="devawbrentbk-tutorials__thumbnail">';
			self::thumbnail( $number, $episode['title'] );
			echo '</span><span class="devawbrentbk-tutorials__card-content">';
			echo '<span class="devawbrentbk-tutorials__part">' . esc_html( $part_label ) . '</span>';
			echo '<strong>' . esc_html( $episode['title'] ) . '</strong>';
			echo '<span class="devawbrentbk-tutorials__watch">' . esc_html__( 'Watch episode', 'devagent-wbr-rentals-bookings' ) . ' <span aria-hidden="true">↗</span></span>';
			echo '</span></a>';
		}
		echo '</div>';
		echo '</div>';
	}
}
