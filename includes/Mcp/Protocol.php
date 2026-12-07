<?php

namespace MediaWiki\Extension\MathSearch\Mcp;

use MediaWiki\Rest\RequestInterface;

/**
 * Requests with the per-request _meta of 2026-07-28 are modern,
 * all others legacy, where clients start with initialize.
 * @see https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning#backward-compatibility-with-initialization-based-versions
 */
class Protocol {

	/** @see https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning#protocol-version-negotiation */
	public const MODERN_VERSIONS = [ '2026-07-28' ];

	/**
	 * Newest first; an initialize asking for another version gets the newest.
	 * @see https://modelcontextprotocol.io/specification/2025-11-25/basic/lifecycle#version-negotiation
	 */
	public const LEGACY_VERSIONS = [ '2025-11-25', '2025-06-18', '2025-03-26' ];

	public const MODERN_METHODS = [ 'server/discover', 'tools/list', 'tools/call' ];
	public const LEGACY_METHODS = [ 'initialize', 'ping', 'tools/list', 'tools/call' ];

	public const META_VERSION = 'io.modelcontextprotocol/protocolVersion';
	public const META_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';
	public const META_SERVER_INFO = 'io.modelcontextprotocol/serverInfo';

	/** @see https://modelcontextprotocol.io/specification/2026-07-28/server/utilities/caching */
	public const CACHE_HINTS = [ 'ttlMs' => 3600000, 'cacheScope' => 'public' ];

	public static function isModern( array $params ): bool {
		return is_array( $params['_meta'] ?? null ) && array_key_exists( self::META_VERSION, $params['_meta'] );
	}

	/** @return string[] */
	public static function supportedVersions(): array {
		return [ ...self::MODERN_VERSIONS, ...self::LEGACY_VERSIONS ];
	}

	public static function negotiateLegacy( mixed $requested ): string {
		return in_array( $requested, self::LEGACY_VERSIONS, true ) ? $requested : self::LEGACY_VERSIONS[0];
	}

	/**
	 * @see https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http#server-validation
	 * @throws McpError
	 */
	public static function checkModernRequest( RequestInterface $request, string $method, array $params ): void {
		$meta = $params['_meta'];
		$version = $meta[self::META_VERSION];
		if ( !is_string( $version ) || !is_array( $meta[self::META_CAPABILITIES] ?? null ) ) {
			throw new McpError( McpError::INVALID_PARAMS, 'Invalid _meta', 400 );
		}
		if ( !in_array( $version, self::MODERN_VERSIONS, true ) ) {
			throw new McpError( McpError::UNSUPPORTED_PROTOCOL_VERSION, 'Unsupported protocol version', 400, [
				'supported' => self::supportedVersions(),
				'requested' => $version,
			] );
		}
		$headers = [ 'MCP-Protocol-Version' => $version, 'Mcp-Method' => $method ];
		if ( $method === 'tools/call' ) {
			$headers['Mcp-Name'] = $params['name'] ?? null;
		}
		foreach ( $headers as $header => $expected ) {
			if ( !$request->hasHeader( $header ) ) {
				throw new McpError( McpError::HEADER_MISMATCH, "Missing header $header", 400 );
			}
			$value = $request->getHeaderLine( $header );
			if ( $header === 'Mcp-Name' && preg_match( '/^=\?base64\?(.*)\?=$/', $value, $m ) ) {
				$value = base64_decode( $m[1], true );
			}
			if ( $value !== $expected ) {
				throw new McpError( McpError::HEADER_MISMATCH, "Header $header does not match the body", 400 );
			}
		}
	}
}
