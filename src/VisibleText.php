<?php

declare(strict_types=1);

namespace Scottboms\ContextSearch;

use Kirby\Text\KirbyTag;
use Kirby\Text\Markdown;

final class VisibleText
{
	// Skip code spans and fenced code. Match balanced parentheses in labels and URLs.
	private const string TAGS = <<<'REGEX'
	~
		(?<code>\x60+|\x7e{3,}).*?\k<code>(*SKIP)(*F)
		|
		(?<![\]\\]) (?=\((?<name>[a-z0-9_-]+):)
		(?<tag> \( (?: [^()]++ | (?&tag) )*+ \) )
	~isx
	REGEX;

	public static function extract(string $text): string
	{
		$source = $text;
		if (str_contains($text, '(') && str_contains($text, ':')) {
			$text = preg_replace_callback(self::TAGS, self::label(...), $text) ?? $text;
		}

		// Don't run a Markdown parser on ordinary prose, numbers or identifiers.
		if (preg_match('/[*\x60\[]|_.+_|~~|^\h*(?:#|>|[-+]\h|\d+[.)]\h|[-=]{2,})/m', $text)) {
			// Treat raw HTML as literal here. Rich fields already had HTML extracted.
			$html = (new Markdown(['safe' => true]))->parse($text);
			$text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
		if ($source === $text) {
			return $text;
		}
		return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
	}

	private static function label(array $match): string
	{
		$name = strtolower($match['name']);
		if (!isset(KirbyTag::$types[$name]) && !isset(KirbyTag::$aliases[$name])) {
			return $match[0];
		}

		// Parse attributes without executing plugin callbacks or fetching embeds.
		// Resolve nested labels first so their attributes don't become outer attributes.
		$source = $match[0];
		if (str_contains(substr($source, 1), '(')) {
			$inner = substr($source, 1, -1);
			$source = '(' . (preg_replace_callback(self::TAGS, self::label(...), $inner) ?? $inner) . ')';
		}
		$tag = KirbyTag::parse($source);
		foreach (['text', 'caption', 'label'] as $key) {
			$value = $tag->attr($key);
			if (is_string($value) && $value !== '') {
				return $value;
			}
		}
		return match ($tag->type) {
			'link', 'file' => preg_match('~^(?:file|page)://~i', (string)$tag->value) ? '' : (string)$tag->value,
			'email', 'tel' => (string)$tag->value,
			default => ''
		};
	}
}
