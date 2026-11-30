<?php
namespace Splet99\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Image sizes WordPress shouldn't create for new uploads. Existing files are never touched and the original is always kept.
final class Images {

	const FIELD = 'image_sizes_off';

	// Set only on a fresh install, so sites that update keep creating every size until the owner saves the tab.
	const FRESH_OPT = 'splet99_woo_image_defaults';

	// Off by default on fresh installs: sizes almost no page shows.
	const DEFAULT_OFF = array(
		'1536x1536',
		'2048x2048',
		'et-pb-post-main-image-fullwidth-large',
		'et-pb-portfolio-module-image',
		'et-pb-portfolio-image-single',
	);

	// Turning these off makes pages load the full original instead, so they stay on.
	const KEEP = array(
		'thumbnail',
		'medium',
		'medium_large',
		'large',
		'et-pb-post-main-image',
		'et-pb-image--responsive--desktop',
		'et-pb-image--responsive--tablet',
		'et-pb-image--responsive--phone',
		'woocommerce_thumbnail',
		'woocommerce_single',
		'woocommerce_gallery_thumbnail',
	);

	const NOTES = array(
		'thumbnail'                             => 'WordPress: sličice v administraciji',
		'medium'                                => 'WordPress: srcset',
		'medium_large'                          => 'WordPress: srcset za telefone in tablice',
		'large'                                 => 'WordPress: srcset',
		'1536x1536'                             => 'WordPress: srcset za zelo velike zaslone',
		'2048x2048'                             => 'WordPress: srcset za zelo velike zaslone',
		'et-pb-post-main-image'                 => 'Divi: modul Blog',
		'et-pb-post-main-image-fullwidth'       => 'Divi: slika prispevka, Blog v polni širini',
		'et-pb-post-main-image-fullwidth-large' => 'Divi: 2880 px za zaslone retina',
		'et-pb-portfolio-image'                 => 'Divi: Galerija (ležeče) in Portfolio',
		'et-pb-gallery-module-image-portrait'   => 'Divi: Galerija (pokončno)',
		'et-pb-portfolio-module-image'          => 'Divi: Portfolio v polni širini',
		'et-pb-portfolio-image-single'          => 'Divi: stran projekta',
		'et-pb-image--responsive--desktop'      => 'Divi: odzivne različice slik',
		'et-pb-image--responsive--tablet'       => 'Divi: odzivne različice slik',
		'et-pb-image--responsive--phone'        => 'Divi: odzivne različice slik',
		'woocommerce_thumbnail'                 => 'WooCommerce: trgovina in kategorije',
		'woocommerce_single'                    => 'WooCommerce: stran izdelka',
		'woocommerce_gallery_thumbnail'         => 'WooCommerce: sličice galerije izdelka',
	);

	public static function init() {
		// Also used by WordPress when it resumes an interrupted upload, so skipped sizes aren't "missing".
		add_filter( 'intermediate_image_sizes_advanced', array( __CLASS__, 'skip_sizes' ), 20 );
	}

	public static function off_sizes() {
		if ( Plugin::is_saved( self::FIELD ) ) {
			$settings = Plugin::settings();

			return (array) $settings[ self::FIELD ];
		}

		return get_option( self::FRESH_OPT ) ? self::DEFAULT_OFF : array();
	}

	public static function skip_sizes( $sizes ) {
		if ( ! is_array( $sizes ) ) {
			return $sizes;
		}

		foreach ( self::off_sizes() as $name ) {
			unset( $sizes[ $name ] );
		}

		return $sizes;
	}

	// The form ticks the sizes to create; what is stored is the unticked ones, so a size added later is created.
	public static function posted_off() {
		$on = isset( $_POST['image_sizes_on'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['image_sizes_on'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput

		return array_values( array_diff( array_keys( wp_get_registered_image_subsizes() ), $on ) );
	}

	public static function render() {
		$off   = self::off_sizes();
		$sizes = wp_get_registered_image_subsizes();
		?>
		<p>Označene velikosti WordPress ustvari ob vsakem nalaganju slike. Neoznačene se pri <strong>novih</strong> nalaganjih ne ustvarijo; obstoječe slike ostanejo, kot so, izvirnik se vedno shrani.</p>
		<p>Velikosti z oznako <em>pusti vklopljeno</em> uporabljajo strani: brez njih se naloži celoten izvirnik in stran je počasnejša.</p>
		<?php if ( ! Plugin::is_saved( self::FIELD ) ) : ?>
			<p class="description">
				<?php if ( get_option( self::FRESH_OPT ) ) : ?>
					Privzeto so na novi namestitvi izklopljene velikosti, ki jih skoraj nobena stran ne prikaže. Po prvem shranjevanju velja tvoja izbira.
				<?php else : ?>
					Dokler zavihka ne shraniš, se ustvarijo vse velikosti, kot doslej.
				<?php endif; ?>
			</p>
		<?php endif; ?>
		<table class="widefat striped" style="max-width:760px">
			<thead>
				<tr>
					<td class="check-column"></td>
					<th>Velikost</th>
					<th>Mere</th>
					<th>Uporaba</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $sizes as $name => $size ) : ?>
					<?php
					$field_id = 'splet99-size-' . md5( $name );
					$height   = (int) $size['height'];
					$dims     = (int) $size['width'] . ' × ' . ( $height > 0 && $height < 9999 ? $height : 'auto' ) . ( ! empty( $size['crop'] ) ? ', obrezano' : '' );
					$note     = isset( self::NOTES[ $name ] ) ? self::NOTES[ $name ] : '';
					?>
					<tr>
						<th scope="row" class="check-column">
							<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="image_sizes_on[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( ! in_array( $name, $off, true ) ); ?>>
						</th>
						<td><label for="<?php echo esc_attr( $field_id ); ?>"><strong><?php echo esc_html( $name ); ?></strong></label></td>
						<td><?php echo esc_html( $dims ); ?></td>
						<td>
							<?php echo esc_html( $note ); ?>
							<?php if ( in_array( $name, self::KEEP, true ) ) : ?>
								<br><em>pusti vklopljeno</em>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
