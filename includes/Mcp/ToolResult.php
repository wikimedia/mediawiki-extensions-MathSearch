<?php

namespace MediaWiki\Extension\MathSearch\Mcp;

class ToolResult {

	public static function text( string $text ): array {
		return [ 'content' => [ [ 'type' => 'text', 'text' => $text ] ] ];
	}

	public static function error( string $text ): array {
		return self::text( $text ) + [ 'isError' => true ];
	}
}
