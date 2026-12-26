<?php

declare(strict_types=1);

use Kirby\Http\Uri;

$query = $query ?? get('q');
$query = is_string($query) ? trim($query) : '';
$search = ($collection ?? $site)->contextsearchDetails($query, $options ?? []);
$total = $search->pages()->count();
$base = $page->url();
$number = filter_var(get('page'), FILTER_VALIDATE_INT) ?: 1;
$limit = max(1, (int)($limit ?? 20));
$items = $search->pages()->paginate([
	'limit' => $limit,
	'page' => max(1, min($number, (int)ceil($total / $limit))),
	'method' => 'query',
	'variable' => 'page',
	'url' => new Uri($base, ['query' => ['q' => $query]])
]);
$pagination = $items->pagination();
$excerpt = $excerpt ?? [];
$excerpt['field'] ??= $options['excerpt']['field'] ?? option('scottboms.contextsearch.excerpt.field');
if (isset($highlight)) {
	$excerpt['highlight'] = $highlight;
}
$label = static fn (string $key) => esc(t('contextsearch.' . $key));
?>
<form role="search" method="get" action="<?= esc($base, 'attr') ?>">
	<label>
		<?= $label('search') ?>
		<input type="search" name="q" value="<?= esc($query, 'attr') ?>">
	</label>
	<button type="submit"><?= $label('search') ?></button>
</form>

<?php if ($total === 0): ?>
	<p><?= $label($query === '' ? 'empty' : 'none') ?></p>
<?php else: ?>
	<p><?= $total === 1 ? $label('one') : str_replace('{count}', (string)$total, $label('many')) ?></p>
	<ol start="<?= $pagination->start() ?>">
		<?php foreach ($search->results($items) as $result): ?>
			<li>
				<a href="<?= esc($result->page()->url(), 'attr') ?>"><?= $result->titleHtml($excerpt) ?></a>
				<?php
				$field = $excerpt['field'] ?? $result->bestField();
				if ($excerpt['field'] === null && in_array($field, ['title', 'id'], true)) {
					$field = 'text';
				}
				$text = $result->excerpt(['field' => $field] + $excerpt);
				?>
				<?php if ($text !== ''): ?>
					<p><?= $text ?></p>
				<?php endif ?>
			</li>
		<?php endforeach ?>
	</ol>
	<?php if ($pagination->hasPages()): ?>
		<nav aria-label="<?= $label('pagination') ?>">
			<?php if ($pagination->hasPrevPage()): ?>
				<a rel="prev" href="<?= esc($pagination->prevPageUrl(), 'attr') ?>"><?= $label('previous') ?></a>
			<?php endif ?>
			<?php if ($pagination->hasNextPage()): ?>
				<a rel="next" href="<?= esc($pagination->nextPageUrl(), 'attr') ?>"><?= $label('next') ?></a>
			<?php endif ?>
		</nav>
	<?php endif ?>
<?php endif ?>
