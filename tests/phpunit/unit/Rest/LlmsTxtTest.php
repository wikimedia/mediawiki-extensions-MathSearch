<?php

namespace MediaWiki\Extension\MathSearch\Tests\Rest;

use MediaWiki\Config\HashConfig;
use MediaWiki\Content\WikitextContent;
use MediaWiki\Extension\MathSearch\Rest\LlmsTxt;
use MediaWiki\Rest\RequestData;
use MediaWiki\Revision\RevisionLookup;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Tests\Rest\Handler\HandlerTestTrait;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\MathSearch\Rest\LlmsTxt
 */
class LlmsTxtTest extends MediaWikiUnitTestCase {

	use HandlerTestTrait;

	private function get( ?string $notes ): string {
		$revision = null;
		if ( $notes !== null ) {
			$revision = $this->createMock( RevisionRecord::class );
			$revision->method( 'getContent' )->willReturn( new WikitextContent( $notes ) );
		}
		$lookup = $this->createMock( RevisionLookup::class );
		$lookup->method( 'getRevisionByTitle' )->willReturn( $revision );
		$config = new HashConfig( [
			'CanonicalServer' => 'https://wiki.test',
			'RestPath' => '/w/rest.php',
			'ScriptPath' => '/w',
			'Sitename' => 'Test Wiki',
		] );
		$response = $this->executeHandler( new LlmsTxt( $config, $lookup ), new RequestData() );
		$this->assertSame( 200, $response->getStatusCode() );
		$this->assertSame( 'text/plain; charset=utf-8', $response->getHeaderLine( 'Content-Type' ) );
		return (string)$response->getBody();
	}

	public function testLinksTheEntryPoints() {
		$body = $this->get( null );
		$this->assertStringStartsWith( "# Test Wiki\n\n> ", $body );
		$this->assertStringContainsString( '[MCP](https://wiki.test/w/rest.php/math/v0/mcp)', $body );
		$this->assertStringContainsString( '(https://wiki.test/w/api.php)', $body );
		$this->assertStringContainsString( '(https://wiki.test/w/rest.php/specs/v0/discovery)', $body );
		$this->assertStringNotContainsString( '## Notes', $body );
	}

	public function testAppendsTheNotesFromTheWiki() {
		$this->assertStringEndsWith( "\n## Notes\n\nBe nice.\n", $this->get( "Be nice.\n" ) );
	}
}
