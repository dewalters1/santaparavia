<?php
/**
 * app/Views/admin/known_issue_form.php
 * Variables: $issue (array|null), $action (string)
 */
$isEdit = $issue !== null;
$v = fn(string $k, mixed $default = '') => $issue[$k] ?? $default;
?>

<div class="admin-page-header">
    <h1 class="page-title"><?= $isEdit ? 'Edit Known Issue' : 'New Known Issue' ?></h1>
    <a href="/admin/known-issues" class="btn btn-outline btn-sm">← Back to List</a>
</div>

<div class="admin-card admin-card-narrow">
    <form method="POST" action="<?= h($action) ?>">
        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

        <div class="form-group">
            <label class="form-label" for="ki-title">
                Title <span class="form-required">*</span>
            </label>
            <input type="text" id="ki-title" name="title"
                   class="form-input"
                   value="<?= h($v('title')) ?>"
                   placeholder="Short headline shown to players"
                   required maxlength="200" autofocus>
            <span class="form-hint">Keep it concise — one sentence describing the problem.</span>
        </div>

        <div class="form-group">
            <label class="form-label" for="ki-desc">Description</label>
            <textarea id="ki-desc" name="description"
                      class="form-input"
                      rows="4"
                      placeholder="Optional: more detail, workaround, or ETA for a fix…"
                      maxlength="2000"
                      style="resize:vertical"><?= h($v('description')) ?></textarea>
            <span class="form-hint">Plain text. Shown below the title on the support page.</span>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="ki-severity">Severity</label>
                <select id="ki-severity" name="severity" class="form-input">
                    <?php foreach (['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'] as $val => $label): ?>
                        <option value="<?= $val ?>" <?= $v('severity', 'medium') === $val ? 'selected' : '' ?>>
                            <?= $label ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="form-hint">Controls the colour badge shown to players.</span>
            </div>

            <div class="form-group">
                <label class="form-label" for="ki-status">Status</label>
                <select id="ki-status" name="status" class="form-input">
                    <?php foreach (['open' => 'Open', 'investigating' => 'Investigating', 'resolved' => 'Resolved'] as $val => $label): ?>
                        <option value="<?= $val ?>" <?= $v('status', 'open') === $val ? 'selected' : '' ?>>
                            <?= $label ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="form-hint">Resolved issues are hidden from the public support page.</span>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="ki-sort">Display Order</label>
            <input type="number" id="ki-sort" name="sort_order"
                   class="form-input form-input-xs"
                   value="<?= (int)$v('sort_order', 0) ?>"
                   min="0" max="9999">
            <span class="form-hint">Lower numbers appear first. Use 0 for default order.</span>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <?= $isEdit ? '✓ Save Changes' : '+ Create Issue' ?>
            </button>
            <a href="/admin/known-issues" class="btn btn-outline">Cancel</a>
            <?php if ($isEdit): ?>
                <span style="margin-left:auto;font-size:.8rem;color:var(--ink-ghost);font-style:italic;">
                    ID #<?= (int)$issue['id'] ?>
                    &nbsp;·&nbsp; Created <?= \App\Helpers\ViewHelper::formatDate($issue['created_at'], 'M j, Y H:i') ?>
                </span>
            <?php endif; ?>
        </div>
    </form>
</div>
