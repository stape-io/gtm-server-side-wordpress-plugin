<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tracking by code.
 */
class GTM_Server_Side_Tracking_Code {
	use GTM_Server_Side_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! GTM_Server_Side_Helpers::is_gtm_printed() ) {
			return;
		}

		$this->add_cookie_keeper();

		// phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.InlineComment.InvalidEndChar
		// add_action( 'login_head', array( $this, 'wp_head' ) );
		add_action( 'wp_head', array( $this, 'wp_head' ) );
	}

	/**
	 * Add GTM Head.
	 *
	 * @return void
	 */
	public function wp_head() {
		if ( GTM_Server_Side_Helpers::is_current_user_gtm_excluded() ) {
			return;
		}

		$this->print_login_state( is_user_logged_in() );

		if ( GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent() ) {
			$this->print_consent_reader();
		}

		if ( GTM_Server_Side_Helpers::is_enable_placement_gtm_consent() ) {
			$this->print_gtm_consent_loader();
		}

		if ( GTM_Server_Side_Helpers::has_gtm_custom_loader_from_api() ) {
			$this->print_gtm_custom_loader_from_api();
			return;
		}

		// The Stape identifier from the same-origin API key only works with the
		// loader from the API, so without it GTM loads straight from Google.
		if ( GTM_Server_Side_Helpers::has_same_origin_settings() ) {
			$this->print_google_gtm_code();
			return;
		}

		if ( GTM_Server_Side_Helpers::is_enable_cookie_keeper() ) {
			$this->print_cookie_keeper_gtm_code();
			return;
		}

		if ( GTM_Server_Side_Helpers::has_gtm_container_identifier() ) {
			$this->print_stape_gtm_code();
			return;
		}

		$this->print_default_gtm_code();
	}

	/**
	 * Print the login state into the dataLayer.
	 *
	 * Pushed without an event, so no trigger fires and GTM only stores the key,
	 * for every later event to read. Plain script, so the consent gate does not
	 * hold it back.
	 *
	 * @param  bool $is_logged_in Whether the visitor is logged in.
	 * @return void
	 */
	private function print_login_state( $is_logged_in ) {
		$data_layer = array( 'login_state' => $is_logged_in ? 'logged-in' : 'logged-out' );
		?>
		<script>
			window.dataLayer = window.dataLayer || [];
			window.dataLayer.push(<?php echo GTM_Server_Side_Helpers::array_to_json( $data_layer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>);
		</script>
		<?php
	}

	/**
	 * Print the script that sets and deletes `_sbp` by marketing consent.
	 *
	 * @return void
	 */
	private function print_consent_reader() {
		$reader = GTM_Server_Side_Helpers::get_inline_script( 'consent-reader.js' );
		if ( '' === $reader ) {
			$this->print_unreadable_script_error( 'consent-reader.js', '_sbp is not set' );
			return;
		}

		$config = array(
			'endpoint'      => GTM_Server_Side_Cookie_Keeper_Endpoint::url(),
			'cookieDomains' => GTM_Server_Side_Helpers::possible_cookie_domains(),
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo "<script>(function () {\n" . $reader . "\nwindow.gtmServerSideConsentReader = stapeConsentReader(" . wp_json_encode( $config, JSON_HEX_TAG ) . ");\n})();</script>\n";
	}

	/**
	 * Print default GTM Code.
	 *
	 * @return void
	 */
	private function print_default_gtm_code() {
		// phpcs:ignore Squiz.Strings.DoubleQuoteUsage.NotRequired
		echo "\n
		<!-- Google Tag Manager -->
		<script" . $this->print_tag_script_attrs() /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ . ">(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start': 
		            new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
		        j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
		        '" . esc_js( GTM_Server_Side_Helpers::get_gtm_container_url() ) . '/' . esc_js( GTM_Server_Side_Helpers::get_gtm_container_identifier() ) . ".js?id='+i+dl;f.parentNode.insertBefore(j,f);
		    })(window,document,'script','dataLayer','" . esc_js( GTM_Server_Side_Helpers::get_gtm_container_id() ) . "');</script>
		<!-- End Google Tag Manager -->
		";
	}

	/**
	 * Print Google's standard GTM code.
	 *
	 * @return void
	 */
	private function print_google_gtm_code() {
		// phpcs:ignore Squiz.Strings.DoubleQuoteUsage.NotRequired
		echo "\n
		<!-- Google Tag Manager -->
		<script" . $this->print_tag_script_attrs() /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ . ">(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
		            new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
		        j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
		        'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
		    })(window,document,'script','dataLayer','" . esc_js( GTM_Server_Side_Helpers::get_raw_gtm_container_id() ) . "');</script>
		<!-- End Google Tag Manager -->
		";
	}

	/**
	 * Print stape GTM Code.
	 *
	 * @return void
	 */
	private function print_stape_gtm_code() {
		// phpcs:ignore Squiz.Strings.DoubleQuoteUsage.NotRequired
		echo "\n
		<!-- Google Tag Manager -->
		<script" . $this->print_tag_script_attrs() /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ . ">(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src=\"" . esc_js( GTM_Server_Side_Helpers::get_gtm_container_url() ) . '/' . esc_js( GTM_Server_Side_Helpers::get_gtm_container_identifier() ) . ".js?\"+i;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . esc_js( GTM_Server_Side_Helpers::get_gtm_container_id() ) . "');</script>
		<!-- End Google Tag Manager -->
		";
	}

	/**
	 * Print cookie keeper GTM Code.
	 *
	 * @return void
	 */
	private function print_cookie_keeper_gtm_code() {
		echo '
		<!-- Google Tag Manager -->
		<script' . $this->print_tag_script_attrs() /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ . '>!function(){"use strict";function l(e){for(var t=e,r=0,n=document.cookie.split(";");r<n.length;r++){var o=n[r].split("=");if(o[0].trim()===t)return o[1]}}function s(e){return localStorage.getItem(e)}function u(e){return window[e]}function A(e,t){e=document.querySelector(e);return t?null==e?void 0:e.getAttribute(t):null==e?void 0:e.textContent}var e=window,t=document,r="script",n="dataLayer",o="' . esc_js( GTM_Server_Side_Helpers::get_gtm_container_url() ) . '",a="",i="' . esc_js( GTM_Server_Side_Helpers::get_gtm_container_identifier() ) . '",c="' . esc_js( GTM_Server_Side_Helpers::get_gtm_container_id() ) . '",g="cookie",v="_sbp",E="",d=!1;try{var d=!!g&&(m=navigator.userAgent,!!(m=new RegExp("Version/([0-9._]+)(.*Mobile)?.*Safari.*").exec(m)))&&16.4<=parseFloat(m[1]),f="stapeUserId"===g,I=d&&!f?function(e,t,r){void 0===t&&(t="");var n={cookie:l,localStorage:s,jsVariable:u,cssSelector:A},t=Array.isArray(t)?t:[t];if(e&&n[e])for(var o=n[e],a=0,i=t;a<i.length;a++){var c=i[a],c=r?o(c,r):o(c);if(c)return c}else console.warn("invalid uid source",e)}(g,v,E):void 0;d=d&&(!!I||f)}catch(e){console.error(e)}var m=e,g=(m[n]=m[n]||[],m[n].push({"gtm.start":(new Date).getTime(),event:"gtm.js"}),t.getElementsByTagName(r)[0]),v=I?"&bi="+encodeURIComponent(I):"",E=t.createElement(r),f=(d&&(i=8<i.length?i.replace(/([a-z]{8}$)/,"kp$1"):"kp"+i),!d&&a?a:o);E.async=!0,E.src=f+"/"+i+".js?"+c+v,null!=(e=g.parentNode)&&e.insertBefore(E,g)}();</script>
		<!-- End Google Tag Manager -->
		';
	}

	/**
	 * Print the script that holds `#custom-loader` back until consent, built from `assets/src/consent-gate.ts`.
	 *
	 * @return void
	 */
	private function print_gtm_consent_loader() {
		$gate = GTM_Server_Side_Helpers::get_inline_script( 'consent-gate.js' );
		if ( '' === $gate ) {
			// GTM stays held: without the script nothing on the page knows the visitor's consent.
			$this->print_unreadable_script_error( 'consent-gate.js', 'GTM is not loaded' );
			return;
		}

		echo '<script>' . $gate . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Say in the browser console that a script of the plugin is missing from the page.
	 *
	 * @param  string $name   File name in assets/js.
	 * @param  string $effect What the page does without it.
	 * @return void
	 */
	private function print_unreadable_script_error( $name, $effect ) {
		$message = "GTM Server Side: $effect, because assets/js/$name cannot be read. Reinstall the plugin.";

		echo '<script>console.error(' . wp_json_encode( $message, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ');</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Print GTM Code from api.
	 *
	 * @return void
	 */
	private function print_gtm_custom_loader_from_api() {
		$code = GTM_Server_Side_Helpers::get_gtm_custom_loader_from_api();
		if ( GTM_Server_Side_Helpers::is_enable_placement_gtm_consent() ) {
			$code = str_replace( '<script', '<script' . $this->print_tag_script_attrs(), $code );
		}
		echo $this->add_same_origin_service_worker_patch( $code ); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */
	}

	/**
	 * Place the service worker patch inside the loader's own script element.
	 *
	 * Sharing the element keeps the patch on the right side of the consent
	 * gate, which marks that element `type="text/plain"` until consent is
	 * granted, and guarantees the patch runs before the loader it precedes.
	 *
	 * @param  string $code Loader snippet.
	 * @return string
	 */
	private function add_same_origin_service_worker_patch( $code ) {
		$js = GTM_Server_Side_Helpers::get_same_origin_service_worker_patch_js();
		if ( '' === $js ) {
			return $code;
		}

		if ( ! preg_match( '/<script\b[^>]*>/i', $code, $matches, PREG_OFFSET_CAPTURE ) ) {
			return GTM_Server_Side_Helpers::get_same_origin_service_worker_patch() . $code;
		}

		return substr_replace( $code, $js, $matches[0][1] + strlen( $matches[0][0] ), 0 );
	}

	/**
	 * Print tag script attrs.
	 *
	 * @return string
	 */
	private function print_tag_script_attrs() {
		if ( GTM_Server_Side_Helpers::is_enable_placement_gtm_consent() ) {
			return ' type="text/plain" id="custom-loader"';
		}
		return '';
	}

	/**
	 * Add cookie keeper.
	 *
	 * @return void
	 */
	private function add_cookie_keeper() {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		if ( ! GTM_Server_Side_Helpers::is_enable_cookie_keeper() ) {
			if ( ! empty( $_COOKIE[ GTM_SERVER_SIDE_COOKIE_KEEPER_NAME ] ) ) {
				GTM_Server_Side_Helpers::delete_cookie( GTM_SERVER_SIDE_COOKIE_KEEPER_NAME );
			}
			return;
		}

		if ( GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent() ) {
			return;
		}

		GTM_Server_Side_Helpers::add_cookie_keeper_cookie();
	}
}
