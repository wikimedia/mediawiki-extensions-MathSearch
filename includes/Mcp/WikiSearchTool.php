<?php

namespace MediaWiki\Extension\MathSearch\Mcp;

use MediaWiki\Search\SearchEngineFactory;
use StatusValue;

class WikiSearchTool implements Tool {

	private const MAX_RESULTS = 10;
	private const MAX_QUERY_LENGTH = 500;

	public function __construct(
		private readonly SearchEngineFactory $searchEngineFactory,
	) {
	}

	public function getName(): string {
		return 'wiki_search';
	}

	public function getDefinition(): array {
		return [
			'description' => 'Full-text search of the wiki pages. Returns titles and URLs.',
			'inputSchema' => [
				'type' => 'object',
				'properties' => [ 'query' => [ 'type' => 'string', 'maxLength' => self::MAX_QUERY_LENGTH ] ],
				'required' => [ 'query' ],
			],
			'annotations' => [ 'readOnlyHint' => true ],
		];
	}

	public function call( array $arguments ): array {
		$query = $arguments['query'] ?? null;
		if ( !is_string( $query ) || trim( $query ) === '' || mb_strlen( $query ) > self::MAX_QUERY_LENGTH ) {
			return ToolResult::error( 'The query must be a non-empty string of at most '
				. self::MAX_QUERY_LENGTH . ' characters.' );
		}
		$engine = $this->searchEngineFactory->create();
		$engine->setLimitOffset( self::MAX_RESULTS );
		$results = $engine->searchText( $query );
		if ( $results instanceof StatusValue ) {
			if ( !$results->isOK() ) {
				return ToolResult::error( 'The search failed.' );
			}
			$results = $results->getValue();
		}
		if ( $results === null ) {
			return ToolResult::error( 'This wiki does not support full-text search.' );
		}
		$pages = [];
		foreach ( $results as $result ) {
			$title = $result->getTitle();
			if ( $title ) {
				$pages[] = [ 'title' => $title->getPrefixedText(), 'url' => $title->getFullURL() ];
			}
		}
		return ToolResult::text( json_encode( $pages, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}
