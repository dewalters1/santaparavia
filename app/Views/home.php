<?php
/**
 * app/Views/home.php
 * Public landing page. Rendered inside layouts/auth.php.
 */
?>

<style<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
/* Widen the auth card for the home page only */
.auth-wrapper { max-width: 600px; }

/* Tighten hero spacing */
.auth-confirm-icon { margin-bottom: 4px; }
.auth-card-intro   { margin-bottom: 4px; }

.home-features {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    text-align: center;
    margin-top: 32px;
}
.home-feature-icon  { font-size: 1.8rem; }
.home-feature-title { font-family: var(--font-sc, 'Georgia', serif); font-size: .75rem;
                      letter-spacing: .08em; color: var(--crimson, #8b1a1a);
                      margin-top: 6px; }
.home-feature-desc  { font-size: .8rem; color: var(--ink-ghost, #888);
                      font-style: italic; margin-top: 2px; }
</style>

<div class="auth-confirm" style="padding: 32px 0 16px;">
    <div class="auth-confirm-icon">⚔️</div>
    <h2 class="auth-card-title">Rule Your City-State</h2>
    <p class="auth-card-intro">
        The year is 1400. The Italian peninsula is a patchwork of proud city-states.
        You stand at the threshold of power &mdash; grain must be managed, taxes set,
        armies raised, and cathedrals built. Will you rise from humble <em>Sir</em>
        to the rank of <em>King</em>, or will plague, famine, and invasion
        bring your reign to ruin?
    </p>
</div>

<div class="fleuron">✦ &nbsp; ✦ &nbsp; ✦</div>

<div style="display:flex; flex-direction:column; gap:8px;">
    <a href="/register" class="btn btn-primary btn-lg btn-block">
        Begin Your Reign &mdash; Register
    </a>
    <a href="/login" class="btn btn-outline btn-lg btn-block">
        Return to Your City &mdash; Sign In
    </a>
</div>

<div class="home-features">
    <div>
        <div class="home-feature-icon">🌾</div>
        <div class="home-feature-title">Manage Grain</div>
        <div class="home-feature-desc">Buy, sell &amp; feed your serfs</div>
    </div>
    <div>
        <div class="home-feature-icon">⚜️</div>
        <div class="home-feature-title">Earn Titles</div>
        <div class="home-feature-desc">Rise from Sir to King</div>
    </div>
    <div>
        <div class="home-feature-icon">🗡️</div>
        <div class="home-feature-title">Repel Invasions</div>
        <div class="home-feature-desc">Keep your army strong</div>
    </div>
</div>

<div class="auth-footer" style="margin-top:32px;">
    1&ndash;6 players &nbsp;&middot;&nbsp; Human &amp; AI opponents &nbsp;&middot;&nbsp; Play at your own pace
    <br/>
    <a href="/how-to-play" style="font-size:.85rem; color:var(--ink-ghost); text-decoration:underline; text-align:center;">
        New to the game? Read the How to Play guide &rarr;
    </a>
</div>

<!--<div style="text-align:center; margin-top:16px;">-->
<!--    <a href="/how-to-play" style="font-size:.85rem; color:var(--ink-ghost); text-decoration:underline; text-align:center;">-->
<!--        New to the game? Read the How to Play guide &rarr;-->
<!--    </a>-->
<!--</div>-->
