<?php
defined( 'ABSPATH' ) || exit;

/**
 * Per-site settings (one option, autoload off). All values are validated on save and again on use.
 * Brand falls back to the site title, so a fresh install carries no vendor or client name.
 */
final class ABM_Settings {

	const OPTION = 'abm_settings';
	const SCHEMA = 1;

	private static $cache = null;

	public static function defaults(): array {
		return array(
			'_v'                  => self::SCHEMA,
			'brand_name'          => '',
			'brand_short'         => '',
			'logo_id'             => 0,
			'color_primary'       => '#172B25',
			'color_secondary'     => '#FFF6E3',
			'color_accent'        => '#C6A36A',
			'color_bg'            => '#F7F7F4',
			'language'            => 'bn', // bn | en | auto (auto = Bangla only when the site locale is Bangla).
			'delete_on_uninstall' => 'no',
		);
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	public static function get( string $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	public static function reset_cache(): void {
		self::$cache = null;
	}

	/** Create the settings option on first run, carrying over the two legacy options from v0.2-0.4. */
	public static function maybe_migrate(): void {
		$stored = get_option( self::OPTION, false );
		if ( is_array( $stored ) && (int) ( $stored['_v'] ?? 0 ) >= self::SCHEMA ) {
			return;
		}
		$new    = self::defaults();
		$legacy = get_option( 'abm_language', '' );
		if ( in_array( $legacy, array( 'bn', 'en' ), true ) ) {
			$new['language'] = $legacy;
		}
		if ( 'yes' === get_option( 'abm_delete_data_on_uninstall', 'no' ) ) {
			$new['delete_on_uninstall'] = 'yes';
		}
		if ( is_array( $stored ) ) {
			$new = array_merge( $new, $stored );
		}
		$new['_v'] = self::SCHEMA;
		update_option( self::OPTION, $new, false );
		self::reset_cache();
	}

	/* ---------- validation ---------- */

	private static function hex( $value ): string {
		$hex = sanitize_hex_color( is_string( $value ) ? trim( $value ) : '' );
		if ( ! $hex ) {
			return '';
		}
		if ( 4 === strlen( $hex ) ) {
			$hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
		}
		return strtoupper( $hex );
	}

	private static function luminance( string $hex ): float {
		$channels = array( hexdec( substr( $hex, 1, 2 ) ), hexdec( substr( $hex, 3, 2 ) ), hexdec( substr( $hex, 5, 2 ) ) );
		foreach ( $channels as $i => $c ) {
			$c              = $c / 255;
			$channels[ $i ] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	public static function contrast( string $a, string $b ): float {
		$l1 = self::luminance( $a );
		$l2 = self::luminance( $b );
		return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
	}

	/** Merge $in over the stored settings. Invalid fields keep their old value and add a message to $errors. */
	public static function sanitize( array $in, array &$errors = array() ): array {
		$cur = self::all();
		$out = $cur;

		if ( isset( $in['brand_name'] ) && is_string( $in['brand_name'] ) ) {
			$out['brand_name'] = mb_substr( trim( sanitize_text_field( $in['brand_name'] ) ), 0, 60 );
		}
		if ( isset( $in['brand_short'] ) && is_string( $in['brand_short'] ) ) {
			$out['brand_short'] = mb_substr( trim( sanitize_text_field( $in['brand_short'] ) ), 0, 4 );
		}

		$labels = array(
			'color_primary'   => 'Primary color',
			'color_secondary' => 'Secondary color',
			'color_accent'    => 'Accent color',
			'color_bg'        => 'Background color',
		);
		foreach ( $labels as $key => $label ) {
			if ( isset( $in[ $key ] ) ) {
				$hex = self::hex( $in[ $key ] );
				if ( '' === $hex ) {
					$errors[] = $label . ' is not a valid color (use #RRGGBB).';
				} else {
					$out[ $key ] = $hex;
				}
			}
		}
		// Keep text readable on the sidebar (secondary on primary) and on the active item (primary on accent).
		// The primary color is also the page text color, so it must read well on white cards and on the page background.
		if (
			self::contrast( $out['color_secondary'], $out['color_primary'] ) < 4.5
			|| self::contrast( $out['color_primary'], $out['color_accent'] ) < 3.0
			|| self::contrast( $out['color_primary'], '#FFFFFF' ) < 4.5
			|| self::contrast( $out['color_primary'], $out['color_bg'] ) < 4.5
		) {
			$errors[] = 'These colors would make text hard to read, so the previous colors were kept.';
			foreach ( array_keys( $labels ) as $key ) {
				$out[ $key ] = $cur[ $key ];
			}
		}

		if ( isset( $in['language'] ) ) {
			if ( in_array( $in['language'], array( 'bn', 'en', 'auto' ), true ) ) {
				$out['language'] = $in['language'];
			} else {
				$errors[] = 'Unknown language.';
			}
		}

		if ( isset( $in['logo_id'] ) ) {
			$id = absint( $in['logo_id'] );
			if ( 0 === $id || wp_attachment_is_image( $id ) ) {
				$out['logo_id'] = $id;
			} else {
				$errors[] = 'The selected logo is not an image.';
			}
		}

		if ( isset( $in['delete_on_uninstall'] ) ) {
			$out['delete_on_uninstall'] = 'yes' === $in['delete_on_uninstall'] ? 'yes' : 'no';
		}

		$out['_v'] = self::SCHEMA;
		return $out;
	}

	/** Save; returns the list of validation messages (empty when everything was accepted). */
	public static function update( array $in ): array {
		$errors = array();
		$new    = self::sanitize( $in, $errors );
		update_option( self::OPTION, $new, false );
		self::reset_cache();
		return $errors;
	}

	/* ---------- brand helpers ---------- */

	public static function brand_name(): string {
		$name = (string) self::get( 'brand_name', '' );
		if ( '' === $name ) {
			$name = trim( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		}
		return '' !== $name ? $name : 'ShohozDashboard';
	}

	public static function brand_short(): string {
		$short = (string) self::get( 'brand_short', '' );
		if ( '' !== $short ) {
			return $short;
		}
		$words = preg_split( '/\s+/u', self::brand_name(), -1, PREG_SPLIT_NO_EMPTY );
		if ( count( $words ) > 1 ) {
			$short = '';
			foreach ( array_slice( $words, 0, 3 ) as $w ) {
				$short .= mb_substr( $w, 0, 1 );
			}
		} else {
			$short = mb_substr( $words[0] ?? 'SD', 0, 2 );
		}
		return mb_strtoupper( $short );
	}

	public static function logo_url(): string {
		$id = absint( self::get( 'logo_id', 0 ) );
		if ( ! $id ) {
			return '';
		}
		$url = wp_get_attachment_image_url( $id, 'medium' );
		return $url ? $url : '';
	}

	/** Validated colors for output (falls back to defaults if the stored value was tampered with). */
	public static function colors(): array {
		$d   = self::defaults();
		$out = array();
		foreach ( array( 'color_primary', 'color_secondary', 'color_accent', 'color_bg' ) as $key ) {
			$hex         = self::hex( self::get( $key, '' ) );
			$out[ $key ] = '' !== $hex ? $hex : $d[ $key ];
		}
		return $out;
	}
}
