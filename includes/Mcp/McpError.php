<?php

namespace MediaWiki\Extension\MathSearch\Mcp;

use Exception;

/**
 * A JSON-RPC error, with the HTTP status it is sent with.
 */
class McpError extends Exception {

	/**
	 * MCP schema 2026-07-28, swh:1:cnt:fdb73f0f763ee7b3dec25faf84b8af9318049b93;lines=311-316
	 * and swh:1:cnt:fdb73f0f763ee7b3dec25faf84b8af9318049b93;lines=428-450
	 */
	public const PARSE_ERROR = -32700;
	public const INVALID_REQUEST = -32600;
	public const METHOD_NOT_FOUND = -32601;
	public const INVALID_PARAMS = -32602;
	public const HEADER_MISMATCH = -32020;
	public const UNSUPPORTED_PROTOCOL_VERSION = -32022;

	public function __construct(
		int $code,
		string $message,
		public readonly int $status = 200,
		public readonly ?array $data = null,
	) {
		parent::__construct( $message, $code );
	}
}
