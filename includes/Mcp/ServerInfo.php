<?php

namespace MediaWiki\Extension\MathSearch\Mcp;

use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\Utils\GitInfo;
use Wikimedia\ObjectCache\BagOStuff;
use Wikimedia\Timestamp\ConvertibleTimestamp;

class ServerInfo {

	/**
	 * The version and commit, as Special:Version shows them.
	 * Reused from SpecialVersion::getCreditsForExtension(), including its cache entry,
	 * since GitInfo may run git.
	 */
	public static function get( BagOStuff $cache ): array {
		$credits = ExtensionRegistry::getInstance()->getAllThings()['MathSearch'];
		$info = [ 'name' => 'MathSearch', 'version' => $credits['version'] ];
		$key = $cache->makeKey(
			'specialversion-ext-version-text', $credits['path'], GitInfo::repo()->getHeadSHA1() ?: ''
		);
		$vcs = $cache->get( $key );
		if ( $vcs === false ) {
			$git = new GitInfo( dirname( $credits['path'] ) );
			$sha1 = $git->getHeadSHA1();
			$vcs = $sha1 === false ? [ false, null, null ]
				: [ substr( $sha1, 0, 7 ), $git->getHeadViewUrl(), $git->getHeadCommitDate() ];
			$cache->set( $key, $vcs, BagOStuff::TTL_DAY );
		}
		[ $sha1, $url, $date ] = $vcs;
		if ( $sha1 ) {
			$info['version'] .= " ($sha1)";
			if ( $date ) {
				$info['version'] .= ' ' . ConvertibleTimestamp::convert( TS_ISO_8601, $date );
			}
			if ( $url ) {
				$info['websiteUrl'] = $url;
			}
		}
		return $info;
	}
}
