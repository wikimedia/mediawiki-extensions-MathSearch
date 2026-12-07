<?php

namespace MediaWiki\Extension\MathSearch\Rest;

use Closure;
use MediaWiki\Extension\MathSearch\Mcp\McpError;
use MediaWiki\Extension\MathSearch\Mcp\Protocol;
use MediaWiki\Extension\MathSearch\Mcp\ServerInfo;
use MediaWiki\Extension\MathSearch\Mcp\Tool;
use MediaWiki\Extension\MathSearch\Mcp\WikiSearchTool;
use MediaWiki\ObjectCache\ObjectCacheFactory;
use MediaWiki\Rest\RequestInterface;
use MediaWiki\Rest\Response;
use MediaWiki\Rest\SimpleHandler;
use MediaWiki\Search\SearchEngineFactory;
use stdClass;

/**
 * POST /math/v0/mcp
 *
 * A stateless Model Context Protocol server over Streamable HTTP that always answers with JSON.
 */
class Mcp extends SimpleHandler {

	/** @var Tool[] by name */
	private array $tools = [];

	/**
	 * @param Tool[] $tools
	 * @param Closure(): array $serverInfo Called only on initialize and server/discover.
	 */
	public function __construct(
		array $tools,
		private readonly Closure $serverInfo,
	) {
		foreach ( $tools as $tool ) {
			$this->tools[$tool->getName()] = $tool;
		}
	}

	public static function factory(
		SearchEngineFactory $searchEngineFactory,
		ObjectCacheFactory $objectCacheFactory
	): self {
		return new self(
			[ new WikiSearchTool( $searchEngineFactory ) ],
			static fn () => ServerInfo::get( $objectCacheFactory->getInstance( CACHE_ANYTHING ) )
		);
	}

	/**
	 * Malformed JSON has to become a JSON-RPC parse error, not the REST framework's HTTP 400.
	 * @inheritDoc
	 */
	public function parseBodyData( RequestInterface $request ): ?array {
		return null;
	}

	public function run(): Response {
		$message = json_decode( (string)$this->getRequest()->getBody(), true );
		if ( $message === null && json_last_error() !== JSON_ERROR_NONE ) {
			return $this->error( null, new McpError( McpError::PARSE_ERROR, 'Parse error' ) );
		}
		if ( !is_array( $message ) || array_is_list( $message ) || ( $message['jsonrpc'] ?? null ) !== '2.0' ) {
			return $this->error( null, new McpError( McpError::INVALID_REQUEST, 'Invalid Request' ) );
		}
		if ( !array_key_exists( 'id', $message ) || !isset( $message['method'] ) ) {
			// Notifications and responses get no answer.
			$response = $this->getResponseFactory()->create();
			$response->setStatus( 202 );
			return $response;
		}
		$id = $message['id'];
		try {
			return $this->result( $id, $this->dispatch( $message['method'], $message['params'] ?? [] ) );
		} catch ( McpError $e ) {
			return $this->error( $id, $e );
		}
	}

	/**
	 * @return array The result without resultType
	 * @throws McpError
	 */
	private function dispatch( mixed $method, mixed $params ): array {
		if ( !is_string( $method ) ) {
			throw new McpError( McpError::INVALID_REQUEST, 'Invalid Request' );
		}
		if ( !is_array( $params ) ) {
			throw new McpError( McpError::INVALID_PARAMS, 'Invalid params' );
		}
		$modern = Protocol::isModern( $params );
		if ( $modern ) {
			Protocol::checkModernRequest( $this->getRequest(), $method, $params );
		}
		if ( !in_array( $method, $modern ? Protocol::MODERN_METHODS : Protocol::LEGACY_METHODS, true ) ) {
			throw new McpError( McpError::METHOD_NOT_FOUND, 'Method not found', $modern ? 404 : 200 );
		}
		return match ( $method ) {
			'initialize' => [
				'protocolVersion' => Protocol::negotiateLegacy( $params['protocolVersion'] ?? null ),
				'capabilities' => [ 'tools' => new stdClass() ],
				'serverInfo' => ( $this->serverInfo )(),
			],
			'ping' => [],
			'server/discover' => [
				'supportedVersions' => Protocol::supportedVersions(),
				'capabilities' => [ 'tools' => new stdClass() ],
				'_meta' => [ Protocol::META_SERVER_INFO => ( $this->serverInfo )() ],
			] + Protocol::CACHE_HINTS,
			'tools/list' => [ 'tools' => array_map(
				static fn ( Tool $tool ) => [ 'name' => $tool->getName() ] + $tool->getDefinition(),
				array_values( $this->tools )
			) ] + Protocol::CACHE_HINTS,
			'tools/call' => $this->callTool( $params ),
		};
	}

	/** @throws McpError */
	private function callTool( array $params ): array {
		$name = $params['name'] ?? null;
		$tool = is_string( $name ) ? $this->tools[$name] ?? null : null;
		if ( !$tool ) {
			throw new McpError( McpError::INVALID_PARAMS, 'Unknown tool' );
		}
		$arguments = $params['arguments'] ?? [];
		return $tool->call( is_array( $arguments ) ? $arguments : [] );
	}

	/** Legacy clients ignore resultType, which 2026-07-28 requires. */
	private function result( mixed $id, array $result ): Response {
		$result = [ 'resultType' => 'complete' ] + $result;
		return $this->reply( [ 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result ] );
	}

	private function error( mixed $id, McpError $e ): Response {
		$error = [ 'code' => $e->getCode(), 'message' => $e->getMessage() ];
		if ( $e->data !== null ) {
			$error['data'] = $e->data;
		}
		return $this->reply( [ 'jsonrpc' => '2.0', 'id' => $id, 'error' => $error ], $e->status );
	}

	private function reply( array $body, int $status = 200 ): Response {
		$response = $this->getResponseFactory()->createJson( $body );
		$response->setStatus( $status );
		$response->setHeader( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** @inheritDoc */
	public function needsWriteAccess() {
		return false;
	}
}
