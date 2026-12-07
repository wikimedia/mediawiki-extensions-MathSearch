<?php

namespace MediaWiki\Extension\MathSearch\Tests\Rest;

use MediaWiki\Extension\MathSearch\Mcp\Tool;
use MediaWiki\Extension\MathSearch\Mcp\ToolResult;
use MediaWiki\Extension\MathSearch\Rest\Mcp;
use MediaWiki\Rest\RequestData;
use MediaWiki\Tests\Rest\Handler\HandlerTestTrait;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\MathSearch\Rest\Mcp
 * @covers \MediaWiki\Extension\MathSearch\Mcp\McpError
 * @covers \MediaWiki\Extension\MathSearch\Mcp\Protocol
 */
class McpTest extends MediaWikiUnitTestCase {

	use HandlerTestTrait;

	private function newHandler(): Mcp {
		$echo = new class implements Tool {
			public function getName(): string {
				return 'echo';
			}

			public function getDefinition(): array {
				return [ 'description' => 'Echo', 'inputSchema' => [ 'type' => 'object' ] ];
			}

			public function call( array $arguments ): array {
				return ToolResult::text( json_encode( $arguments ) );
			}
		};
		return new Mcp( [ $echo ], static fn () => [ 'name' => 'MathSearch', 'version' => '1.2.3 (abcdef0)' ] );
	}

	private function post( Mcp $handler, string $body ): array {
		$response = $this->executeHandler( $handler, new RequestData( [
			'method' => 'POST',
			'bodyContents' => $body,
			'headers' => [ 'Content-Type' => 'application/json' ],
		] ) );
		$this->assertSame( 200, $response->getStatusCode() );
		$this->assertSame( 'no-store', $response->getHeaderLine( 'Cache-Control' ) );
		return json_decode( (string)$response->getBody(), true );
	}

	private function call( Mcp $handler, string $method, array $params = [] ): array {
		return $this->post( $handler, json_encode(
			[ 'jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params ]
		) );
	}

	public static function provideProtocolVersions() {
		yield 'supported' => [ '2025-03-26', '2025-03-26' ];
		yield 'unknown' => [ '2024-11-05', '2025-11-25' ];
		yield 'modern' => [ '2026-07-28', '2025-11-25' ];
	}

	/** @dataProvider provideProtocolVersions */
	public function testInitializeNegotiatesTheVersion( string $requested, string $expected ) {
		$reply = $this->call( $this->newHandler(), 'initialize', [ 'protocolVersion' => $requested ] );
		$this->assertSame( 7, $reply['id'] );
		$this->assertSame( $expected, $reply['result']['protocolVersion'] );
		$this->assertSame( '1.2.3 (abcdef0)', $reply['result']['serverInfo']['version'] );
	}

	public function testListsTheTools() {
		$tools = $this->call( $this->newHandler(), 'tools/list' )['result']['tools'];
		$this->assertSame( [ [ 'name' => 'echo', 'description' => 'Echo', 'inputSchema' => [ 'type' => 'object' ] ] ],
			$tools );
	}

	public function testCallsTheTool() {
		$reply = $this->call( $this->newHandler(), 'tools/call', [ 'name' => 'echo', 'arguments' => [ 'a' => 1 ] ] );
		$this->assertSame( 'complete', $reply['result']['resultType'] );
		$this->assertSame( '{"a":1}', $reply['result']['content'][0]['text'] );
	}

	public function testUnknownToolIsInvalidParams() {
		$reply = $this->call( $this->newHandler(), 'tools/call', [ 'name' => 'rm', 'arguments' => [] ] );
		$this->assertSame( -32602, $reply['error']['code'] );
	}

	public function testUnknownMethod() {
		$this->assertSame( -32601, $this->call( $this->newHandler(), 'resources/list' )['error']['code'] );
	}

	public static function provideMalformedBodies() {
		yield 'not JSON' => [ '{', null, -32700 ];
		yield 'batch' => [ '[{"jsonrpc":"2.0","id":1,"method":"ping"}]', null, -32600 ];
		yield 'no jsonrpc' => [ '{"id":1,"method":"ping"}', null, -32600 ];
		yield 'scalar' => [ '1', null, -32600 ];
		yield 'method not a string' => [ '{"jsonrpc":"2.0","id":1,"method":1}', 1, -32600 ];
		yield 'params not an object' => [ '{"jsonrpc":"2.0","id":1,"method":"ping","params":1}', 1, -32602 ];
	}

	/** @dataProvider provideMalformedBodies */
	public function testMalformedBody( string $body, ?int $id, int $code ) {
		$reply = $this->post( $this->newHandler(), $body );
		$this->assertSame( $id, $reply['id'] );
		$this->assertSame( $code, $reply['error']['code'] );
	}

	public function testNotificationIsAccepted() {
		$response = $this->executeHandler( $this->newHandler(), new RequestData( [
			'method' => 'POST',
			'bodyContents' => '{"jsonrpc":"2.0","method":"notifications/initialized"}',
			'headers' => [ 'Content-Type' => 'application/json' ],
		] ) );
		$this->assertSame( 202, $response->getStatusCode() );
		$this->assertSame( '', (string)$response->getBody() );
	}

	/**
	 * @param Mcp $handler
	 * @param string $method
	 * @param array $params
	 * @param array $headers Replace or, with null, drop the headers a client sends.
	 * @return array{int,array} HTTP status and JSON-RPC message
	 */
	private function modern( Mcp $handler, string $method, array $params = [], array $headers = [] ): array {
		$params['_meta'] ??= [
			'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
			'io.modelcontextprotocol/clientCapabilities' => [],
		];
		$headers = array_filter( $headers + [
			'Content-Type' => 'application/json',
			'MCP-Protocol-Version' => '2026-07-28',
			'Mcp-Method' => $method,
			'Mcp-Name' => $params['name'] ?? null,
		], static fn ( $value ) => $value !== null );
		$response = $this->executeHandler( $handler, new RequestData( [
			'method' => 'POST',
			'bodyContents' => json_encode(
				[ 'jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params ]
			),
			'headers' => $headers,
		] ) );
		return [ $response->getStatusCode(), json_decode( (string)$response->getBody(), true ) ];
	}

	public function testDiscoverListsVersionsAndServerInfo() {
		[ $status, $reply ] = $this->modern( $this->newHandler(), 'server/discover' );
		$this->assertSame( 200, $status );
		$result = $reply['result'];
		$this->assertSame( 'complete', $result['resultType'] );
		$this->assertSame( [ '2026-07-28', '2025-11-25', '2025-06-18', '2025-03-26' ], $result['supportedVersions'] );
		$this->assertSame( '1.2.3 (abcdef0)', $result['_meta']['io.modelcontextprotocol/serverInfo']['version'] );
		$this->assertSame( 'public', $result['cacheScope'] );
		$this->assertGreaterThan( 0, $result['ttlMs'] );
	}

	public function testModernToolListHasCacheHints() {
		[ $status, $reply ] = $this->modern( $this->newHandler(), 'tools/list' );
		$this->assertSame( 200, $status );
		$this->assertSame( 'complete', $reply['result']['resultType'] );
		$this->assertSame( [ 'echo' ], array_column( $reply['result']['tools'], 'name' ) );
		$this->assertArrayHasKey( 'ttlMs', $reply['result'] );
	}

	public function testModernToolCall() {
		[ $status, $reply ] = $this->modern( $this->newHandler(), 'tools/call',
			[ 'name' => 'echo', 'arguments' => [ 'a' => 1 ] ] );
		$this->assertSame( 200, $status );
		$this->assertSame( 'complete', $reply['result']['resultType'] );
		$this->assertSame( '{"a":1}', $reply['result']['content'][0]['text'] );
	}

	public function testBase64ToolNameHeader() {
		[ $status ] = $this->modern( $this->newHandler(), 'tools/call',
			[ 'name' => 'echo', 'arguments' => [] ],
			[ 'Mcp-Name' => '=?base64?' . base64_encode( 'echo' ) . '?=' ] );
		$this->assertSame( 200, $status );
	}

	public function testUnsupportedVersionListsTheSupportedOnes() {
		[ $status, $reply ] = $this->modern( $this->newHandler(), 'tools/list', [ '_meta' => [
			'io.modelcontextprotocol/protocolVersion' => '2099-01-01',
			'io.modelcontextprotocol/clientCapabilities' => [],
		] ], [ 'MCP-Protocol-Version' => '2099-01-01' ] );
		$this->assertSame( 400, $status );
		$this->assertSame( -32022, $reply['error']['code'] );
		$this->assertSame( '2099-01-01', $reply['error']['data']['requested'] );
		$this->assertContains( '2026-07-28', $reply['error']['data']['supported'] );
	}

	public static function provideHeaderMismatches() {
		yield 'no version header' => [ 'tools/list', [ 'MCP-Protocol-Version' => null ] ];
		yield 'other version header' => [ 'tools/list', [ 'MCP-Protocol-Version' => '2025-11-25' ] ];
		yield 'no method header' => [ 'tools/list', [ 'Mcp-Method' => null ] ];
		yield 'other method header' => [ 'tools/list', [ 'Mcp-Method' => 'tools/call' ] ];
		yield 'no name header' => [ 'tools/call', [ 'Mcp-Name' => null ] ];
		yield 'other name header' => [ 'tools/call', [ 'Mcp-Name' => 'rm' ] ];
	}

	/** @dataProvider provideHeaderMismatches */
	public function testHeaderMismatch( string $method, array $headers ) {
		[ $status, $reply ] = $this->modern( $this->newHandler(), $method,
			[ 'name' => 'echo', 'arguments' => [] ], $headers );
		$this->assertSame( 400, $status );
		$this->assertSame( -32020, $reply['error']['code'] );
	}

	public function testMissingClientCapabilitiesIsInvalidParams() {
		[ $status, $reply ] = $this->modern( $this->newHandler(), 'tools/list',
			[ '_meta' => [ 'io.modelcontextprotocol/protocolVersion' => '2026-07-28' ] ] );
		$this->assertSame( 400, $status );
		$this->assertSame( -32602, $reply['error']['code'] );
	}

	public static function provideLegacyOnlyMethods() {
		yield [ 'initialize' ];
		yield [ 'ping' ];
	}

	/** @dataProvider provideLegacyOnlyMethods */
	public function testLegacyMethodsAreNotFoundForModernClients( string $method ) {
		[ $status, $reply ] = $this->modern( $this->newHandler(), $method );
		$this->assertSame( 404, $status );
		$this->assertSame( -32601, $reply['error']['code'] );
	}

	public function testDiscoverIsNotFoundForLegacyClients() {
		$this->assertSame( -32601, $this->call( $this->newHandler(), 'server/discover' )['error']['code'] );
	}
}
