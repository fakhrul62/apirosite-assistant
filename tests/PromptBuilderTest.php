<?php
use PHPUnit\Framework\TestCase;

final class PromptBuilderTest extends TestCase {
	public function test_override_placeholder_inserts_knowledge(): void {
		$settings = APIRAS_Settings::defaults();
		$settings['system_prompt_override'] = 'Rules. {{knowledge}}';
		$this->assertSame( 'Rules. Site facts', APIRAS_Prompt_Builder::build( $settings, 'Site facts' ) );
	}

	public function test_override_without_placeholder_replaces_generated_prompt(): void {
		$settings = APIRAS_Settings::defaults();
		$settings['system_prompt_override'] = 'Custom only';
		$this->assertSame( 'Custom only', APIRAS_Prompt_Builder::build( $settings, 'Site facts' ) );
	}
}
