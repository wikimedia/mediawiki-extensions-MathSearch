<?php

namespace MediaWiki\Extension\MathSearch\Tests\Integration\Mcp;

use MediaWiki\Extension\MathSearch\Mcp\ServerInfo;
use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\Utils\GitInfo;
use MediaWikiIntegrationTestCase;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \MediaWiki\Extension\MathSearch\Mcp\ServerInfo
 */
class ServerInfoTest extends MediaWikiIntegrationTestCase {

	public function testShowsTheVersionAndCommit() {
		$version = ExtensionRegistry::getInstance()->getAllThings()['MathSearch']['version'];
		$info = ServerInfo::get( new HashBagOStuff() );
		$this->assertSame( 'MathSearch', $info['name'] );
		$this->assertMatchesRegularExpression(
			'/^' . preg_quote( $version, '/' ) . '( \([0-9a-f]{7}\)( \d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ)?)?$/',
			$info['version']
		);
	}

	public function testUsesTheCacheEntryOfSpecialVersion() {
		$credits = ExtensionRegistry::getInstance()->getAllThings()['MathSearch'];
		$cache = new HashBagOStuff();
		$cache->set(
			$cache->makeKey(
				'specialversion-ext-version-text', $credits['path'], GitInfo::repo()->getHeadSHA1() ?: ''
			),
			[ 'abcdef0', 'https://git.test/abcdef0', '1700000000' ]
		);
		$info = ServerInfo::get( $cache );
		$this->assertSame( $credits['version'] . ' (abcdef0) 2023-11-14T22:13:20Z', $info['version'] );
		$this->assertSame( 'https://git.test/abcdef0', $info['websiteUrl'] );
	}
}
