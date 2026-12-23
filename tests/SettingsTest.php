<?php
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {
	private const GOOGLE = 'google-test-1234567890';
	private const CUSTOM = 'custom-test-0987654321';

	protected function setUp(): void {
		$GLOBALS['apiras_options'] = array();
	}

	private function assertStoredEncryptedOnly(): void {
		$raw = get_option( APIRAS_OPTION );
		$this->assertStringNotContainsString( self::GOOGLE, $raw );
		$this->assertStringNotContainsString( self::CUSTOM, $raw );

		$settings = APIRAS_Settings::get();
		$this->assertSame( self::GOOGLE, $settings['google_api_key'] );
		$this->assertSame( self::CUSTOM, $settings['custom_api_key'] );
	}

	public function test_save_stores_keys_encrypted_only(): void {
		APIRAS_Settings::save( array( 'google_api_key' => self::GOOGLE, 'custom_api_key' => self::CUSTOM ) );
		$this->assertStoredEncryptedOnly();

		// Saving other settings, or a full settings array, must keep the keys.
		APIRAS_Settings::save( array( 'tone' => 'formal', 'google_api_key' => '', 'custom_api_key' => '' ) );
		$this->assertStoredEncryptedOnly();
		APIRAS_Settings::save( APIRAS_Settings::get() );
		$this->assertStoredEncryptedOnly();
	}

	public function test_browser_facing_settings_only_expose_masked_keys(): void {
		$saved = APIRAS_Settings::save( array( 'google_api_key' => self::GOOGLE, 'custom_api_key' => self::CUSTOM ) );

		foreach ( array( APIRAS_Settings::get_for_admin(), APIRAS_Settings::response_safe( $saved ) ) as $settings ) {
			$json = wp_json_encode( $settings );
			$this->assertStringNotContainsString( self::GOOGLE, $json );
			$this->assertStringNotContainsString( self::CUSTOM, $json );
			$this->assertSame( '********7890', $settings['google_api_key_masked'] );
			$this->assertSame( '********4321', $settings['custom_api_key_masked'] );
		}
	}

	public function test_upgrade_removes_readable_keys_saved_by_older_versions(): void {
		// 1.0.5 and earlier: readable key stored next to the encrypted one.
		APIRAS_Settings::save( array( 'google_api_key' => self::GOOGLE, 'custom_api_key' => self::CUSTOM ) );
		$old = json_decode( get_option( APIRAS_OPTION ), true );
		$old['google_api_key'] = self::GOOGLE;
		$old['custom_api_key'] = self::CUSTOM;
		update_option( APIRAS_OPTION, wp_json_encode( $old ) );
		APIRAS_Settings::ensure_defaults();
		$this->assertStoredEncryptedOnly();

		// Readable key with no encrypted copy: encrypt it rather than lose it.
		update_option( APIRAS_OPTION, wp_json_encode( array( 'google_api_key' => self::GOOGLE, 'custom_api_key' => self::CUSTOM ) ) );
		APIRAS_Settings::ensure_defaults();
		$this->assertStoredEncryptedOnly();
	}

	public function test_invalid_choices_fall_back_to_defaults(): void {
		$settings = APIRAS_Settings::sanitize( array( 'tone' => 'bad', 'setup_step' => 'bad' ) );
		$this->assertSame( 'friendly', $settings['tone'] );
		$this->assertSame( 'ai-config', $settings['setup_step'] );
	}
}
