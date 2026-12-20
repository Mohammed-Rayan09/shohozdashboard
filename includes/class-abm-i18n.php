<?php
defined( 'ABSPATH' ) || exit;

/** Dashboard language: the user's own choice (bn|en), else the site setting bn | en | auto (auto = Bangla only when the site locale is Bangla). */
final class ABM_I18n {

	const USER_META = 'abm_language';

	public static function mode(): string {
		// A signed-in user's own choice (dashboard language button) wins over the site setting.
		if ( is_user_logged_in() ) {
			$own = get_user_meta( get_current_user_id(), self::USER_META, true );
			if ( in_array( $own, array( 'bn', 'en' ), true ) ) {
				return $own;
			}
		}
		$mode = (string) ABM_Settings::get( 'language', 'bn' );
		return in_array( $mode, array( 'bn', 'en', 'auto' ), true ) ? $mode : 'bn';
	}

	public static function is_bangla(): bool {
		$mode = self::mode();
		if ( 'auto' === $mode ) {
			return 0 === strpos( get_locale(), 'bn' );
		}
		return 'bn' === $mode;
	}

	public static function activate_dashboard_language(): void {
		if ( ! self::is_bangla() ) {
			// Source strings are English. WordPress loads translations lazily, so the domain may not be loaded yet:
			// unload it and also mark it as unloaded so it is not re-loaded from the site locale later.
			global $l10n_unloaded;
			unload_textdomain( 'shohozdashboard' );
			$l10n_unloaded                                = (array) $l10n_unloaded;
			$l10n_unloaded['shohozdashboard'] = true;
			return;
		}
		$mo = ABM_PATH . 'languages/shohozdashboard-bn_BD.mo';
		if ( is_readable( $mo ) ) {
			unload_textdomain( 'shohozdashboard' );
			load_textdomain( 'shohozdashboard', $mo );
		}
	}

	public static function html_lang(): string {
		return self::is_bangla() ? 'bn-BD' : 'en';
	}
}
