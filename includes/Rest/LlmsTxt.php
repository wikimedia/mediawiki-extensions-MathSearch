<?php

namespace MediaWiki\Extension\MathSearch\Rest;

use MediaWiki\Config\Config;
use MediaWiki\Content\TextContent;
use MediaWiki\MainConfigNames;
use MediaWiki\Page\PageReferenceValue;
use MediaWiki\Rest\Response;
use MediaWiki\Rest\SimpleHandler;
use MediaWiki\Revision\RevisionLookup;
use MediaWiki\Revision\SlotRecord;

/**
 * GET /math/v0/llms.txt
 */
class LlmsTxt extends SimpleHandler {

	public const NOTES_PAGE = 'MathSearch-llms';

	public function __construct(
		private readonly Config $config,
		private readonly RevisionLookup $revisionLookup,
	) {
	}

	public function run(): Response {
		$server = $this->config->get( MainConfigNames::CanonicalServer );
		$rest = $server . $this->config->get( MainConfigNames::RestPath );
		$api = $server . $this->config->get( MainConfigNames::ScriptPath ) . '/api.php';
		$body = '# ' . $this->config->get( MainConfigNames::Sitename ) . "\n\n"
			. "> Entry points for agents. Send a User-Agent that names you and a way to contact you.\n\n"
			. "## APIs\n\n"
			. "- [MCP]($rest/math/v0/mcp): Model Context Protocol over Streamable HTTP, "
			. "with the tool wiki_search.\n"
			. "- [Action API]($api): full-text search with action=query&list=search.\n"
			. "- [REST API discovery]($rest/specs/v0/discovery): the OpenAPI specs of all REST modules.\n";
		$notes = $this->notes();
		if ( $notes !== null ) {
			$body .= "\n## Notes\n\n" . trim( $notes ) . "\n";
		}
		$response = $this->getResponseFactory()->create();
		$response->setHeader( 'Content-Type', 'text/plain; charset=utf-8' );
		$response->setHeader( 'Cache-Control', 'public, max-age=300' );
		$response->getBody()->write( $body );
		return $response;
	}

	private function notes(): ?string {
		$revision = $this->revisionLookup->getRevisionByTitle(
			PageReferenceValue::localReference( NS_MEDIAWIKI, self::NOTES_PAGE )
		);
		$content = $revision?->getContent( SlotRecord::MAIN );
		return $content instanceof TextContent ? $content->getText() : null;
	}

	/** @inheritDoc */
	public function needsWriteAccess() {
		return false;
	}
}
