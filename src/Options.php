<?php

declare(strict_types=1);

namespace Scottboms\ContextSearch;

use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\Str;

final class Options
{
	public const array DEFAULTS = [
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
		'excerpt' => ['length' => 180, 'highlight' => true, 'tag' => 'mark', 'ellipsis' => '…', 'field' => null],
		'customIndexer' => null
	];

	public static function prepare(string|array $params, ?callable $customIndexer): array
	{
		if (is_string($params)) {
			$params = ['fields' => Str::split($params, '|')];
		}

		$config = App::instance()->option('scottboms.contextsearch', []);
		$options = array_replace(self::DEFAULTS, $config, $params);
		$options['customIndexer'] = $customIndexer ?? $options['customIndexer'];

		if ($options['customIndexer'] !== null && !is_callable($options['customIndexer'])) {
			throw new InvalidArgumentException(message: 'The custom indexer must be callable');
		}

		if (!is_int($options['minlength']) || $options['minlength'] < 0) {
			throw new InvalidArgumentException(message: 'The "minlength" option must be a non-negative integer');
		}

		if (!in_array($options['mode'], ['phrase', 'whole', 'exact', 'all', 'any', 'prefix'], true)) {
			throw new InvalidArgumentException(message: 'Invalid search mode');
		}
		foreach (['caseSensitive', 'ignoreAccents', 'normalizeWhitespace', 'normalizePunctuation', 'listedOnly'] as $key) {
			if (!is_bool($options[$key])) {
				throw new InvalidArgumentException(message: "The $key option must be boolean");
			}
		}
		if ($options['ignoreAccents'] && !class_exists(\Normalizer::class)) {
			throw new InvalidArgumentException(message: 'ignoreAccents requires PHP intl or a Normalizer polyfill');
		}
		foreach (['fields', 'excludeFields', 'excludePages', 'excludeTemplates'] as $key) {
			$options[$key] = self::names($options[$key], $key);
		}
		if ($options['excludeIf'] !== null) {
			$options['excludeIf'] = self::field($options['excludeIf']);
			$options['excludeFields'][$options['excludeIf']] = true;
		}
		$options['index'] = self::index($options['index']);

		// Override individual weights without replacing the rest of the score map.
		$score = self::DEFAULTS['score'];
		foreach ([$config, $params] as $source) {
			if (!array_key_exists('score', $source)) {
				continue;
			}
			if (!is_array($source['score'])) {
				throw new InvalidArgumentException(message: 'The "score" search option must be an array');
			}
			foreach ($source['score'] as $field => $weight) {
				if (!is_numeric($weight) || !is_finite((float)$weight) || $weight < 0) {
					throw new InvalidArgumentException(message: 'Search weights must be finite non-negative numbers');
				}
				$score[self::field($field)] = (float)$weight;
			}
		}
		$options['score'] = $score;

		$options['excerpt'] = self::excerpt($config['excerpt'] ?? [], $params['excerpt'] ?? []);
		return $options;
	}

	public static function excerpt(array $defaults, array $overrides): array
	{
		$options = array_replace(self::DEFAULTS['excerpt'], $defaults, $overrides);
		if (!is_int($options['length']) || $options['length'] < 1 ||
			!is_bool($options['highlight']) || !is_string($options['ellipsis']) ||
			!in_array($options['tag'], ['mark', 'strong', 'em', 'b', 'span'], true)) {
			throw new InvalidArgumentException(message: 'Invalid search excerpt options');
		}
		if ($options['field'] !== null) {
			$options['field'] = self::field($options['field']);
		}
		return $options;
	}

	private static function names(mixed $names, string $key): array
	{
		if (!is_array($names)) {
			throw new InvalidArgumentException(message: "The $key option must be an array");
		}
		$result = [];
		foreach ($names as $name) {
			$result[self::field($name)] = true;
		}
		return $result;
	}

	private static function index(mixed $index): array
	{
		if (!is_array($index)) {
			throw new InvalidArgumentException(message: 'The index option must be an array');
		}
		$result = [];
		foreach ($index as $name => $spec) {
			$name = self::field($name);
			$type = is_string($spec) ? $spec : ($spec['type'] ?? null);
			if (!in_array($type, ['text', 'textarea', 'writer', 'blocks', 'layout', 'structure', 'object', 'tags', 'pages', 'files'], true)) {
				throw new InvalidArgumentException(message: "Invalid index type for $name");
			}
			$defaults = match ($type) {
				'blocks', 'layout' => ['text', 'title', 'citation', 'caption', 'alt', 'code'],
				'files' => ['caption', 'description', 'alt'],
				default => []
			};
			$fields = self::names($spec['fields'] ?? $defaults, "index.$name.fields");
			if (!$fields && in_array($type, ['structure', 'object'], true)) {
				throw new InvalidArgumentException(message: "Specify index.$name.fields for $type");
			}
			$result[$name] = [$type, array_keys($fields)];
		}
		return $result;
	}

	private static function field(mixed $field): string
	{
		if (!is_string($field) || trim($field) === '') {
			throw new InvalidArgumentException(message: 'Search field names must be non-empty strings');
		}
		return Str::lower(trim($field));
	}
}
