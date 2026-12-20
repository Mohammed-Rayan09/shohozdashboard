<?php
defined( 'ABSPATH' ) || exit;

/** Installer-level settings page in wp-admin (Settings > Business Manager). Owners use the dashboard, not this page. */
final class ABM_Admin {

	const PAGE = 'abm-settings';

	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_abm_save_settings', array( __CLASS__, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ABM_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu(): void {
		add_options_page( 'ShohozDashboard', 'ShohozDashboard', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function settings_url(): string {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	public static function action_links( $links ) {
		$extra = array( '<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'shohozdashboard' ) . '</a>' );
		if ( ABM_Plugin::woocommerce_active() ) {
			$extra[] = '<a href="' . esc_url( ABM_Access::dashboard_url() ) . '">' . esc_html__( 'Open dashboard', 'shohozdashboard' ) . '</a>';
		}
		return array_merge( $extra, (array) $links );
	}

	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'shohozdashboard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'abm_save_settings' );

		$post   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- verified above.
		$input  = array();
		$fields = array( 'brand_name', 'brand_short', 'logo_id', 'color_primary', 'color_secondary', 'color_accent', 'color_bg', 'language' );
		foreach ( $fields as $f ) {
			if ( isset( $post[ $f ] ) ) {
				$input[ $f ] = $post[ $f ];
			}
		}
		$input['delete_on_uninstall'] = ! empty( $post['delete_on_uninstall'] ) ? 'yes' : 'no';

		$errors = ABM_Settings::update( $input );
		set_transient( 'abm_settings_notice_' . get_current_user_id(), $errors, 60 );
		wp_safe_redirect( add_query_arg( 'abm_saved', '1', self::settings_url() ) );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_media();
		$s       = ABM_Settings::all();
		$colors  = ABM_Settings::colors();
		$logo    = ABM_Settings::logo_url();
		$notice  = null;
		if ( isset( $_GET['abm_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$notice = get_transient( 'abm_settings_notice_' . get_current_user_id() );
			delete_transient( 'abm_settings_notice_' . get_current_user_id() );
		}
		?>
		<div class="wrap">
			<h1>ShohozDashboard</h1>
			<?php if ( is_array( $notice ) ) : ?>
				<?php if ( empty( $notice ) ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'shohozdashboard' ); ?></p></div>
				<?php else : ?>
					<div class="notice notice-warning"><p><?php esc_html_e( 'Saved with changes:', 'shohozdashboard' ); ?></p><ul style="list-style:disc;margin-left:20px"><?php foreach ( $notice as $msg ) : ?><li><?php echo esc_html( $msg ); ?></li><?php endforeach; ?></ul></div>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( ABM_Plugin::woocommerce_active() ) : ?>
				<p><a class="button button-primary" href="<?php echo esc_url( ABM_Access::dashboard_url() ); ?>"><?php esc_html_e( 'Open dashboard', 'shohozdashboard' ); ?></a></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="abm_save_settings">
				<?php wp_nonce_field( 'abm_save_settings' ); ?>
				<h2><?php esc_html_e( 'Branding', 'shohozdashboard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="abm_brand_name"><?php esc_html_e( 'Business name', 'shohozdashboard' ); ?></label></th>
						<td><input type="text" id="abm_brand_name" name="brand_name" class="regular-text" maxlength="60" value="<?php echo esc_attr( $s['brand_name'] ); ?>" placeholder="<?php echo esc_attr( ABM_Settings::brand_name() ); ?>">
						<p class="description"><?php esc_html_e( 'Shown in the dashboard and login page. Leave empty to use the site title.', 'shohozdashboard' ); ?></p></td></tr>
					<tr><th><label for="abm_brand_short"><?php esc_html_e( 'Short mark', 'shohozdashboard' ); ?></label></th>
						<td><input type="text" id="abm_brand_short" name="brand_short" size="6" maxlength="4" value="<?php echo esc_attr( $s['brand_short'] ); ?>" placeholder="<?php echo esc_attr( ABM_Settings::brand_short() ); ?>">
						<p class="description"><?php esc_html_e( 'Up to 4 characters, used when there is no logo.', 'shohozdashboard' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Logo', 'shohozdashboard' ); ?></th>
						<td><input type="hidden" id="abm_logo_id" name="logo_id" value="<?php echo esc_attr( (string) absint( $s['logo_id'] ) ); ?>">
						<img id="abm_logo_preview" src="<?php echo esc_url( $logo ); ?>" alt="" style="max-width:120px;max-height:60px;display:<?php echo $logo ? 'block' : 'none'; ?>;margin-bottom:8px;background:#eee;padding:4px">
						<button type="button" class="button" id="abm_logo_pick"><?php esc_html_e( 'Choose logo', 'shohozdashboard' ); ?></button>
						<button type="button" class="button" id="abm_logo_clear"><?php esc_html_e( 'Remove', 'shohozdashboard' ); ?></button></td></tr>
				</table>
				<h2><?php esc_html_e( 'Colors', 'shohozdashboard' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$color_fields = array(
						'color_primary'   => __( 'Primary (sidebar, buttons)', 'shohozdashboard' ),
						'color_secondary' => __( 'Secondary (text on primary)', 'shohozdashboard' ),
						'color_accent'    => __( 'Accent (active item)', 'shohozdashboard' ),
						'color_bg'        => __( 'Page background', 'shohozdashboard' ),
					);
					foreach ( $color_fields as $key => $label ) :
						?>
						<tr><th><label for="abm_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
							<td><input type="color" id="abm_<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( strtolower( $colors[ $key ] ) ); ?>"></td></tr>
					<?php endforeach; ?>
				</table>
				<h2><?php esc_html_e( 'Language', 'shohozdashboard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="abm_language"><?php esc_html_e( 'Dashboard language', 'shohozdashboard' ); ?></label></th>
						<td><select id="abm_language" name="language">
							<option value="bn" <?php selected( $s['language'], 'bn' ); ?>>বাংলা</option>
							<option value="en" <?php selected( $s['language'], 'en' ); ?>>English</option>
							<option value="auto" <?php selected( $s['language'], 'auto' ); ?>><?php esc_html_e( 'Follow the site language', 'shohozdashboard' ); ?></option>
						</select></td></tr>
				</table>
				<h2><?php esc_html_e( 'Data', 'shohozdashboard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'On uninstall', 'shohozdashboard' ); ?></th>
						<td><label><input type="checkbox" name="delete_on_uninstall" value="yes" <?php checked( $s['delete_on_uninstall'], 'yes' ); ?>> <?php esc_html_e( 'Delete all plugin data (tables, roles, settings) when the plugin is deleted', 'shohozdashboard' ); ?></label></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<script>
		(function(){
			var pick=document.getElementById('abm_logo_pick'),clr=document.getElementById('abm_logo_clear'),
				idf=document.getElementById('abm_logo_id'),pv=document.getElementById('abm_logo_preview'),frame;
			pick.addEventListener('click',function(){
				if(!frame){frame=wp.media({title:'Logo',multiple:false,library:{type:'image'}});
					frame.on('select',function(){var a=frame.state().get('selection').first().toJSON();
						idf.value=a.id;pv.src=(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url);pv.style.display='block';});
					frame.on('open',function(){frame.content.mode('browse');});}
				frame.open();
			});
			clr.addEventListener('click',function(){idf.value='0';pv.removeAttribute('src');pv.style.display='none';});
		}());
		</script>
		<?php
	}
}
