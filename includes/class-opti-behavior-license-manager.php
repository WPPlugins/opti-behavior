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
	 */
	const API_URL = 'https://api.opti-behavior.com/';
	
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
		// Generate client keypair
		$keypair = $this->generate_client_keypair();

		if ( ! $keypair ) {
			$this->debug_manager->log( 'Failed to generate client keypair', 'error', 'license' );
			return false;
		}
		
		// Get domain name
		$domain = $this->get_domain();
		
		// Register with API
		$response = $this->call_api( 'register', array(
			'domain' => $domain,
			'client_public_key' => $keypair['public_key'],
		), 'POST' );

		if ( ! $response || ! isset( $response['success'] ) || ! $response['success'] ) {
			$this->debug_manager->log( 'Registration failed: ' . wp_json_encode( $response ), 'error', 'license' );
			return false;
		}
		
		// Store installation data
		update_option( self::OPTION_INSTALLATION_ID, $response['data']['installation_id'] );
		update_option( self::OPTION_CLIENT_PUBLIC_KEY, $keypair['public_key'] );
		update_option( self::OPTION_CLIENT_SECRET_KEY, $this->encrypt_secret_key( $keypair['secret_key'] ) );
		update_option( self::OPTION_REGISTERED, true );
		update_option( self::OPTION_REGISTRATION_DATE, current_time( 'mysql' ) );

		// Store master_secret for API authentication (encrypted)
		if ( isset( $response['data']['master_secret'] ) ) {
			$encrypted_master_secret = $this->encrypt_secret_key( $response['data']['master_secret'] );
			update_option( 'opti_behavior_master_secret', $response['data']['master_secret'] );
			$this->debug_manager->log( 'Master secret stored for API authentication', 'info', 'license' );
		}

		// Clear sensitive data from memory (only if native extension is available)
		if ( extension_loaded( 'sodium' ) ) {
			sodium_memzero( $keypair['secret_key'] );
		} else {
			unset( $keypair['secret_key'] );
		}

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
		$url = self::API_URL . $endpoint;
		$installation_id = $this->get_installation_id();
		$timestamp = time();

		// Prepare request data for signature
		if ( $method === 'POST' ) {
			$data_to_sign = wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
		} else {
			// Sort GET parameters for consistent signing
			ksort( $data );
			$data_to_sign = wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
		}

		// Generate HMAC signature (only if registered)
		$signature = '';
		if ( ! empty( $installation_id ) && $endpoint !== 'register' ) {
			$signature = $this->generate_api_signature( $data_to_sign, $timestamp );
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
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$this->debug_manager->log( 'API call failed: ' . $response->get_error_message(), 'error', 'license' );
			return false;
		}

		$body = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $body, true );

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
	 * Get quota information
	 */
	public function get_quota() {
		$installation_id = $this->get_installation_id();

		if ( empty( $installation_id ) ) {
			return false;
		}

		$response = $this->call_api( 'quota', array(
			'installation_id' => $installation_id,
		), 'GET' );

		if ( ! $response || ! isset( $response['success'] ) || ! $response['success'] ) {
			return false;
		}

		// Return just the current_month data
		if ( isset( $response['data']['current_month'] ) ) {
			return $response['data']['current_month'];
		}

		return false;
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
	 * @return bool True if user can record, false if quota exceeded
	 */
	public function can_record_session() {
		$quota = $this->get_quota();

		if ( ! $quota ) {
			// If we can't get quota info, allow recording (fail open)
			return true;
		}

		// Check if remaining quota is greater than 0
		if ( isset( $quota['remaining'] ) && $quota['remaining'] > 0 ) {
			return true;
		}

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

		$this->debug_manager->log( 'Quota incremented successfully. Session: ' . $session_id, 'info', 'license' );
		return true;
	}
}

