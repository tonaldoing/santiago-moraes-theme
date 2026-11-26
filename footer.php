<?php
/**
 * Footer template — Rebranding.
 *
 * @package Santiago_Moraes
 */

defined( 'ABSPATH' ) || exit;

$logo_text = sm_get_option( 'sm_logo_text', 'Santiago Moraes' );

$footer_social = array(
	'spotify'    => array( 'url' => sm_get_option( 'sm_social_spotify', 'https://open.spotify.com/artist/2pfLPT9ZTkPrLd8ZJiDBld' ), 'label' => 'Spotify' ),
	'youtube'    => array( 'url' => sm_get_option( 'sm_social_youtube', 'https://www.youtube.com/@SantiagoMoraesMusica' ), 'label' => 'YouTube' ),
	'bandcamp'   => array( 'url' => sm_get_option( 'sm_social_bandcamp', 'https://santiagomoraes.bandcamp.com/' ), 'label' => 'Bandcamp' ),
	'instagram'  => array( 'url' => sm_get_option( 'sm_social_instagram', 'https://www.instagram.com/santiagomoraes_' ), 'label' => 'Instagram' ),
	'soundcloud' => array( 'url' => sm_get_option( 'sm_social_soundcloud', 'https://soundcloud.com/santiago-moraes' ), 'label' => 'SoundCloud' ),
);

$active_social = array_filter( $footer_social, function ( $data ) {
	return ! empty( $data['url'] );
} );

$footer_bio = trim( wp_strip_all_tags( (string) sm_get_option( 'sm_seo_bio', '' ) ) );
?>

<footer class="site-footer" id="site-footer">
	<div class="site-footer__inner">

		<div class="site-footer__brand">
			<p class="site-footer__name">Santiago<br>Moraes</p>
			<?php if ( $footer_bio ) : ?>
				<p class="site-footer__bio"><?php echo esc_html( $footer_bio ); ?></p>
			<?php endif; ?>
			<p class="site-footer__copy">&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php echo esc_html( $logo_text ); ?> &middot; <?php esc_html_e( 'Todos los derechos reservados', 'santiago-moraes' ); ?></p>
		</div>

		<?php
		if ( has_nav_menu( 'footer' ) ) :
			wp_nav_menu(
				array(
					'theme_location'       => 'footer',
					'container'            => 'nav',
					'container_class'      => 'footer-nav',
					'container_aria_label' => __( 'Pie de página', 'santiago-moraes' ),
					'menu_class'           => 'footer-nav__list',
					'depth'                => 1,
					'fallback_cb'          => false,
				)
			);
		else :
			?>
			<nav class="footer-nav" aria-label="<?php esc_attr_e( 'Pie de página', 'santiago-moraes' ); ?>">
				<ul class="footer-nav__list">
					<li><a href="<?php echo esc_url( sm_cancionero_url() ); ?>"><?php esc_html_e( 'Cancionero', 'santiago-moraes' ); ?></a></li>
					<li><a href="<?php echo esc_url( home_url( '/#discos' ) ); ?>"><?php esc_html_e( 'Discos', 'santiago-moraes' ); ?></a></li>
					<li><a href="<?php echo esc_url( home_url( '/#shows' ) ); ?>"><?php esc_html_e( 'Shows', 'santiago-moraes' ); ?></a></li>
					<li><a href="<?php echo esc_url( sm_contact_url() ); ?>"><?php esc_html_e( 'Contacto', 'santiago-moraes' ); ?></a></li>
				</ul>
			</nav>
			<?php
		endif;
		?>

		<?php if ( $active_social ) : ?>
			<div class="footer-social">
				<?php foreach ( $active_social as $key => $data ) : ?>
					<a href="<?php echo esc_url( $data['url'] ); ?>" class="footer-social__link footer-social__link--<?php echo esc_attr( $key ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $data['label'] ); ?>">
						<?php echo sm_social_icon( $key, 20 ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
