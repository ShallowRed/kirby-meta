<?php

use Kirby\Cms\App;
use Kirby\Cms\Page;
use Kirby\Http\Response;
use ShallowRed\Meta\Meta;

load(['ShallowRed\\Meta\\Meta' => __DIR__ . '/classes/Meta.php']);

App::plugin('shallowred/meta', [
	'options' => [
		'canonicalBase' => null,
		'locale' => 'fr_FR',
		'sitemap.excludeTemplates' => [],
		'robots.content' => "User-agent: *\nAllow: /\nDisallow: /panel",
	],
	'pageMethods' => [
		'metadata' => fn () => new Meta($this),
	],
	'snippets' => [
		'seo/head' => __DIR__ . '/snippets/head.php',
		'seo/schemas' => __DIR__ . '/snippets/schemas.php',
	],
	'templates' => [
		'sitemap.xsl' => __DIR__ . '/templates/sitemap.xsl.php',
	],
	'blueprints' => [
		'seo/page' => __DIR__ . '/blueprints/page.yml',
		'seo/site' => __DIR__ . '/blueprints/site.yml',
	],
	'translations' => [
		'en' => [
			'sitemap' => 'Sitemap',
			'sitemap-description' => 'This is the sitemap for your website that informs search engines about the pages on your website that can be indexed.',
			'sitemap-by' => 'by',
			'sitemap-changefreq' => 'Change Frequency',
			'sitemap-last-updated' => 'Last Updated',
			'sitemap-priority' => 'Priority',
			'sitemap-url' => 'URL',
			'sitemap-no-entries' => 'No entries',
		],
	],
	'routes' => [
		[
			'pattern' => 'robots.txt',
			'action' => function () {
				$base = rtrim(option('shallowred.meta.canonicalBase', site()->url()), '/');
				$content = option('shallowred.meta.robots.content') . "\n\nSitemap: {$base}/sitemap.xml";
				return new Response($content, 'text/plain', 200);
			},
		],
		[
			'pattern' => 'sitemap',
			'action' => fn () => go('/sitemap.xml'),
		],
		[
			'pattern' => 'sitemap.xsl',
			'action' => function () {
				kirby()->setCurrentTranslation('en');
				$xsl = tpl::load(__DIR__ . '/templates/sitemap.xsl.php', ['page' => site()->homePage()]);
				return new Response($xsl, 'text/xsl', 200);
			},
		],
		[
			'pattern' => 'sitemap.xml',
			'action' => function () {
				$exclude = array_merge(['error'], option('shallowred.meta.sitemap.excludeTemplates', []));
				$pages = site()->index()->filter(
					fn (Page $page) => $page->metadata()->isIndexable() && !in_array($page->intendedTemplate()->name(), $exclude)
				);

				$doc = new DOMDocument('1.0', 'UTF-8');
				$doc->formatOutput = true;
				$doc->appendChild($doc->createProcessingInstruction('xml-stylesheet', 'type="text/xsl" href="/sitemap.xsl"'));
				$root = $doc->createElementNS('http://www.sitemaps.org/schemas/sitemap/0.9', 'urlset');
				$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xhtml', 'http://www.w3.org/1999/xhtml');
				$doc->appendChild($root);

				foreach ($pages as $page) {
					$url = $doc->createElement('url');
					$priority = $page->isHomePage() ? 1 : max(1 - 0.2 * $page->depth(), 0.2);
					$url->appendChild($doc->createElement('lastmod', date('c', $page->modified())));
					$url->appendChild($doc->createElement('changefreq', 'weekly'));
					$url->appendChild($doc->createElement('priority', number_format($priority, 1)));
					$url->appendChild($doc->createElement('loc', $page->metadata()->canonicalUrl()));
					$root->appendChild($url);
				}

				return new Response($doc->saveXML(), 'text/xml', 200);
			},
		],
	],
]);
