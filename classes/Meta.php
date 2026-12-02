<?php

namespace ShallowRed\Meta;

use Kirby\Cms\Html;
use Kirby\Cms\Page;
use Kirby\Content\Field;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;

/**
 * Resolves a page's metadata through the cascade
 * page field > page model metaDefaults() > site field > default,
 * with the field names of tobimori/kirby-seo 1 so existing content keeps working.
 */
class Meta
{
	protected array $programmatic;

	public function __construct(protected Page $page)
	{
		$this->programmatic = method_exists($page, 'metaDefaults') ? $page->metaDefaults() : [];
	}

	public function get(string $key): string
	{
		$field = $this->page->content()->get($key);
		if ($field->isNotEmpty() && $field->value() !== 'default') {
			return $field->value();
		}

		if (isset($this->programmatic[$key]) && is_string($this->programmatic[$key])) {
			return $this->programmatic[$key];
		}

		$field = $this->page->site()->content()->get($key);
		if ($field->isNotEmpty()) {
			return $field->value();
		}

		return '';
	}

	protected function useTemplate(string $toggle): bool
	{
		$field = $this->page->content()->get($toggle);
		return $field->isEmpty() ? true : $field->toBool();
	}

	protected function applyTemplate(string $template, string $title): string
	{
		return $this->page->toString($template, ['title' => new Field($this->page, 'title', $title)]);
	}

	public function rawTitle(): string
	{
		$title = $this->page->content()->get('metaTitle');
		return $title->isNotEmpty() ? $title->value() : $this->page->title()->value();
	}

	public function title(): string
	{
		$template = $this->get('metaTemplate') ?: '{{ title }} - {{ site.title }}';
		return $this->useTemplate('useTitleTemplate')
			? $this->applyTemplate($template, $this->rawTitle())
			: $this->rawTitle();
	}

	public function ogTitle(): string
	{
		$template = $this->get('ogTemplate') ?: '{{ title }}';
		return $this->useTemplate('useOgTemplate')
			? $this->applyTemplate($template, $this->rawTitle())
			: $this->rawTitle();
	}

	public function description(): string
	{
		return $this->get('metaDescription');
	}

	public function ogDescription(): string
	{
		return $this->get('ogDescription') ?: $this->description();
	}

	public function canonicalUrl(): string
	{
		$base = rtrim(option('shallowred.meta.canonicalBase', $this->page->site()->url()), '/');
		$path = trim($this->page->uri(), '/');
		return $this->page->isHomePage() || $path === '' ? $base : $base . '/' . $path;
	}

	public function ogImage(): ?array
	{
		$field = $this->page->content()->get('ogImage');
		$file = $field->toFile() ?? $this->page->site()->content()->get('ogImage')->toFile();
		if ($file === null) {
			return null;
		}

		$thumb = $file->thumb(['width' => 1200, 'height' => 630, 'crop' => true]);
		return ['url' => $thumb->url(), 'width' => $thumb->width(), 'height' => $thumb->height(), 'alt' => $file->alt()->value()];
	}

	public function twitterSite(): string
	{
		$url = $this->page->site()->socialMediaAccounts()->toObject()->twitter()->value() ?? '';
		return preg_match('/^(https?:\/\/)?(www\.)?(twitter|x)\.com\/(#!\/)?@?(?<name>[^\/\?]*)$/', $url, $m) ? $m['name'] : '';
	}

	/**
	 * A robots rule: page field, then site field, then the page status.
	 */
	protected function robotsRule(string $type): bool
	{
		$key = 'robots' . ucfirst($type);
		foreach ([$this->page->content(), $this->page->site()->content()] as $content) {
			$field = $content->get($key);
			if ($field->isNotEmpty() && $field->value() !== 'default') {
				return $field->toBool();
			}
		}
		return !option('debug') && ($this->page->isListed() || $this->page->isHomePage());
	}

	public function isIndexable(): bool
	{
		return $this->robotsRule('index');
	}

	public function robots(): string
	{
		$rules = [];
		foreach (['index', 'follow', 'archive', 'imageindex', 'snippet'] as $type) {
			if (!$this->robotsRule($type)) {
				$rules[] = 'no' . $type;
			}
		}
		return $rules === [] ? 'all' : implode(',', $rules);
	}

	/**
	 * Tags in the order kirby-seo 1 outputs them.
	 */
	public function tags(): array
	{
		$p = array_map(fn ($v) => is_object($v) ? (string)$v : $v, $this->programmatic);
		$image = $this->ogImage();
		$description = $this->description();
		$ogTitle = $p['og:title'] ?? $this->ogTitle();
		$ogDescription = $p['og:description'] ?? $this->ogDescription();
		$twitterSite = $this->twitterSite();
		$indexable = $this->isIndexable();

		$meta = [
			['title', $this->title()],
			['description', $description],
			['date', date('Y-m-d', $this->page->modified())],
			['og:title', $ogTitle],
			['og:description', $ogDescription],
			['og:site_name', $this->get('ogSiteName') ?: $this->page->site()->title()->value()],
			['og:image', $p['og:image'] ?? $image['url'] ?? null],
			['og:image:width', isset($p['og:image']) ? ($p['og:image:width'] ?? null) : ($image['width'] ?? null)],
			['og:image:height', isset($p['og:image']) ? ($p['og:image:height'] ?? null) : ($image['height'] ?? null)],
			['og:image:alt', isset($p['og:image']) ? null : ($image['alt'] ?? null)],
			['og:type', $p['og:type'] ?? ($this->get('ogType') ?: 'website')],
			['robots', $this->robots()],
			['canonical', $indexable ? $this->canonicalUrl() : null],
			['og:url', $indexable ? $this->canonicalUrl() : null],
			['twitter:card', $this->get('twitterCardType') ?: 'summary'],
			['twitter:title', $ogTitle],
			['twitter:description', $ogDescription],
			['twitter:image', $p['og:image'] ?? $image['url'] ?? null],
			['twitter:site', $twitterSite],
			['twitter:creator', $this->get('twitterAuthor') ?: $twitterSite],
		];

		$html = [];
		foreach ($meta as [$name, $value]) {
			if ($value === null || $value === '') {
				continue;
			}
			$html[] = match (true) {
				$name === 'title' => Html::tag('title', $value),
				$name === 'canonical' => Html::tag('link', null, ['rel' => 'canonical', 'href' => $value]),
				Str::startsWith($name, 'og:') => Html::tag('meta', null, ['property' => $name, 'content' => $value]),
				default => Html::tag('meta', null, ['name' => $name, 'content' => $value]),
			};
		}

		// numeric entries of metaDefaults are complete tags
		foreach ($p as $key => $tag) {
			if (is_int($key) && is_array($tag)) {
				$html[] = Html::tag($tag['tag'], $tag['content'] ?? null, $tag['attributes'] ?? []);
			}
		}

		return $html;
	}

	public function schema(): array
	{
		return [
			'@context' => 'https://schema.org',
			'@type' => 'WebSite',
			'url' => $this->canonicalUrl(),
			'copyrightYear' => date('Y'),
			'description' => $this->description(),
			'name' => $this->title(),
			'headline' => $this->page->title()->value(),
		];
	}
}
