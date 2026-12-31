<?php
/**
 * app/Views/partials/pagination.php
 *
 * Renders previous/next pagination links.
 * Requires $pagination array from ViewHelper::paginate().
 * Preserves all existing GET parameters except 'page'.
 */

if (!isset($pagination) || $pagination['totalPages'] <= 1) {
    return;
}

$queryParams = $_GET;
$basePath    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';

function buildPageUrl(string $basePath, array $params, int $page): string
{
    $params['page'] = $page;
    return $basePath . '?' . http_build_query($params);
}
?>

<nav class="pagination" aria-label="Pagination">
    <?php if ($pagination['hasPrev']): ?>
        <a href="<?= h(buildPageUrl($basePath, $queryParams, $pagination['currentPage'] - 1)) ?>"
           class="pagination-btn" aria-label="Previous page">← Prev</a>
    <?php else: ?>
        <span class="pagination-btn pagination-btn--disabled">← Prev</span>
    <?php endif; ?>

    <span class="pagination-info">
        Page <?= $pagination['currentPage'] ?> of <?= $pagination['totalPages'] ?>
        (<?= \App\Helpers\ViewHelper::number($pagination['totalItems']) ?> total)
    </span>

    <?php if ($pagination['hasNext']): ?>
        <a href="<?= h(buildPageUrl($basePath, $queryParams, $pagination['currentPage'] + 1)) ?>"
           class="pagination-btn" aria-label="Next page">Next →</a>
    <?php else: ?>
        <span class="pagination-btn pagination-btn--disabled">Next →</span>
    <?php endif; ?>
</nav>
