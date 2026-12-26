<?php

declare(strict_types=1);

use Scottboms\ContextSearch\Options;
use Scottboms\ContextSearch\Search;
use Scottboms\ContextSearch\Results;
use Scottboms\ContextSearch\Excerpt;
use Kirby\Cms\App;
use Kirby\Cms\Pages;

$version = App::version() ?? '0.0.0';
if (
	version_compare($version, '6.0.0', '<') ||
	version_compare($version, '7.0.0', '>=')
) {
	throw new RuntimeException('ContextSearch 6 requires Kirby 6');
}

require_once __DIR__ . '/src/Options.php';
require_once __DIR__ . '/src/VisibleText.php';
require_once __DIR__ . '/src/Indexer.php';
require_once __DIR__ . '/src/Query.php';
require_once __DIR__ . '/src/Search.php';

require_once __DIR__ . '/src/Excerpt.php';
require_once __DIR__ . '/src/Result.php';
require_once __DIR__ . '/src/Results.php';

$methods = [
	'contextsearch' => function (
		?string $query = null,
		string|array $params = [],
		?callable $customIndexer = null
	): Pages {
		return Search::run($this, $query, $params, $customIndexer);
	},
	'contextsearchDetails' => function (
		?string $query = null,
		string|array $params = [],
		?callable $customIndexer = null
	): Results {
		return Search::run($this, $query, $params, $customIndexer, true);
	}
];

App::plugin('scottboms/contextsearch',
	info: [
		'homepage' => 'https://github.com/scottboms/kirby-contextsearch',
		'license' => 'MIT',
		'version' => '6.0.1',
		'authors' => [['name' => 'Scott Boms']],
	],
	extends: [
		'options' => Options::DEFAULTS,
		'pagesMethods' => $methods,
		'siteMethods' => $methods,
		'pageMethods' => [
			'searchExcerpt' => function (?string $query = null, array $params = []): string {
				return Excerpt::page($this, $query, $params);
			}
		],
		'snippets' => ['contextsearch' => __DIR__ . '/snippets/contextsearch.php'],
		'translations' => [
			'en' => [
				'contextsearch.search' => 'Search',
				'contextsearch.empty' => 'Enter a search term.',
				'contextsearch.none' => 'No results found.',
				'contextsearch.one' => '1 result',
				'contextsearch.many' => '{count} results',
				'contextsearch.pagination' => 'Search results',
				'contextsearch.previous' => 'Previous',
				'contextsearch.next' => 'Next'
			]
		]
	],
);
