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
		if (
			! GTM_Server_Side_Helpers::is_enable_placement_code() &&
			! GTM_Server_Side_Helpers::is_enable_placement_gtm_consent()
		) {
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
	 * Print the script that sets and deletes `_sbp` by the visitor's
	 * marketing consent.
	 *
	 * It has a script element of its own, so an error in it cannot stop GTM.
	 * The consent gate waits for `_sbp` with whenSettled() of
	 * `window.gtmServerSideConsentReader`.
	 *
	 * @return void
	 */
	private function print_consent_reader() {
		$reader = file_get_contents( GTM_SERVER_SIDE_PATH . 'assets/js/consent-reader.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$config = array(
			'endpoint'      => GTM_Server_Side_Cookie_Keeper_Endpoint::url(),
			'cookieDomains' => GTM_Server_Side_Helpers::cookie_domain_and_parents(),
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
	 * Print GTM Consent Loader Code.
	 *
	 * Releases the `#custom-loader` element printed after it once the latest
	 * consent state grants `ad_storage` or `analytics_storage`, the way Google
	 * merges `consent default|update` commands: per key, the last value wins.
	 * A consent tool that restores a stored grant in `wp_head` before this
	 * script (CookieYes) is found by the start-up scan, while the element
	 * isn't parsed yet, so the release then waits for DOMContentLoaded.
	 *
	 * With "Wait for marketing consent" in effect, an `ad_storage` grant also
	 * waits for `_sbp`; see cookie_wait_js().
	 *
	 * @return void
	 */
	private function print_gtm_consent_loader() {
		$waits = GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent();

		echo '<script>!function(){"use strict";var t={window:window,gtmVariable:"dataLayer",onConsentGranted:function(){var t,e,n;t="custom-loader",(t=document.getElementById(t))&&"text/plain"===t.type&&(t.type="text/javascript",n=t.cloneNode(!0),null!=(e=t.parentNode))&&e.replaceChild(n,t)}},e=t.window,n=t.gtmVariable,a=t.onConsentGranted,o=e[n]=e[n]||[],s={},r=!1,d=!1,u=o.push;function c(t){var e=t&&"consent"===t[0]&&("default"===t[1]||"update"===t[1])&&t[2];e&&"object"==typeof e&&(e.ad_storage&&(s.ad_storage=e.ad_storage),e.analytics_storage&&(s.analytics_storage=e.analytics_storage))}function i(){r||' . ( $waits ? 'waitsForCookie()||' : '' ) . '"granted"!==s.ad_storage&&"granted"!==s.analytics_storage||(document.getElementById("custom-loader")?(r=!0,a()):"loading"!==document.readyState||d||(d=!0,document.addEventListener("DOMContentLoaded",i)))}' . ( $waits ? $this->cookie_wait_js() : '' ) . 'for(var l=0;l<o.length;l++)c(o[l]);o.push=function(){for(var t=u.apply(o,arguments),e=0;e<arguments.length;e++)c(arguments[e]);return i(),t},i()}();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The part of the consent gate that holds GTM back until `_sbp` is there.
	 *
	 * In the gate `s` is the consent state by key, and `i` releases GTM if the
	 * state allows it. GTM waits from an `ad_storage` grant until the consent
	 * reader's request for `_sbp` is over, whatever its result, 1.5 seconds at
	 * most. A denial ends the wait, and a grant after it starts a new one. If
	 * `_sbp` exists, or the reader is missing or throws, finish() runs inside
	 * waitsForCookie(), so what that call then returns no longer matters.
	 *
	 * @return string
	 */
	private function cookie_wait_js() {
		return '
			var wait;
			function waitsForCookie() {
				if (s.ad_storage !== "granted") {
					wait = null;
					return false;
				}
				if (wait) return !wait.over;

				var current = wait = { over: false };
				function finish() {
					current.over = true;
					i();
				}
				setTimeout(finish, 1500);
				try {
					window.gtmServerSideConsentReader.whenSettled(finish);
				} catch (error) {
					finish();
				}
				return true;
			}
		';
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
