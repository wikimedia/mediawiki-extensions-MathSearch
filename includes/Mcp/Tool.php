<?php

namespace MediaWiki\Extension\MathSearch\Mcp;

/**
 * @see https://modelcontextprotocol.io/specification/2026-07-28/server/tools
 */
interface Tool {

	public function getName(): string;

	/**
	 * @return array The tool definition of tools/list without its name:
	 *  description, inputSchema and optionally annotations.
	 */
	public function getDefinition(): array;

	/**
	 * Invalid arguments are a tool error, so that the agent can correct them.
	 * @return array A CallToolResult, see ToolResult
	 */
	public function call( array $arguments ): array;
}
