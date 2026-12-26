<?php

declare(strict_types=1);

use Kirby\Cms\App;
use Kirby\Cms\Page;
use Kirby\Cms\Pages;
use Kirby\Exception\InvalidArgumentException;

if (PHP_SAPI !== 'cli') {
	exit;
}

require getenv('KIRBY_BOOTSTRAP') ?: dirname(__DIR__, 4) . '/kirby/bootstrap.php';
require dirname(__DIR__) . '/index.php';

function check(bool $condition, string $description): void
{
	if (!$condition) {
		throw new RuntimeException($description);
	}
}

function rejects(callable $search): void
{
	try {
		$search();
	} catch (InvalidArgumentException) {
		return;
	}
	throw new RuntimeException('Expected an invalid argument exception');
}

$children = [];
foreach ([
	'body' => ['Notes', 'Japanese Typography'],
	'partial' => ['On Japanese TypographyToday'],
	'whole' => ['On Japanese Typography'],
	'prefix' => ['Japanese Typography in Print'],
	'exact' => ['Japanese Typography'],
	'single' => ['A café'],
	'repeated' => ['A café, café'],
	'punctuation' => ['C++ (~!)'],
	'cafe' => ['Unrelated'],
	'frequent' => [str_repeat('Ink ', 30)],
	'ink-title' => ['Ink'],
] as $slug => $data) {
	$children[] = ['slug' => $slug, 'content' => ['title' => $data[0], 'text' => $data[1] ?? '']];
}

$setup = [
	'roots' => ['index' => sys_get_temp_dir() . '/contextsearch-' . bin2hex(random_bytes(8))],
	'site' => ['children' => $children]
];
$app = new App($setup);
$site = $app->site();
$pages = $site->index();
$before = $pages->keys();
$query = ' japanese typography ';
$expected = ['exact', 'prefix', 'whole', 'partial', 'body'];
$results = $site->contextsearch($query);
check($results instanceof Pages && $results->keys() === $expected, 'Site ranking');
check($pages->contextsearch($query, 'TITLE|text')->keys() === $expected, 'Field shorthand');
check($pages->limit(1)->contextsearch($query)->keys() === ['body'], 'Collection scope');
check($pages->contextsearch(null)->count() === 0 && $pages->contextsearch('  ')->count() === 0, 'Blank query');
check($pages->keys() === $before, 'Original collection unchanged');
check($pages->contextsearch('CAFÉ')->keys() === ['repeated', 'single'], 'Unicode and frequency');
check($pages->contextsearch('Ink', 'title')->keys() === ['ink-title', 'frequent'], 'Frequency cap');
check($pages->contextsearch('C++ (~!)')->keys() === ['punctuation'], 'Literal punctuation');
check($pages->contextsearch('cafe')->keys() === ['cafe'], 'ID matching');
check($pages->contextsearch('cafe', ['score' => ['id' => 0]])->count() === 1, 'Zero weight still matches');
$indexer = static fn (Page $page) => ['Custom' => $page->slug()];
check($pages->contextsearch('body', 'CUSTOM', $indexer)->keys() === ['body'], 'Legacy indexer');
foreach ([
	['fields' => 'title'], ['fields' => [null]], ['score' => null],
	['score' => ['id' => -1]], ['score' => ['id' => INF]], ['score' => ['id' => 'bad']],
	['minlength' => -1], ['customIndexer' => false]
] as $invalid) {
	rejects(fn () => $pages->contextsearch('ink', $invalid));
}
foreach ([false, ['unnamed'], ['title' => []]] as $bad) {
	rejects(fn () => $pages->contextsearch('ink', [], fn () => $bad));
}

$app = new App($setup + ['options' => ['scottboms.contextsearch' => [
	'fields' => ['TEXT'], 'minlength' => 2, 'score' => ['text' => 100],
	'customIndexer' => static fn (Page $page) => $page->content()->toArray() + ['extra' => 'extra']
]]]);
$site = $app->site();
check($site->contextsearch($query)->keys() === ['body'], 'Global field selection');
check($site->contextsearch('é', 'title')->count() === 0, 'Unicode minimum length');
check($site->contextsearch('é', ['minlength' => 1, 'fields' => ['title']])->count() === 2, 'Minimum override');
check($site->contextsearch('extra', 'extra')->count() === count($children), 'Global custom indexer');
check($site->contextsearch('body', 'custom', $indexer)->keys() === ['body'], 'Override global indexer');
check($site->contextsearch($query, ['fields' => [], 'score' => ['id' => 1]])->first()->slug() === 'body', 'Merge scores');
check($site->contextsearch($query, ['fields' => [], 'score' => ['TEXT' => 1]])->keys() === $expected, 'Override field weight');

$blocks = [
	['type' => 'text', 'id' => 'metadata', 'content' => ['text' => '<p>Visible <em>ink</em></p>']],
	['type' => 'text', 'isHidden' => true, 'content' => ['text' => 'Secret']],
];
$index = [
	'story' => 'blocks', 'grid' => 'layout', 'bio' => 'writer', 'tags' => 'tags',
	'credits' => ['type' => 'structure', 'fields' => ['name']],
	'details' => ['type' => 'object', 'fields' => ['city']],
	'related' => 'pages', 'photos' => 'files', 'title' => 'text', 'text' => 'textarea'
];
$setup['site']['children'] = [
	['slug' => 'sample', 'template' => 'note', 'num' => 1, 'files' => [
		['filename' => 'cover.jpg', 'content' => ['alt' => 'Cyanotype', 'notes' => 'Secret']]
	], 'content' => [
		'title' => 'The Artist', 'text' => "O’Connor’s café\n  well‑being",
		'story' => json_encode($blocks),
		'grid' => json_encode([['columns' => [['blocks' => $blocks]]]]),
		'bio' => '<p class="secret">Art &amp; Design</p>', 'tags' => 'red, blue',
		'credits' => "- name: Scott\n  private: Secret", 'details' => "city: Toronto\nprivate: Secret",
		'related' => '- reference', 'photos' => '- cover.jpg'
	]],
	['slug' => 'reference', 'content' => ['title' => 'Art', 'omit' => 'true']],
	['slug' => 'other', 'content' => ['title' => 'Cartography']]
];
$app = new App(array_replace($setup, ['options' => ['scottboms.contextsearch' => ['index' => $index]]]));
$site = $app->site();
$find = static fn (string $q, array $params = []) => $site->contextsearch($q, $params + ['fields' => ['title']])->keys();
check($find('Art', ['mode' => 'whole']) === ['reference'], 'Whole words');
check($find('Art', ['mode' => 'exact']) === ['reference'], 'Exact value');
check($find('Artist', ['mode' => 'exact']) === [], 'Exact rejects suffix');
check($find('Art', ['mode' => 'prefix']) === ['reference', 'sample'], 'Prefix at word boundary');
$phrase = $find('Art', ['mode' => 'phrase']);
check($phrase[0] === 'reference' && count($phrase) === 3, 'Phrase substrings');
check($find('art', ['caseSensitive' => true]) === ['other'], 'Case sensitivity');
check($find('blue Artist', ['mode' => 'all', 'fields' => ['tags', 'title']]) === ['sample'], 'All across fields');
check($find('Artist missing', ['mode' => 'all']) === [], 'All requires every term');
check($find('Artist missing', ['mode' => 'any']) === ['sample'], 'Any term');
check($find('Artist', ['excludeTemplates' => ['note']]) === [], 'Template filter');
check($find('art', ['listedOnly' => true]) === ['sample'], 'Listed pages');
check($find('art', ['excludeIf' => 'omit', 'excludePages' => ['other']]) === ['sample'], 'Page filters');
check($find('art', ['excludeFields' => ['Title']]) === [], 'Excluded fields win');
check($find('art', ['customIndexer' => fn () => ['title' => 'art'], 'excludeFields' => ['title']]) === [], 'Custom field exclusions');

foreach ([
	'story' => 'Visible ink', 'grid' => 'Visible ink', 'credits' => 'Scott', 'details' => 'Toronto',
	'bio' => 'Art & Design', 'related' => 'Art', 'tags' => 'blue', 'photos' => 'Cyanotype'
] as $key => $value) {
	check($find($value, ['fields' => [$key], 'mode' => 'exact']) === ['sample'], "Extract $key");
	check(!$find('secret', ['fields' => [$key]]), "Skip hidden text in $key");
}
check(!$find('metadata', ['fields' => ['story', 'grid']]), 'Ignore block IDs');
check(!$find('red, blue', ['fields' => ['tags']]), 'Independent tags');
check(!$find('Art', ['fields' => ['related'], 'excludeIf' => 'omit']), 'Excluded reference');
check(!$find('cafe', ['fields' => ['text']]), 'Accents preserved by default');
check($find("O'Connor's café well-being", [
	'fields' => ['text'], 'normalizeWhitespace' => true, 'normalizePunctuation' => true
]) === ['sample'], 'Punctuation and whitespace');
if (class_exists(Normalizer::class)) {
	check($find('cafe', ['fields' => ['text'], 'ignoreAccents' => true]) === ['sample'], 'Latin accents');
} else {
	rejects(fn () => $find('cafe', ['ignoreAccents' => true]));
}
foreach ([
	['mode' => 'unknown'], ['index' => ['bad' => 'invalid']], ['index' => ['credits' => 'structure']],
	['excludeFields' => 'title'], ['listedOnly' => 'false'], ['excludeIf' => true]
] as $invalid) {
	rejects(fn () => $find('art', $invalid));
}

$sample = $site->find('sample');
$details = $site->contextsearchDetails('blue Artist', ['fields' => ['title', 'tags'], 'mode' => 'all']);
$result = $details->results()[0];
check($result->page() === $sample && $result->hits() === 2, 'Detailed result and total hits');
check($result->bestField() === 'title' && $result->score() === 272.0, 'Weighted score and best field');
check($result->terms() === ['blue', 'Artist'] && $result->fields() === ['title', 'tags'], 'Terms and fields');
check($result->excerpt() === 'The <mark>Artist</mark>', 'Default excerpt');
check($result->excerpt(['field' => 'tags', 'tag' => 'em']) === '<em>blue</em>', 'Selected matching value');
check($result->excerpt(['field' => 'text']) === '', 'Missing match');
check($sample->searchExcerpt('ink', ['field' => 'story']) === 'Visible <mark>ink</mark>', 'Page method');
check($sample->searchExcerpt('ink', ['field' => 'story', 'highlight' => false]) === 'Visible ink', 'Disable highlights');
check($sample->searchExcerpt('ink', ['excludeFields' => ['story', 'grid']]) === '', 'Respect exclusions');
check($sample->searchExcerpt("Connor's café well", [
	'normalizeWhitespace' => true, 'normalizePunctuation' => true
]) === "O’<mark>Connor’s café\n  well</mark>‑being", 'Map normalized offsets');
if (class_exists(Normalizer::class)) {
	check(str_contains($sample->searchExcerpt('cafe', ['ignoreAccents' => true]), '<mark>café</mark>'), 'Original accents');
}
rejects(fn () => $result->excerpt(['tag' => 'script']));
$called = 0;
$custom = static function () use (&$called) {
	$called++;
	return ['test' => '<a> pen pen pen pen pen pen & ink'];
};
$subset = $site->index()->limit(1);
$customResult = $subset->contextsearchDetails('pen', 'test', $custom)->results()[0];
check($customResult->hits() === 6 && $customResult->score() === 7.0, 'Uncapped hits and capped score');
check($customResult->excerpt(['length' => 5]) === '… <mark>pen</mark> …', 'Centered clip');
check(str_contains($customResult->excerpt(), '&lt;a&gt;') && $called === 1, 'Safe excerpt without reindexing');
check($site->contextsearchDetails('a', ['minlength' => 2], $custom)->results() === [] && $called === 1, 'Short query');
check($site->contextsearch('')->count() === 0, 'Empty site query');
$render = static fn (array $data) => snippet('contextsearch', $data + ['page' => $sample, 'site' => $site], true);
$html = $render(['query' => 'Art', 'limit' => 1, 'options' => ['fields' => ['title']]]);
check(str_contains($html, '3 results') && str_contains(html_entity_decode($html), '?q=Art&page=2'), 'Count and pagination');
check(substr_count($html, '<mark>Art</mark>') === 1 && !str_contains($html, '<p><mark>'), 'Highlight title once');
check(str_contains($render(['query' => '']), 'Enter a search term.'), 'Empty state');
check(str_contains($render(['query' => '<script>']), 'No results found.'), 'No results state');
check(!str_contains($render(['query' => '<script>']), '<script>'), 'Escape query');
check(str_contains($render(['query' => 'ink']), 'Visible <mark>ink</mark>'), 'Snippet body text');
check(!str_contains($render(['query' => 'ink', 'highlight' => false]), '<mark>'), 'Disable snippet highlights');
check($sample->searchExcerpt('Artist missing', ['mode' => 'all']) === '', 'No partial excerpt for failed all search');
check($site->contextsearchDetails('Art')->pages()->keys() === $site->contextsearch('Art')->keys(), 'Same ordering');
$app = new App($setup + ['request' => ['query' => ['q' => 'Art', 'page' => '2']]]);
$html = snippet('contextsearch', [
	'page' => $app->site()->find('sample'), 'site' => $app->site(), 'limit' => 1,
	'options' => ['fields' => ['title']]
], true);
check(str_contains($html, 'rel="prev"') && str_contains($html, 'start="2"'), 'Query and previous page from request');
echo 'ContextSearch passed on Kirby ' . App::version() . ' / PHP ' . PHP_VERSION . PHP_EOL;
