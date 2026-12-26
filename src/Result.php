<?php

declare(strict_types=1);

namespace Scottboms\ContextSearch;

use Kirby\Cms\Page;

final readonly class Result
{
	public function __construct(
		private Page $page,
		private float $score,
		private array $info,
		private Query $query,
		private array $defaults
	) {
	}

	public function page(): Page
	{
		return $this->page;
	}

	public function score(): float
	{
		return $this->score;
	}

	public function hits(): int
	{
		return $this->info['hits'];
	}

	public function fields(): array
	{
		return array_keys($this->info['values']);
	}

	public function bestField(): string
	{
		return $this->info['best'];
	}

	public function terms(): array
	{
		return $this->info['terms'];
	}

	public function titleHtml(array $options = []): string
	{
		$title = VisibleText::extract((string)$this->page->title());
		$options = Options::excerpt($this->defaults, $options);
		if (!$options['highlight'] || ($this->info['values']['title'] ?? null) !== $title) {
			return htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}
		$options['length'] = max(1, mb_strlen($title, 'UTF-8'));
		return Excerpt::render($this->query, $title, $options);
	}

	public function excerpt(array $options = []): string
	{
		$options = Options::excerpt($this->defaults, $options);
		$value = $this->info['values'][$options['field'] ?? $this->bestField()] ?? '';
		return Excerpt::render($this->query, $value, $options);
	}
}
