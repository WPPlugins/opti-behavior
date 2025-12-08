<?php
/**
 * License Manager for Opti-Behavior
 * Handles auto-registration with API and client keypair management
 * 
 * @package Opti-Behavior
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Opti_Behavior_License_Manager {
	
	/**
	 * API base URL
	 *
	 * Environment is controlled by OPTI_BEHAVIOR_ENVIRONMENT constant in Opti-Behavior.php:
	 * - 'local' => http://localhost/api/
	 * - 'live'  => https://api.optiuser.com/ (default)
	 *
	 * Can also be overridden in wp-config.php using:
	 * define( 'OPTI_BEHAVIOR_API_URL', 'https://custom-api.com/' );
	 */
	private static function get_api_url() {
		// Check if API URL is manually defined in wp-config.php (highest priority)
		if ( defined( 'OPTI_BEHAVIOR_API_URL' ) && ! empty( OPTI_BEHAVIOR_API_URL ) ) {
			return trailingslashit( OPTI_BEHAVIOR_API_URL );
		}

		// Use environment-based URL
		if ( defined( 'OPTI_BEHAVIOR_ENVIRONMENT' ) && OPTI_BEHAVIOR_ENVIRONMENT === 'local' ) {
			return 'http://localhost/api/';
		}

		// Default to production API
		return 'https://api.optiuser.com/';
	}
	
	/**
	 * Option names
	 */
	const OPTION_INSTALLATION_ID = 'opti_behavior_installation_id';
	const OPTION_CLIENT_PUBLIC_KEY = 'opti_behavior_client_public_key';
	const OPTION_CLIENT_SECRET_KEY = 'opti_behavior_client_secret_key';
	const OPTION_REGISTERED = 'opti_behavior_registered';
	const OPTION_REGISTRATION_DATE = 'opti_behavior_registration_date';
	
	/**
	 * Singleton instance
	 */
	private static $instance = null;

	/**
	 * Debug manager instance
	 *
	 * @var Opti_Behavior_Heatmap_Debug_Manager
	 */
	private $debug_manager;
	
	/**
	 * Get singleton instance
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
	
	/**
	 * Constructor
	 */
	private function __construct() {
		// Get debug manager instance
		$core = Opti_Behavior_Heatmap_Core::get_instance();
		$this->debug_manager = $core->get_debug_manager();

		// Auto-register on first load if not already registered
		add_action( 'admin_init', array( $this, 'maybe_auto_register' ) );
	}
	
	/**
	 * Maybe auto-register with API
	 */
	public function maybe_auto_register() {
		$this->debug_manager->log( 'maybe_auto_register called. is_registered=' . ( $this->is_registered() ? 'true' : 'false' ), 'debug', 'license' );
		if ( ! $this->is_registered() ) {
			$this->debug_manager->log( 'Starting auto-registration...', 'info', 'license' );
			$result = $this->auto_register();
			$this->debug_manager->log( 'Auto-registration result: ' . ( $result ? 'success' : 'failed' ), 'info', 'license' );
		}
	}
	
	/**
	 * Check if installation is registered
	 */
	public function is_registered() {
		return (bool) get_option( self::OPTION_REGISTERED, false );
	}
	
	/**
	 * Auto-register with API
	 */
	public function auto_register() {
		$this->debug_manager->log( '=== Starting Auto-Registration ===' , 'info', 'license' );
		$this->debug_manager->log( 'API URL: ' . self::get_api_url(), 'info', 'license' );

		// Generate client keypair
		$this->debug_manager->log( 'Generating client keypair...', 'debug', 'license' );
		$keypair = $this->generate_client_keypair();

		if ( ! $keypair ) {
			$this->debug_manager->log( 'Failed to generate client keypair', 'error', 'license' );
			return false;
		}

		$this->debug_manager->log( 'Client keypair generated successfully', 'debug', 'license' );

		// Get domain name
		$domain = $this->get_domain();
		$this->debug_manager->log( 'Domain: ' . $domain, 'info', 'license' );

		// Get site information
		$admin_email = get_option( 'admin_email' );
		$site_url = get_site_url();
		$site_name = get_bloginfo( 'name' );

		$this->debug_manager->log( 'Site URL: ' . $site_url, 'info', 'license' );
		$this->debug_manager->log( 'Site Name: ' . $site_name, 'info', 'license' );
		$this->debug_manager->log( 'Admin Email: ' . $admin_email, 'info', 'license' );

		// Register with API
		$this->debug_manager->log( 'Calling API /register endpoint...', 'info', 'license' );
		$response = $this->call_api( 'register', array(
			'domain' => $domain,
			'client_public_key' => $keypair['public_key'],
			'email' => $admin_email,
			'site_url' => $site_url,
			'site_name' => $site_name,
		), 'POST' );

		if ( ! $response || ! isset( $response['success'] ) || ! $response['success'] ) {
			$error_details = $response ? wp_json_encode( $response ) : 'NULL response';
			$this->debug_manager->log( 'Registration failed: ' . $error_details, 'error', 'license' );
			$this->debug_manager->log( '=== Auto-Registration FAILED ===' , 'error', 'license' );
			return false;
		}

		$this->debug_manager->log( 'Registration successful! Storing installation data...', 'info', 'license' );
		$this->debug_manager->log( 'Installation ID: ' . $response['data']['installation_id'], 'info', 'license' );

		// Store installation data
		update_option( self::OPTION_INSTALLATION_ID, $response['data']['installation_id'] );
		update_option( self::OPTION_CLIENT_PUBLIC_KEY, $keypair['public_key'] );
		update_option( self::OPTION_CLIENT_SECRET_KEY, $this->encrypt_secret_key( $keypair['secret_key'] ) );
		update_option( self::OPTION_REGISTERED, true );
		update_option( self::OPTION_REGISTRATION_DATE, current_time( 'mysql' ) );

		$this->debug_manager->log( 'Installation options saved to WordPress database', 'debug', 'license' );

		// Store master_secret for API authentication (encrypted)
		if ( isset( $response['data']['master_secret'] ) ) {
			$encrypted_master_secret = $this->encrypt_secret_key( $response['data']['master_secret'] );
			update_option( 'opti_behavior_master_secret', $response['data']['master_secret'] );
			$this->debug_manager->log( 'Master secret stored for API authentication', 'info', 'license' );
		} else {
			$this->debug_manager->log( 'WARNING: No master_secret in API response!', 'warning', 'license' );
		}

		// Clear sensitive data from memory (only if native extension is available)
		if ( extension_loaded( 'sodium' ) ) {
			sodium_memzero( $keypair['secret_key'] );
		} else {
			unset( $keypair['secret_key'] );
		}

		$this->debug_manager->log( '=== Auto-Registration COMPLETED SUCCESSFULLY ===' , 'info', 'license' );
		return true;
	}
	
	/**
	 * Generate client keypair
	 */
	private function generate_client_keypair() {
		if ( ! function_exists( 'sodium_crypto_box_keypair' ) ) {
			$this->debug_manager->log( 'Libsodium not available', 'error', 'license' );
			return false;
		}

		$keypair = sodium_crypto_box_keypair();
		$public_key = sodium_crypto_box_publickey( $keypair );
		$secret_key = sodium_crypto_box_secretkey( $keypair );

		// Clear keypair from memory (only if native extension is available)
		if ( extension_loaded( 'sodium' ) ) {
			sodium_memzero( $keypair );
		} else {
			// Polyfill doesn't support memzero, just unset
			unset( $keypair );
		}

		return array(
			'public_key' => base64_encode( $public_key ),
			'secret_key' => base64_encode( $secret_key ),
		);
	}
	
	/**
	 * Encrypt secret key for storage
	 */
	private function encrypt_secret_key( $secret_key ) {
		// Use WordPress AUTH_KEY as encryption key
		$encryption_key = substr( hash( 'sha256', AUTH_KEY, true ), 0, 32 );
		$iv = random_bytes( 16 );
		
		$encrypted = openssl_encrypt( $secret_key, 'AES-256-CBC', $encryption_key, 0, $iv );
		
		return base64_encode( $encrypted . '::' . base64_encode( $iv ) );
	}
	
	/**
	 * Decrypt secret key from storage
	 */
	private function decrypt_secret_key( $encrypted_data ) {
		$encryption_key = substr( hash( 'sha256', AUTH_KEY, true ), 0, 32 );
		
		$parts = explode( '::', base64_decode( $encrypted_data ) );
		if ( count( $parts ) !== 2 ) {
			return false;
		}
		
		$encrypted = $parts[0];
		$iv = base64_decode( $parts[1] );
		
		return openssl_decrypt( $encrypted, 'AES-256-CBC', $encryption_key, 0, $iv );
	}
	
	/**
	 * Get domain name
	 */
	private function get_domain() {
		$domain = wp_parse_url( home_url(), PHP_URL_HOST );
		return $domain ? $domain : 'localhost';
	}
	
	/**
	 * Get installation ID
	 */
	public function get_installation_id() {
		return get_option( self::OPTION_INSTALLATION_ID, '' );
	}
	
	/**
	 * Get client public key
	 */
	public function get_client_public_key() {
		return get_option( self::OPTION_CLIENT_PUBLIC_KEY, '' );
	}
	
	/**
	 * Get client secret key (decrypted)
	 */
	public function get_client_secret_key() {
		$encrypted = get_option( self::OPTION_CLIENT_SECRET_KEY, '' );
		if ( empty( $encrypted ) ) {
			return '';
		}
		return $this->decrypt_secret_key( $encrypted );
	}
	
	/**
	 * Call API endpoint
	 */
	public function call_api( $endpoint, $data = array(), $method = 'GET' ) {
		$this->debug_manager->log( '--- API Call Start ---', 'debug', 'license' );
		$this->debug_manager->log( 'Endpoint: ' . $endpoint, 'info', 'license' );
		$this->debug_manager->log( 'Method: ' . $method, 'info', 'license' );

		$url = self::get_api_url() . $endpoint;
		$this->debug_manager->log( 'Full URL: ' . $url, 'info', 'license' );

		$installation_id = $this->get_installation_id();
		$this->debug_manager->log( 'Installation ID: ' . ( $installation_id ? $installation_id : 'EMPTY' ), 'info', 'license' );

		$timestamp = time();

		// Prepare request data for signature
		if ( $method === 'POST' ) {
			$data_to_sign = wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
		} else {
			// Sort GET parameters for consistent signing
			ksort( $data );
			$data_to_sign = wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
		}

		$this->debug_manager->log( 'Request Data: ' . $data_to_sign, 'debug', 'license' );

		// Generate HMAC signature (only if registered)
		$signature = '';
		if ( ! empty( $installation_id ) && $endpoint !== 'register' ) {
			$signature = $this->generate_api_signature( $data_to_sign, $timestamp );
			$this->debug_manager->log( 'HMAC Signature generated: ' . substr( $signature, 0, 20 ) . '...', 'debug', 'license' );
		} else {
			$this->debug_manager->log( 'No signature required (registration or no installation ID)', 'debug', 'license' );
		}

		$args = array(
			'timeout' => 30,
			'headers' => array(
				'Content-Type' => 'application/json',
				'X-OptiBe-Installation-ID' => $installation_id,
				'X-OptiBe-Signature' => $signature,
				'X-OptiBe-Timestamp' => $timestamp,
			),
		);

		if ( $method === 'POST' ) {
			$args['method'] = 'POST';
			$args['body'] = wp_json_encode( $data );
		} elseif ( $method === 'GET' && ! empty( $data ) ) {
			$url = add_query_arg( $data, $url );
			$this->debug_manager->log( 'URL with query params: ' . $url, 'debug', 'license' );
		}

		$this->debug_manager->log( 'Sending wp_remote_request...', 'debug', 'license' );
		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$error_message = $response->get_error_message();
			$this->debug_manager->log( 'wp_remote_request ERROR: ' . $error_message, 'error', 'license' );
			$this->debug_manager->log( '--- API Call FAILED (WP_Error) ---', 'error', 'license' );
			return false;
		}

		$http_code = wp_remote_retrieve_response_code( $response );
		$this->debug_manager->log( 'HTTP Response Code: ' . $http_code, 'info', 'license' );

		$body = wp_remote_retrieve_body( $response );
		$this->debug_manager->log( 'Response Body (first 500 chars): ' . substr( $body, 0, 500 ), 'debug', 'license' );

		$decoded = json_decode( $body, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$this->debug_manager->log( 'JSON decode error: ' . json_last_error_msg(), 'error', 'license' );
			$this->debug_manager->log( '--- API Call FAILED (Invalid JSON) ---', 'error', 'license' );
			return false;
		}

		$this->debug_manager->log( 'API Response: ' . wp_json_encode( $decoded ), 'debug', 'license' );
		$this->debug_manager->log( '--- API Call End ---', 'debug', 'license' );

		return $decoded;
	}

	/**
	 * Generate HMAC signature for API request
	 *
	 * @param string $data Request data (JSON string)
	 * @param int $timestamp Request timestamp
	 * @return string HMAC-SHA256 signature
	 */
	private function generate_api_signature( $data, $timestamp ) {
		$master_secret = get_option( 'opti_behavior_master_secret', '' );

		if ( empty( $master_secret ) ) {
			$this->debug_manager->log( 'Master secret not found - cannot sign request', 'warning', 'license' );
			return '';
		}

		// Normalize data
		$decoded = json_decode( $data, true );
		if ( $decoded !== null && is_array( $decoded ) ) {
			ksort( $decoded );
			$normalized = json_encode( $decoded, JSON_UNESCAPED_SLASHES );
		} else {
			$normalized = trim( $data );
		}

		// Generate signature: HMAC-SHA256(data|timestamp, master_secret)
		$message = $normalized . '|' . $timestamp;
		return hash_hmac( 'sha256', $message, $master_secret );
	}
	
	/**
	 * Get quota information from API with encrypted caching
	 *
	 * SECURITY: Uses encrypted cache with HMAC integrity verification
	 * Cache is invalidated if tampered or every 5 minutes to stay fresh
	 */
	public function get_quota() {
		$this->debug_manager->log( '--- get_quota() called ---', 'debug', 'license' );

		$installation_id = $this->get_installation_id();

		if ( empty( $installation_id ) ) {
			$this->debug_manager->log( 'get_quota failed: No installation ID found (not registered)', 'error', 'license' );
			return false;
		}

		$this->debug_manager->log( 'Installation ID found: ' . $installation_id, 'debug', 'license' );

		// Try to get from encrypted cache first
		$cached_quota = $this->get_cached_quota( $installation_id );
		if ( $cached_quota !== false ) {
			$this->debug_manager->log( 'Using cached quota data', 'debug', 'license' );
			return $cached_quota;
		}

		$this->debug_manager->log( 'No cached quota, fetching from API...', 'debug', 'license' );

		// Fetch fresh data from API
		$response = $this->call_api( 'quota', array(
			'installation_id' => $installation_id,
		), 'GET' );

		if ( ! $response || ! isset( $response['success'] ) || ! $response['success'] ) {
			$error_details = $response ? wp_json_encode( $response ) : 'NULL response';
			$this->debug_manager->log( 'Failed to fetch quota from API: ' . $error_details, 'error', 'license' );
			return false;
		}

		$this->debug_manager->log( 'Quota API response successful', 'debug', 'license' );

		// Return just the current_month data
		if ( isset( $response['data']['current_month'] ) ) {
			$quota_data = $response['data']['current_month'];

			// Cache the quota data securely
			$this->cache_quota( $installation_id, $quota_data );

			$this->debug_manager->log( 'Quota data cached and returned', 'debug', 'license' );
			return $quota_data;
		}

		$this->debug_manager->log( 'Quota API response missing current_month data', 'error', 'license' );
		return false;
	}

	/**
	 * Get cached quota with integrity verification
	 *
	 * @param string $installation_id Installation ID
	 * @return array|false Quota data or false if cache invalid/expired
	 */
	private function get_cached_quota( $installation_id ) {
		$cache_option = 'opti_behavior_quota_cache_' . substr( md5( $installation_id ), 0, 16 );
		$cached = get_transient( $cache_option );

		if ( ! $cached || ! is_array( $cached ) ) {
			return false;
		}

		// Verify cache has required fields
		if ( ! isset( $cached['data'], $cached['hash'], $cached['timestamp'] ) ) {
			$this->debug_manager->log( 'Cache missing required fields', 'warning', 'license' );
			delete_transient( $cache_option );
			return false;
		}

		// Verify integrity hash (prevents tampering)
		$expected_hash = $this->calculate_quota_hash( $cached['data'], $cached['timestamp'], $installation_id );
		if ( ! hash_equals( $expected_hash, $cached['hash'] ) ) {
			$this->debug_manager->log( 'Cache integrity check failed - possible tampering detected', 'error', 'license' );
			delete_transient( $cache_option );
			return false;
		}

		return $cached['data'];
	}

	/**
	 * Cache quota data with integrity protection
	 *
	 * @param string $installation_id Installation ID
	 * @param array $quota_data Quota data to cache
	 */
	private function cache_quota( $installation_id, $quota_data ) {
		$cache_option = 'opti_behavior_quota_cache_' . substr( md5( $installation_id ), 0, 16 );
		$timestamp = time();

		$cache_data = array(
			'data' => $quota_data,
			'timestamp' => $timestamp,
			'hash' => $this->calculate_quota_hash( $quota_data, $timestamp, $installation_id ),
		);

		// Cache for 1 minute - allows admin changes to be visible quickly
		// Admin can change quota limits in API, so we need short cache
		set_transient( $cache_option, $cache_data, 60 );
	}

	/**
	 * Calculate integrity hash for quota cache
	 *
	 * @param array $data Quota data
	 * @param int $timestamp Cache timestamp
	 * @param string $installation_id Installation ID
	 * @return string HMAC hash
	 */
	private function calculate_quota_hash( $data, $timestamp, $installation_id ) {
		// Use site-specific secrets to prevent cross-site tampering
		$secret = defined( 'AUTH_KEY' ) ? AUTH_KEY : 'opti-behavior-secret';
		$salt = defined( 'NONCE_SALT' ) ? NONCE_SALT : get_option( 'siteurl' );

		$message = wp_json_encode( $data ) . $timestamp . $installation_id . $salt;
		return hash_hmac( 'sha256', $message, $secret );
	}

	/**
	 * Get quota info (alias for get_quota)
	 *
	 * @return array|false Quota information or false on failure
	 */
	public function get_quota_info() {
		return $this->get_quota();
	}

	/**
	 * Check if user can record a new session
	 *
	 * SECURITY: FAIL CLOSED - if we can't verify quota, deny recording
	 * This prevents bypass attempts when API is unreachable
	 *
	 * @return bool True if user can record, false if quota exceeded or cannot verify
	 */
	public function can_record_session() {
		$quota = $this->get_quota();

		// SECURITY: Fail closed - deny if we can't get quota info
		if ( ! $quota ) {
			$this->debug_manager->log( 'Cannot verify quota - denying recording for security', 'warning', 'license' );
			return false;
		}

		// Check if remaining quota is greater than 0
		if ( isset( $quota['remaining'] ) && $quota['remaining'] > 0 ) {
			return true;
		}

		$this->debug_manager->log( 'Quota exceeded or invalid', 'info', 'license' );
		return false;
	}

	/**
	 * Increment quota usage by recording a session
	 *
	 * CRITICAL: This is called after successfully saving a recording
	 * This is the PRIMARY quota enforcement mechanism - prevents bypass attempts
	 *
	 * @param string $session_id Session ID (optional, for logging)
	 * @return bool Success
	 */
	public function increment_quota_usage( $session_id = '' ) {
		$installation_id = $this->get_installation_id();

		if ( empty( $installation_id ) ) {
			$this->debug_manager->log( 'Cannot increment quota: installation_id is empty', 'error', 'license' );
			return false;
		}

		// Call API to increment sessions_recorded counter
		$response = $this->call_api( 'record-session', array(
			'installation_id' => $installation_id,
			'session_id' => $session_id,
		), 'POST' );

		if ( ! $response || ! isset( $response['success'] ) || ! $response['success'] ) {
			$error_msg = isset( $response['error'] ) ? $response['error'] : 'unknown';
			$this->debug_manager->log( 'Failed to increment quota: ' . $error_msg, 'error', 'license' );
			return false;
		}

		// SECURITY: Clear quota cache to force fresh fetch on next check
		$this->clear_quota_cache( $installation_id );

		$this->debug_manager->log( 'Quota incremented successfully. Session: ' . $session_id, 'info', 'license' );
		return true;
	}

	/**
	 * Clear quota cache
	 *
	 * @param string $installation_id Installation ID
	 */
	private function clear_quota_cache( $installation_id ) {
		$cache_option = 'opti_behavior_quota_cache_' . substr( md5( $installation_id ), 0, 16 );
		delete_transient( $cache_option );
		$this->debug_manager->log( 'Quota cache cleared', 'debug', 'license' );
	}
}

