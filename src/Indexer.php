<?php

declare(strict_types=1);

namespace Scottboms\ContextSearch;

use Kirby\Cms\Page;
use Kirby\Content\Content;
use Kirby\Content\Field;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\Str;
use Stringable;

final class Indexer
{
	public static function includes(Page $page, array $options): bool
	{
		return (!$options['listedOnly'] || $page->isListed())
			&& (!$options['excludePages'] || !isset($options['excludePages'][Str::lower($page->id())]))
			&& (!$options['excludeTemplates'] || !isset($options['excludeTemplates'][Str::lower($page->intendedTemplate()->name())]))
			&& ($options['excludeIf'] === null || !$page->content()->get($options['excludeIf'])->toBool());
	}

	public static function fields(Page $page, array $options): array
	{
		$customIndexer = $options['customIndexer'];
		$data = $customIndexer === null ? $page->content()->toArray() : $customIndexer($page);
		if (!is_array($data)) {
			throw new InvalidArgumentException(message: 'The custom indexer must return an associative array');
		}

		$fields = [];
		if ($customIndexer === null && $options['fields']) {
			$data = array_intersect_key($data, $options['fields']);
		}
		$data['id'] ??= $page->id();
		foreach ($data as $key => $value) {
			if ($customIndexer !== null && (!is_string($key) || trim($key) === '')) {
				throw new InvalidArgumentException(message: 'The custom indexer must return named fields');
			}
			$name = Str::lower(trim((string)$key));
			if ($name === 'id' && isset($fields['id'])) {
				continue;
			}
			if (isset($options['excludeFields'][$name]) || ($options['fields'] && !isset($options['fields'][$name]))) {
				continue;
			}

			if ($customIndexer === null && $name !== 'id' && isset($options['index'][$name])) {
				[$type, $keys] = $options['index'][$name];
				$fields[$name] = self::extract($page->content()->get($name), $type, $keys, $options);
			} elseif (is_scalar($value) || $value instanceof Stringable) {
				$fields[$name] = [in_array($name, ['id', 'code'], true)
					? (string)$value
					: VisibleText::extract((string)$value)];
			} elseif ($customIndexer !== null && $value !== null) {
				throw new InvalidArgumentException(message: 'Indexed values must be scalar, stringable or null');
			}
		}
		return $fields;
	}

	private static function extract(Field $field, string $type, array $keys, array $options): array
	{
		if ($field->isEmpty()) {
			return [];
		}
		switch ($type) {
			case 'text':
			case 'textarea':
				return [VisibleText::extract((string)$field)];
			case 'writer':
				return [self::plain((string)$field)];
			case 'tags':
				return $field->split(',');
			case 'pages':
				$titles = [];
				foreach ($field->toPages() as $page) {
					if (self::includes($page, $options)) {
						$titles[] = VisibleText::extract((string)$page->title());
					}
				}
				return $titles;
			case 'object':
				return self::selected($field->toObject(), $keys);
		}

		$items = match ($type) {
			'blocks' => $field->toBlocks(),
			'layout' => $field->toLayouts()->toBlocks(),
			'structure' => $field->toStructure(),
			'files' => $field->toFiles()
		};
		$values = [];
		foreach ($items as $item) {
			array_push($values, ...self::selected($item->content(), $keys));
		}
		return $values;
	}

	private static function selected(Content $content, array $keys): array
	{
		$values = [];
		foreach ($keys as $key) {
			$value = $content->get($key)->value();
			if (is_scalar($value)) {
				$values[] = $key === 'code' ? (string)$value : self::plain((string)$value);
			}
		}
		return $values;
	}

	private static function plain(string $html): string
	{
		// strip_tags() alone leaves script and stylesheet contents searchable.
		$html = preg_replace('~<(script|style)(?=[\s/>]).*?(?:</\1\s*>|\z)~is', '', $html) ?? $html;
		$html = preg_replace('~(?:</(?:p|div|li|h[1-6]|blockquote|tr|td)|<br)\b[^>]*>~i', ' ', $html) ?? $html;
		return VisibleText::extract(trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	}
}
