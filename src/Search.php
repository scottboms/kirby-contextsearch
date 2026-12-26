<?php

declare(strict_types=1);

namespace Scottboms\ContextSearch;

use Kirby\Cms\Page;
use Kirby\Cms\Pages;
use Kirby\Cms\Site;

final class Search
{
	public static function run(
		Site|Pages $source,
		?string $query,
		string|array $params,
		?callable $customIndexer,
		bool $details = false
	): Pages|Results {
		$options = Options::prepare($params, $customIndexer);
		$search = new Query($query ?? '', $options);
		if ($search->isEmpty()) {
			$empty = $source instanceof Pages ? $source->limit(0) : new Pages([]);
			return $details ? new Results($empty, []) : $empty;
		}

		$pages = $source instanceof Site ? $source->index() : $source;
		$scores = $matches = [];
		$results = $pages->filter(static function (Page $page) use (
			$options, $search, $details, &$scores, &$matches
		): bool {
			if (!Indexer::includes($page, $options)) {
				return false;
			}
			$info = $details ? [] : null;
			$score = $search->score(Indexer::fields($page, $options), $info);
			if ($score === null) {
				return false;
			}
			$id = $page->id();
			$scores[$id] = $score;
			if ($details) {
				$matches[$id] = new Result($page, $score, $info, $search, $options['excerpt']);
			}
			return true;
		});

		$sorted = $results->sort(static fn (Page $page) => $scores[$page->id()], 'desc');
		return $details ? new Results($sorted, $matches) : $sorted;
	}
}
