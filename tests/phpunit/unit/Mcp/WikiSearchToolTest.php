<?php

namespace MediaWiki\Extension\MathSearch\Tests\Unit\Mcp;

use ArrayIterator;
use MediaWiki\Extension\MathSearch\Mcp\WikiSearchTool;
use MediaWiki\Search\ISearchResultSet;
use MediaWiki\Search\SearchEngine;
use MediaWiki\Search\SearchEngineFactory;
use MediaWiki\Search\SearchResult;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\MathSearch\Mcp\WikiSearchTool
 * @covers \MediaWiki\Extension\MathSearch\Mcp\ToolResult
 */
class WikiSearchToolTest extends MediaWikiUnitTestCase {

	private function newTool( mixed $searchResult = null, ?int &$limit = null ): WikiSearchTool {
		$engine = $this->createMock( SearchEngine::class );
		$engine->method( 'searchText' )->willReturn( $searchResult );
		$engine->method( 'setLimitOffset' )->willReturnCallback( static function ( $l ) use ( &$limit ) {
			$limit = $l;
		} );
		$factory = $this->createMock( SearchEngineFactory::class );
		$factory->method( 'create' )->willReturn( $engine );
		return new WikiSearchTool( $factory );
	}

	private function searchResults( string ...$titles ): ISearchResultSet {
		$results = [];
		foreach ( $titles as $text ) {
			$title = $this->createMock( Title::class );
			$title->method( 'getPrefixedText' )->willReturn( $text );
			$title->method( 'getFullURL' )->willReturn( "https://wiki.test/wiki/$text" );
			$result = $this->createMock( SearchResult::class );
			$result->method( 'getTitle' )->willReturn( $title );
			$results[] = $result;
		}
		$set = $this->createMock( ISearchResultSet::class );
		$set->method( 'getIterator' )->willReturn( new ArrayIterator( $results ) );
		return $set;
	}

	public function testDefinition() {
		$tool = $this->newTool();
		$this->assertSame( 'wiki_search', $tool->getName() );
		$this->assertSame( [ 'query' ], $tool->getDefinition()['inputSchema']['required'] );
	}

	public static function provideSearchResults() {
		yield 'status' => [ true ];
		yield 'plain result set' => [ false ];
	}

	/** @dataProvider provideSearchResults */
	public function testSearchReturnsTitlesAndUrls( bool $wrapInStatus ) {
		$limit = null;
		$results = $this->searchResults( 'Euler', 'Gauß' );
		$result = $this->newTool( $wrapInStatus ? Status::newGood( $results ) : $results, $limit )
			->call( [ 'query' => 'e' ] );
		$this->assertSame( 10, $limit );
		$this->assertArrayNotHasKey( 'isError', $result );
		$this->assertSame( [
			[ 'title' => 'Euler', 'url' => 'https://wiki.test/wiki/Euler' ],
			[ 'title' => 'Gauß', 'url' => 'https://wiki.test/wiki/Gauß' ],
		], json_decode( $result['content'][0]['text'], true ) );
	}

	public static function provideFailedSearches() {
		yield 'fatal status' => [ Status::newFatal( 'search-error' ) ];
		yield 'no full-text search' => [ null ];
	}

	/** @dataProvider provideFailedSearches */
	public function testFailedSearchIsAToolError( ?Status $status ) {
		$this->assertTrue( $this->newTool( $status )->call( [ 'query' => 'e' ] )['isError'] );
	}

	public static function provideInvalidQueries() {
		yield 'missing' => [ [] ];
		yield 'blank' => [ [ 'query' => ' ' ] ];
		yield 'too long' => [ [ 'query' => str_repeat( 'x', 501 ) ] ];
	}

	/** @dataProvider provideInvalidQueries */
	public function testInvalidQueryIsAToolError( array $arguments ) {
		$this->assertTrue( $this->newTool()->call( $arguments )['isError'] );
	}
}
