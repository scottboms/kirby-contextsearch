# Kirby Context Search Plugin

![Plugin Preview](src/assets/kirby-context-search-plugin.jpg)

A custom search plugin for Kirby that searches for phrases, full word combinations with weighted ranking, contextual excerpts, and more.

Requires Kirby 6 and PHP 8.3–8.6 with mbstring. By default searches are case-insensitive, including Unicode text.

## Installation

### [Kirby CLI](https://github.com/getkirby/cli)
    
```bash
kirby plugin:install scottboms/kirby-contextsearch
```

### Git submodule

```bash
git submodule add https://github.com/scottboms/kirby-contextsearch.git site/plugins/kirby-contextsearch
```

### Copy and Paste

1. [Download](https://github.com/scottboms/kirby-contextsearch/archive/master.zip) the contents of this repository as Zip file.
2. Rename the extracted folder to `kirby-contextsearch` and copy it into the `site/plugins/` directory in your Kirby project.


## Usage

By default ContextSearch looks for the entire query as a literal, contiguous substring in a single field. For example, `art` also matches `cartography`. It leaves Kirby's native `search()` unchanged.

```php
$results = $site->contextsearch(get('q'));
$results = $pages->contextsearch($query, 'title|text|tags');
$results = $pages->contextsearch($query, [
    'fields' => ['title', 'text'],
    'score' => ['text' => 4]
])->paginate(10);
```

Both methods return a Kirby Pages collection. A blank or too-short query returns an empty collection. The site method searches the site index, including unlisted pages. Use a filtered collection to limit the scope.

## Configuration

These are the defaults. To change them, add the relevant options to `site/config/config.php`.

```php
'scottboms.contextsearch' => [
  'fields' => [],
  'score' => ['title' => 64, 'id' => 8],
  'minlength' => 1,
  'mode' => 'phrase',
  'caseSensitive' => false,
  'ignoreAccents' => false,
  'normalizeWhitespace' => false,
  'normalizePunctuation' => false,
  'index' => [],
  'listedOnly' => false,
  'excludeTemplates' => [],
  'excludePages' => [],
  'excludeFields' => [],
  'excludeIf' => null,
  'excerpt' => [
		'field' => null,
		'length' => 180,
		'highlight' => true,
		'tag' => 'mark',
		'ellipsis' => '…'
  ],
  'customIndexer' => null
],
```

- `fields` selects which fields to search. An empty array searches all indexed fields, including the page ID. A per-search list replaces the global list. Field names are case-insensitive.
- `score` assigns non-negative numeric weights. Per-search weights override individual global weights. Unspecified fields other than title and ID have weight 1. A weight of zero still allows matches. Use `fields` to exclude a field.
- `minlength` sets the minimum character count after trimming the query. Use a non-negative integer.
- `customIndexer` provides a callable to replace the default page content extraction. Set it to null per search to disable a configured indexer.

## Search Modes

```php
$results = $site->contextsearch('graphic design', [
  'mode' => 'all',
  'fields' => ['title', 'text', 'tags'],
  'normalizeWhitespace' => true
]);
```

| Mode | Matching rule |
| --- | --- |
| `phrase` | The entire query occurs as a substring. |
| `whole` | The complete phrase has word boundaries on both sides. |
| `exact` | The query equals the entire field or one extracted item. |
| `prefix` | The complete query starts at a word boundary, including inside a field. |
| `all` | Every whitespace-separated term occurs somewhere on the page, in any order. |
| `any` | At least one whitespace-separated term occurs. |

Terms in `all` and `any` use substring matching and can occur in different selected fields. Repeated terms count once. Word boundaries treat Unicode letters, marks, numbers and underscores as word characters.

### Text normalization

These switches apply to both queries and content without changing stored values.

- `caseSensitive` distinguishes uppercase and lowercase letters.
- `ignoreAccents` removes decomposable Latin accents, so `cafe` matches `Café`. Requires PHP intl or a compatible Normalizer polyfill.
- `normalizeWhitespace` trims and collapses runs of whitespace, including newlines.
- `normalizePunctuation` maps common typographic quotes, dashes, nonbreaking hyphens and ellipses to keyboard equivalents.

## Kirby Field Extraction

Use `fields` to choose what is searchable and `index` to specify how to read it. Unmapped fields can still include serialized metadata. A per-search index replaces the global map. A custom indexer bypasses this map.

```php
$results = $pages->contextsearch($query, [
  'fields' => ['title', 'text', 'bio', 'credits', 'details', 'tags', 'related', 'photos', 'grid'],
  'index' => [
    'text' => 'blocks',
    'bio' => 'writer',
    'credits' => ['type' => 'structure', 'fields' => ['name', 'role']],
    'details' => ['type' => 'object', 'fields' => ['city']],
    'tags' => 'tags',
    'related' => 'pages',
    'photos' => 'files',
    'grid' => 'layout'
  ]
]);
```

- `text` and `textarea` preserve plain text. `writer` strips HTML and decodes entities.
- `blocks` and `layout` skip hidden blocks and read text, title, citation, caption, alt and code. Override these keys with e.g. `['type' => 'blocks', 'fields' => ['text', 'headline']]` for custom blocks.
- `structure` and `object` require an explicit list of scalar properties.
- `tags` splits comma-separated tags. `pages` uses the titles of referenced pages that pass the page filters. `files` reads caption, description and alt by default, with an optional list of metadata fields.
- Each extracted value is searched separately. A phrase cannot span two blocks or tags. Each term earns its best item score per field.

## Exclusions

```php
'scottboms.contextsearch' => [
  'listedOnly' => true,
  'excludeTemplates' => ['error', 'search', 'redirect'],
  'excludePages' => ['privacy', 'about/team'],
  'excludeFields' => ['uuid', 'internalnotes'],
  'excludeIf' => 'excludeFromSearch'
],
```

Page filters run before content extraction, including when using a custom indexer. Page IDs match exactly without excluding descendants. Template names refer to the intended template. Excluded top-level fields take precedence over `fields`. Per-search lists replace their global counterparts.

To let editors exclude individual pages, configure `excludeIf` as above and add this field to the relevant blueprint.

```yaml
excludeFromSearch:
	label: Exclude from search
	type: toggle
	default: false
```

The toggle field itself is automatically excluded from search.

## Ranking

Each matching field contributes its weight multiplied by the strongest matching rule below, plus the repeat bonus multiplied by the same weight.

| Match | Points |
| --- | ---: |
| Entire field | 16 |
| Start of field | 8 |
| Whole word or phrase elsewhere | 4 |
| Other substring | 2 |

Each additional non-overlapping occurrence adds one point, up to three extra points per field. Scores are summed across fields. These rules affect ordering only.

The ID weight changed from 64 to 8 so nested paths have less influence. Set `'score' => ['id' => 64]` to restore the previous ID weight.

## Custom Indexer

Return an associative array of named fields with scalar or stringable values. Null values are skipped. ContextSearch adds the page ID unless the indexer supplies its own ID.

```php
$results = $pages->contextsearch($query, 'title|summary', static function (Kirby\Cms\Page $page): array {
  return [
    'title' => $page->title()->value(),
    'summary' => strip_tags($page->description()->value() ?? '')
  ];
});
```

The third argument takes precedence over both per-search and global indexers. Code that called the former global `contextsearch()` helper directly should use the site or pages method instead.

## Search Snippet

Add the optional, unstyled snippet to a template. This example searches the title and a Blocks field named text.

```php
<?php snippet('contextsearch', [
  'limit' => 20,
  'highlight' => true,
  'options' => [
    'fields' => ['title', 'text'],
    'index' => ['text' => 'blocks']
  ]
]) ?>
```

The shortest form is `<?php snippet('contextsearch') ?>`. It uses the global search configuration. Choose public fields and the appropriate extractors before displaying excerpts to visitors. Without a field list, even internal content and serialized data can match.

The form submits to the current page with `?q=…`. Pagination uses `page` and retains the query. Pass `query` to supply a term directly or `collection` to restrict the search to a Kirby Pages collection. The snippet accepts search settings in `options` and excerpt settings in `excerpt`. The top-level `highlight` switch overrides the excerpt setting.

Title matches appear in the linked title. By default the paragraph shows the best matching field, falling back to a matching `text` field when title or ID ranks highest. Set `'excerpt' => ['field' => 'description']` to choose a specific source.

Labels use Kirby translations under `contextsearch.search`, `empty`, `none`, `one`, `many`, `pagination`, `previous` and `next`, each with the `contextsearch.` prefix. Keep the `{count}` placeholder in the plural label.

## Detailed Results

Use `contextsearchDetails()` on the site or a Pages collection with the same arguments as `contextsearch()`. The ordinary method still returns Kirby Pages and skips full hit counts and metadata. Both methods skip the site index for empty or too-short queries.

```php
$search = $site->contextsearchDetails($query, ['fields' => ['title', 'text']]);
$items = $search->pages()->paginate(10);

foreach ($search->results($items) as $result) {
  $page = $result->page();
  $score = $result->score();
  $hits = $result->hits();
  $fields = $result->fields();
  $best = $result->bestField();
  $terms = $result->terms();

  echo $result->excerpt(['length' => 160]);
}
```

Call `results()` without arguments for every result in ranked order. `hits()` counts non-overlapping occurrences per term across all searched values, including repeats beyond the scoring cap. `terms()` returns matched query terms after normalization. `bestField()` uses the highest weighted contribution. The detailed search retains the strongest matching value from each matching field so rendering excerpts does not call the indexer again. `titleHtml()` returns the escaped title with matching text highlighted.

## Excerpts

For a single page, use the page method with the same search settings used for the results.

```php
<?= $page->searchExcerpt($query, [
  'field' => 'text',
  'index' => ['text' => 'blocks'],
  'length' => 180,
  'highlight' => true
]) ?>
```

The page method searches the page again. Prefer `$result->excerpt()` when using detailed results. Both methods return HTML with escaped content, ready to print. A missing match returns an empty string. The default source is the best matching field. The excerpt centers on the first match within the selected value and preserves original accents, case and punctuation.

### Inline HTML and markup

For a field containing HTML, use `'index' => ['body' => 'writer']`. ContextSearch extracts text before matching and clipping, removes script and style contents, and decodes HTML entities. For example, searching for `Ink & Paper` in `Ink <em>&amp; Paper</em>` produces `<mark>Ink &amp; Paper</mark>`. Use `blocks` or `layout` for structured fields. Code blocks retain literal code.

ContextSearch removes Markdown formatting and extracts readable KirbyTag labels before matching, scoring and clipping. For example, searching for `Japanese Typography` in `**Japanese** (link: books text: Typography)` produces `<mark>Japanese Typography</mark>`. Link destinations behind labels, formatting markers and uncaptioned media do not contribute matches.

Registered KirbyTags contribute their explicit `text`, `caption` or `label`. Unlabeled links, files, email addresses and telephone numbers use their literal value unless it is a page or file UUID. Search never runs tag callbacks. Dynamic content without a static label is omitted. Unregistered parenthetical expressions are left alone. Inline code and code blocks retain literal text.

Plain text, unmapped fields and custom indexer values still treat raw HTML as literal text. Return unescaped text from custom indexers.

Print excerpts directly inside HTML elements. Applying `esc()` again will display the highlight tags as text. Avoid passing the result through Markdown or KirbyText, or inserting it into an HTML attribute.

Length is measured in Unicode characters, excluding markup and ellipses. A longer match is kept intact. Use `highlight` to turn highlighting off, `ellipsis` to change the truncation marker and `tag` to choose `mark`, `strong`, `em`, `b` or `span`.

## Tests

Run `composer test` from the plugin directory in a standard Kirby installation. For a custom directory layout, set `KIRBY_BOOTSTRAP` to the absolute path of Kirby's bootstrap.php.

## Disclaimer

This plugin is provided "as is" with no guarantee. Use it at your own risk and always test it yourself before using it in a production environment. If you find any issues, please [create a new issue](https://github.com/scottboms/kirby-contextsearch/issues/new).

## License

[MIT](https://opensource.org/licenses/MIT)

It is discouraged to use this plugin in any project that promotes racism, sexism, homophobia, animal abuse, violence or any other form of hate speech.
