<?php

declare(strict_types=1);

namespace Scottboms\ContextSearch;

use Kirby\Cms\Page;

final class Excerpt
{
	public static function page(Page $page, ?string $query, array $params): string
	{
		$options = Options::prepare($params, null);
		$excerpt = Options::excerpt($options['excerpt'], array_intersect_key($params, Options::DEFAULTS['excerpt']));
		$search = new Query($query ?? '', $options);
		if ($search->isEmpty() || !Indexer::includes($page, $options)) {
			return '';
		}
		$info = [];
		if ($search->score(Indexer::fields($page, $options), $info) === null) {
			return '';
		}
		$field = $excerpt['field'] ?? $info['best'] ?? null;
		return self::render($search, $info['values'][$field] ?? '', $excerpt);
	}

	public static function render(Query $query, string $value, array $options): string
	{
		if ($value === '' || !($ranges = $query->ranges($value))) {
			return '';
		}
		[$first, $end] = $ranges[0];
		$before = mb_strlen(substr($value, 0, $first), 'UTF-8');
		$size = mb_strlen(substr($value, $first, $end - $first), 'UTF-8');
		$length = max($options['length'], $size);
		$limit = mb_strlen($value, 'UTF-8');
		$left = max(0, min($before - intdiv($length - $size, 2), $limit - $length));
		$start = strlen(mb_substr($value, 0, $left, 'UTF-8'));
		$stop = $start + strlen(mb_substr($value, $left, $length, 'UTF-8'));

		$escape = static fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$ellipsis = $escape($options['ellipsis']);
		$html = $start ? $ellipsis : '';
		$tag = $options['tag'];
		if ($options['highlight']) {
			foreach ($ranges as [$from, $to]) {
				if ($to > $stop) {
					break;
				}
				$html .= $escape(substr($value, $start, $from - $start));
				$html .= "<$tag>" . $escape(substr($value, $from, $to - $from)) . "</$tag>";
				$start = $to;
			}
		}
		return $html . $escape(substr($value, $start, $stop - $start)) . ($stop < strlen($value) ? $ellipsis : '');
	}
}
