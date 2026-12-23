<?php
use PHPUnit\Framework\TestCase;

final class CacheTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['apiras_options'] = array();
	}

	public function test_hash_normalizes_similar_questions(): void {
		$this->assertSame( APIRAS_Cache::hash( "What's your price?" ), APIRAS_Cache::hash( 'pricing' ) );
	}

	public function test_bump_version_changes_hash(): void {
		$before = APIRAS_Cache::hash( 'contact' );
		APIRAS_Cache::bump_version();
		$after = APIRAS_Cache::hash( 'contact' );
		$this->assertNotSame( $before, $after );
	}
}
