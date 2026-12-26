<?php

declare(strict_types=1);

namespace Scottboms\ContextSearch;

use Kirby\Cms\Pages;

final readonly class Results
{
	/** @param array<string, Result> $matches */
	public function __construct(private Pages $pages, private array $matches)
	{
	}

	public function pages(): Pages
	{
		return $this->pages;
	}

	/** @return list<Result> */
	public function results(?Pages $subset = null): array
	{
		$items = [];
		foreach ($subset ?? $this->pages as $page) {
			if (isset($this->matches[$page->id()])) {
				$items[] = $this->matches[$page->id()];
			}
		}
		return $items;
	}
}
