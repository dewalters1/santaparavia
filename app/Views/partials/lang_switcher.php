<?php
/**
 * app/Views/partials/lang_switcher.php
 *
 * Renders a compact language selector. Works in both the main layout footer
 * and the auth layout footer.
 *
 * Outputs a row of links: 🇬🇧 EN · 🇪🇸 ES · 🇫🇷 FR · 🇩🇪 DE · 🇮🇹 IT
 * The active locale is visually marked; switching is a simple GET redirect.
 */

use App\Helpers\LangHelper;

$currentLocale = LangHelper::getLocale();
$supported     = LangHelper::SUPPORTED;
$flags         = LangHelper::FLAGS;
?>
<p class="lang-switcher" aria-label="<?= __('lang.switch_label') ?>">
<?php foreach ($supported as $i => $loc): ?>
    <?php if ($i > 0): ?><span class="lang-sep">&nbsp;&middot;&nbsp;</span><?php endif; ?>
    <?php if ($loc === $currentLocale): ?>
        <span class="lang-item lang-item--active" aria-current="true">
            <?= $flags[$loc] ?>&nbsp;<?= strtoupper($loc) ?>
        </span>
    <?php else: ?>
        <a class="lang-item" href="/lang/<?= h($loc) ?>" hreflang="<?= h($loc) ?>">
            <?= $flags[$loc] ?>&nbsp;<?= strtoupper($loc) ?>
        </a>
    <?php endif; ?>
<?php endforeach; ?>
</p>
