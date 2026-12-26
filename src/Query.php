<?php

declare(strict_types=1);

namespace Scottboms\ContextSearch;

use Normalizer;

final class Query
{
	private const int MAX_BONUS = 3;
	private const string START = '(?<![\p{L}\p{M}\p{N}_])';
	private const string END = '(?![\p{L}\p{M}\p{N}_])';

	private array $patterns = [];
	private array $terms = [];

	public function __construct(string $query, private readonly array $options)
	{
		$query = trim($this->normalize($query));
		if ($query === '' || mb_strlen($query, 'UTF-8') < $options['minlength']) {
			return;
		}

		$mode = $options['mode'];
		$terms = in_array($mode, ['all', 'any'], true)
			? preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY)
			: [$query];
		$flags = $options['caseSensitive'] ? 'u' : 'iu';
		foreach ($terms ?: [] as $term) {
			$key = $options['caseSensitive'] ? $term : mb_strtolower($term, 'UTF-8');
			$literal = preg_quote($term, '~');
			$whole = self::START . $literal . self::END;
			$pattern = match ($mode) {
				'whole' => $whole,
				'prefix' => self::START . $literal,
				'exact' => '\A' . $literal . '\z',
				default => $literal
			};
			$this->terms[$key] = $term;
			$this->patterns[$key] = ["~$pattern~$flags", "~$whole~$flags"];
		}
	}

	public function isEmpty(): bool
	{
		return $this->patterns === [];
	}

	private function normalize(string $value, bool $trim = true): string
	{
		if ($this->options['ignoreAccents']) {
			$value = Normalizer::normalize($value, Normalizer::FORM_D) ?: $value;
			$value = preg_replace('/(?<=\p{Latin})\p{M}+/u', '', $value) ?? $value;
			$value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;
		}
		if ($this->options['normalizePunctuation']) {
			$value = strtr($value, [
				'‘' => "'", '’' => "'", 'ʼ' => "'", '“' => '"', '”' => '"',
				'‐' => '-', '‑' => '-', '–' => '-', '—' => '-', '−' => '-', '…' => '...'
			]);
		}
		if ($this->options['normalizeWhitespace']) {
			$value = preg_replace('/\s+/u', ' ', $value) ?? $value;
			if ($trim) {
				$value = trim($value);
			}
		}
		return $value;
	}

	public function score(array $fields, ?array &$info = null): ?float
	{
		$matched = [];
		$total = 0.0;
		$highest = -1;
		$hits = 0;
		foreach ($fields as $field => $values) {
			$best = [];
			$strongest = 0;
			foreach ($values as $original) {
				if ($original === '') {
					continue;
				}
				$value = $this->normalize($original);
				$itemScore = 0;
				foreach ($this->patterns as $key => [$pattern, $word]) {
					$points = self::points($value, $pattern, $word, $info !== null, $hits);
					if ($points > 0) {
						$best[$key] = max($best[$key] ?? 0, $points);
						$itemScore += $points;
					}
				}
				if ($info !== null && $itemScore > $strongest) {
					$strongest = $itemScore;
					$info['values'][$field] = $original;
				}
			}
			if (!$best) {
				continue;
			}
			$matched += $best;
			$weighted = array_sum($best) * ($this->options['score'][$field] ?? 1);
			$total += $weighted;
			if ($info !== null && $weighted > $highest) {
				$highest = $weighted;
				$info['best'] = (string)$field;
			}
		}
		if (!$matched || ($this->options['mode'] === 'all' && count($matched) !== count($this->patterns))) {
			return null;
		}
		if ($info !== null) {
			$info['hits'] = $hits;
			$info['terms'] = array_values(array_intersect_key($this->terms, $matched));
		}
		return $total;
	}

	/** Locate matches in the original text, even when normalization changes byte lengths. */
	public function ranges(string $original): array
	{
		$value = $this->normalize($original);
		$ranges = [];
		foreach ($this->patterns as [$pattern]) {
			preg_match_all($pattern, $value, $matches, PREG_OFFSET_CAPTURE);
			foreach ($matches[0] as [$text, $start]) {
				$ranges[] = [$start, $start + strlen($text)];
			}
		}
		sort($ranges);
		$merged = [];
		foreach ($ranges as [$start, $end]) {
			$last = array_key_last($merged);
			if ($last !== null && $start < $merged[$last][1]) {
				$merged[$last][1] = max($merged[$last][1], $end);
			} else {
				$merged[] = [$start, $end];
			}
		}
		if ($original === $value || !$merged) {
			return $merged;
		}

		// Walk graphemes only for excerpts whose source changed during normalization.
		$offset = $position = $index = 0;
		$start = null;
		$output = [];
		$unit = $this->options['normalizeWhitespace'] ? '/\G(?:\s+|\X)/u' : '/\G\X/u';
		while (isset($merged[$index]) && preg_match($unit, $original, $part, 0, $offset)) {
			$chunk = $this->normalize($part[0], false);
			$next = $offset + strlen($part[0]);
			if ($this->options['normalizeWhitespace'] && $position === 0 && trim($chunk) === '') {
				$offset = $next;
				continue;
			}
			$position += strlen($chunk);
			while (isset($merged[$index]) && $merged[$index][0] < $position) {
				$start ??= $offset;
				if ($merged[$index][1] > $position) {
					break;
				}
				$output[$start] = [$start, $next];
				$start = null;
				$index++;
			}
			$offset = $next;
		}
		return array_values($output);
	}

	private static function points(string $value, string $pattern, string $word, bool $details, int &$hits): int
	{
		if (!preg_match($pattern, $value, $match, PREG_OFFSET_CAPTURE)) {
			return 0;
		}

		[$text, $offset] = $match[0];
		$end = $offset + strlen($text);
		$hits++;
		if ($offset === 0 && $end === strlen($value)) {
			return 16;
		}

		$points = $offset === 0 ? 8 : (preg_match($word, $value) ? 4 : 2);
		if ($end === strlen($value)) {
			return $points;
		}
		if ($details) {
			$extra = preg_match_all($pattern, $value, offset: $end);
			$hits += $extra;
			return $points + min(self::MAX_BONUS, $extra);
		}
		// Ordinary searches stop counting once the repeat bonus is saturated.
		for ($bonus = 0; $bonus < self::MAX_BONUS; $bonus++) {
			if (!preg_match($pattern, $value, $match, PREG_OFFSET_CAPTURE, $end)) {
				break;
			}
			$end = $match[0][1] + strlen($match[0][0]);
		}
		return $points + $bonus;
	}
}
