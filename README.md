# Kirby Meta

Meta tags, JSON-LD, `sitemap.xml` and `robots.txt` for Kirby 5.

The plugin reads the fields of tobimori/kirby-seo 1 (`metaTitle`, `metaDescription`, `ogDescription`, `ogImage`, `metaTemplate`, `ogTemplate`, `twitterCardType`) and registers the same snippets (`seo/head`, `seo/schemas`) and blueprints (`seo/page`, `seo/site`), so a site can replace kirby-seo 1 without changing its content or templates. A page model can return defaults from a `metaDefaults()` method.

## Install

```bash
composer require shallowred/kirby-meta
```

## Options

```php
'shallowred.meta' => [
  'canonicalBase' => 'https://example.com',
  'locale' => 'fr_FR',
  'sitemap.excludeTemplates' => ['error'],
  'robots.content' => "User-agent: *\nAllow: /\nDisallow: /panel",
],
```
