<?php
/**
 * app/Views/how_to_play.php
 * How to Play guide. Rendered inside layouts/main.php.
 */
?>

<style<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>

/* ── How-to-play page layout ─────────────────────────────────────────── */
.htp-lead {
    font-size: 1.05rem;
    color: var(--ink-faded, #5a4a3a);
    font-style: italic;
    line-height: 1.7;
    margin-bottom: var(--sp-xl, 2rem);
    max-width: 68ch;
}

/* Stat grid used in the Starting Resources table */
.htp-stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
    gap: 12px;
    margin: var(--sp-lg, 1.5rem) 0;
}
.htp-stat-box {
    background: var(--vellum, #f5f0e8);
    border: var(--border-rule, 1px solid #c8b89a);
    border-radius: var(--radius-md, 6px);
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 4px;
}
.htp-stat-icon  { font-size: 1.6rem; line-height: 1; }
.htp-stat-value { font-family: var(--font-display, 'Uncial Antiqua', serif);
                  font-size: 1.15rem; color: var(--crimson, #8b1a1a); }
.htp-stat-label { font-family: var(--font-sc, 'Georgia', serif);
                  font-size: .65rem; letter-spacing: .08em;
                  text-transform: uppercase; color: var(--ink-ghost, #888); }

/* Phase cards */
.htp-phase-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 16px;
    margin: var(--sp-lg, 1.5rem) 0;
}
.htp-phase-card {
    background: var(--vellum, #f5f0e8);
    border: var(--border-rule, 1px solid #c8b89a);
    border-radius: var(--radius-md, 6px);
    padding: 18px 20px;
    position: relative;
}
.htp-phase-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    border-radius: var(--radius-md, 6px) var(--radius-md, 6px) 0 0;
    background: linear-gradient(90deg, var(--gold, #c8a84b) 0%, var(--crimson, #8b1a1a) 100%);
}
.htp-phase-title {
    font-family: var(--font-sc, 'Georgia', serif);
    font-size: .8rem;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: var(--crimson, #8b1a1a);
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.htp-phase-icon { font-size: 1.2rem; }
.htp-phase-card p {
    font-size: .88rem;
    line-height: 1.6;
    color: var(--ink-faded, #5a4a3a);
    margin: 0;
}
.htp-phase-card ul {
    margin: 8px 0 0 0;
    padding-left: 18px;
    font-size: .85rem;
    color: var(--ink-faded, #5a4a3a);
    line-height: 1.7;
}

/* Title ladder */
.htp-title-ladder {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin: var(--sp-lg, 1.5rem) 0;
}
.htp-title-rung {
    display: flex;
    align-items: center;
    gap: 14px;
    background: var(--vellum, #f5f0e8);
    border: var(--border-rule, 1px solid #c8b89a);
    border-radius: var(--radius-md, 6px);
    padding: 10px 16px;
}
.htp-title-rung.htp-title-win {
    border-color: var(--gold, #c8a84b);
    background: #fdf8ed;
}
.htp-title-icon  { font-size: 1.3rem; flex-shrink: 0; width: 28px; text-align: center; }
.htp-title-name  { font-family: var(--font-sc, 'Georgia', serif); font-size: 1rem;
                   color: var(--crimson, #8b1a1a); min-width: 200px; }
.htp-title-req   { font-size: .95rem; color: var(--ink-ghost, #888); font-style: italic; flex: 1; }

/* Tips grid */
.htp-tips-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 14px;
    margin: var(--sp-lg, 1.5rem) 0;
}
.htp-tip {
    background: var(--vellum, #f5f0e8);
    border-left: 3px solid var(--gold, #c8a84b);
    border-radius: 0 var(--radius-md, 6px) var(--radius-md, 6px) 0;
    padding: 12px 16px;
    font-size: .86rem;
    color: var(--ink-faded, #5a4a3a);
    line-height: 1.6;
}
.htp-tip strong {
    display: block;
    font-family: var(--font-sc, 'Georgia', serif);
    font-size: .72rem;
    letter-spacing: .07em;
    text-transform: uppercase;
    color: var(--crimson, #8b1a1a);
    margin-bottom: 4px;
}

/* Threat callout boxes */
.htp-threat {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    background: var(--vellum, #f5f0e8);
    border: var(--border-rule, 1px solid #c8b89a);
    border-left: 4px solid var(--crimson, #8b1a1a);
    border-radius: 0 var(--radius-md, 6px) var(--radius-md, 6px) 0;
    padding: 14px 18px;
    margin-bottom: 12px;
}
.htp-threat-icon { font-size: 1.4rem; flex-shrink: 0; margin-top: 2px; }
.htp-threat-body { flex: 1; }
.htp-threat-body strong {
    font-family: var(--font-sc, 'Georgia', serif);
    font-size: .8rem;
    letter-spacing: .08em;
    text-transform: uppercase;
    color: var(--crimson, #8b1a1a);
    display: block;
    margin-bottom: 4px;
}
.htp-threat-body p { font-size: .87rem; color: var(--ink-faded, #5a4a3a);
                     line-height: 1.6; margin: 0; }

/* CTA footer */
.htp-cta {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: var(--sp-xl, 2rem);
    padding-top: var(--sp-xl, 2rem);
    border-top: 1px solid var(--vellum-crease, #d4c4a8);
    align-items: center;
}
</style>

<!-- ── Page header ──────────────────────────────────────────────────────── -->
<h1 class="page-title">How to Play</h1>
<p class="page-subtitle">A guide to ruling your Italian city-state in the 15th century</p>

<p class="htp-lead">
    Santa Paravia and Fiumaccio casts you as the ruler of one of six rival Italian city-states
    in the year 1400. Your goal is to grow your treasury, expand your population, build grand
    structures, and ultimately earn the title of <strong>King</strong> or <strong>Queen</strong>
    before your rivals — or before old age claims you.
</p>

<!-- ── Overview ────────────────────────────────────────────────────────── -->
<h2 class="section-title">The Basics</h2>

<p style="font-size:.93rem; color:var(--ink-faded); line-height:1.75; margin-bottom:var(--sp-lg);">
    The game is played in <strong>turns</strong>. Each turn represents one year.
    Up to six players take turns in sequence — any empty seats are filled by the computer.
    On your turn you make decisions across three phases: <em>Harvest</em>, <em>Taxes</em>, and
    <em>Public Works</em>. Once every player has taken their turn, the year ends and the
    consequences of everyone's decisions are revealed.
</p>

<p style="font-size:.93rem; color:var(--ink-faded); line-height:1.75; margin-bottom:var(--sp-xl);">
    Your ruler has a <strong>natural lifespan</strong> — randomly set somewhere between 21 and
    55 years of reign (year of death between 1421 and 1455). If time runs out before you reach
    the top title, your reign ends. Plan accordingly.
</p>

<!-- ── Starting resources ──────────────────────────────────────────────── -->
<h2 class="section-title">Starting Resources</h2>
<p style="font-size:.88rem; color:var(--ink-faded); margin-bottom: 4px;">
    Every ruler begins with identical resources:
</p>

<div class="htp-stat-grid">
    <div class="htp-stat-box">
        <div class="htp-stat-icon">💰</div>
        <div class="htp-stat-value">1,000</div>
        <div class="htp-stat-label">Florins</div>
    </div>
    <div class="htp-stat-box">
        <div class="htp-stat-icon">🌾</div>
        <div class="htp-stat-value">5,000</div>
        <div class="htp-stat-label">Steres of Grain</div>
    </div>
    <div class="htp-stat-box">
        <div class="htp-stat-icon">🏕️</div>
        <div class="htp-stat-value">10,000 ha</div>
        <div class="htp-stat-label">Land</div>
    </div>
    <div class="htp-stat-box">
        <div class="htp-stat-icon">👨‍👩‍👦</div>
        <div class="htp-stat-value">2,000</div>
        <div class="htp-stat-label">Serfs</div>
    </div>
    <div class="htp-stat-box">
        <div class="htp-stat-icon">⚔️</div>
        <div class="htp-stat-value">25</div>
        <div class="htp-stat-label">Soldiers</div>
    </div>
    <div class="htp-stat-box">
        <div class="htp-stat-icon">📅</div>
        <div class="htp-stat-value">1400</div>
        <div class="htp-stat-label">Starting Year</div>
    </div>
</div>

<!-- ── Turn phases ─────────────────────────────────────────────────────── -->
<h2 class="section-title">Your Turn: Three Phases</h2>
<p style="font-size:.88rem; color:var(--ink-faded); margin-bottom: 8px;">
    Each of your turns is divided into three phases. You must complete them in order.
</p>

<div class="htp-phase-grid">

    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">🌾</span> Phase 1 — Harvest</div>
        <p>Manage your grain supply and land holdings for the coming year.</p>
        <ul>
            <li><strong>Buy or sell grain</strong> at the current market price (one transaction each per year).</li>
            <li><strong>Buy or sell land</strong> at a price that reflects current grain production and unemployment (one transaction per year).</li>
            <li><strong>Set your grain release</strong> — how much grain to distribute to your population. At least 20% must be released; at least 10% must be kept in reserve as seed grain. More grain fed to your people keeps them happy and attracts migrants; too little causes starvation and flight.</li>
        </ul>
    </div>

    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">⚖️</span> Phase 2 — Taxes</div>
        <p>Set the rates that will fill your treasury — but tax too heavily and your economy suffers.</p>
        <ul>
            <li><strong>Customs Duty</strong> (0–100%) — levied on noble and merchant trade.</li>
            <li><strong>Sales Tax</strong> (0–100%) — levied on merchant activity.</li>
            <li><strong>Income Tax</strong> (0–25%) — levied across the whole economy.</li>
            <li><strong>Justice Level</strong> — Very Fair attracts migrants and boosts trade; Harsh and Outrageous collect fines but drive people away and are a barrier to promotion.</li>
        </ul>
        <p style="margin-top:8px;">The game shows you a live tax preview as you adjust rates, so you can find the sweet spot before confirming.</p>
    </div>

    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">🏰</span> Phase 3 — Public Works</div>
        <p>Invest your florins in buildings and soldiers that unlock future promotions.</p>
        <ul>
            <li><strong>Markets</strong> — generate rent income each year.</li>
            <li><strong>Woolen Mills</strong> — generate profit and reduce serf unemployment.</li>
            <li><strong>Palace</strong> — must be upgraded to the next level before each promotion.</li>
            <li><strong>Cathedral</strong> — must be upgraded to the next level before each promotion.</li>
            <li><strong>Platoons of Soldiers</strong> — each platoon adds soldiers from your serf pool. Essential for defence and promotion requirements.</li>
        </ul>
    </div>

</div>

<!-- ── Year end ─────────────────────────────────────────────────────────── -->
<h2 class="section-title">End of Year</h2>
<p style="font-size:.88rem; color:var(--ink-faded); line-height:1.75; margin-bottom:var(--sp-md);">
    After all players have taken their turns, the game engine resolves the year automatically:
</p>

<div class="htp-phase-grid" style="grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));">
    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">🐀</span> Rats</div>
        <p>Up to 50% of your stored grain is eaten by rats before harvest. Keep this in mind when deciding how much grain to hold in reserve.</p>
    </div>
    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">☀️</span> Weather &amp; Harvest</div>
        <p>The weather roll (0–8) affects grain yield per hectare and shifts market prices for grain and land. A lucky harvest can transform your finances; a drought can ruin you.</p>
    </div>
    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">💰</span> Tax Collection</div>
        <p>Revenue from customs, sales tax, income tax, fines, market rents, and woolen mill profits is added to your treasury.</p>
    </div>
    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">☠️</span> Plague</div>
        <p>If your grain supply falls below 60% of demand there is a chance of plague, which can kill 10–50% of every class of your population. A universal plague can strike all states simultaneously.</p>
    </div>
    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">👶</span> Population</div>
        <p>Serfs are born, migrate in or out, and die each year based on food supply, justice level, taxes, and weather. Merchants and clergy grow as your economy and church develop.</p>
    </div>
    <div class="htp-phase-card">
        <div class="htp-phase-title"><span class="htp-phase-icon">⚜️</span> Promotion Check</div>
        <p>At the start of each year, the game checks whether any player qualifies for a title promotion. Meet all the requirements and you move up the ladder automatically.</p>
    </div>
</div>

<!-- ── Title ladder ────────────────────────────────────────────────────── -->
<h2 class="section-title">The Title Ladder</h2>
<p style="font-size:.88rem; color:var(--ink-faded); margin-bottom: 8px;">
    Rise through eight levels of nobility. To be promoted you must have at least 1 soldier per
    500 ha of land, total taxes below 50%, justice no worse than Harsh, and grain demand fully
    met &mdash; plus the specific requirements below.
    <strong>You cannot build your palace or cathedral beyond the level required for your next
    title until you are promoted.</strong>
</p>

<div class="htp-title-ladder">
    <div class="htp-title-rung">
        <div class="htp-title-icon">&#127894;&#65039;</div>
        <div class="htp-title-name">Sir / Lady <em style="font-size:.75rem; color:var(--ink-ghost)">(Starting title)</em></div>
        <div class="htp-title-req">No special requirements &mdash; every ruler begins here.</div>
    </div>
    <div class="htp-title-rung">
        <div class="htp-title-icon">&#127877;</div>
        <div class="htp-title-name">Baron / Baroness</div>
        <div class="htp-title-req">2,250+ serfs &middot; 1,500+ fl treasury &middot; 10,000+ ha land &middot; Palace &amp; cathedral level 1.</div>
    </div>
    <div class="htp-title-rung">
        <div class="htp-title-icon">&#127895;&#65039;</div>
        <div class="htp-title-name">Count / Countess</div>
        <div class="htp-title-req">2,500+ serfs &middot; 3,000+ fl treasury &middot; 12,000+ ha land &middot; Palace &amp; cathedral level 2.</div>
    </div>
    <div class="htp-title-rung">
        <div class="htp-title-icon">&#9884;&#65039;</div>
        <div class="htp-title-name">Marquis / Marquise</div>
        <div class="htp-title-req">2,750+ serfs &middot; 5,000+ fl treasury &middot; 15,000+ ha land &middot; Palace &amp; cathedral level 3.</div>
    </div>
    <div class="htp-title-rung">
        <div class="htp-title-icon">&#129413;</div>
        <div class="htp-title-name">Duke / Duchess</div>
        <div class="htp-title-req">3,000+ serfs &middot; 9,000+ fl treasury &middot; 20,000+ ha land &middot; Palace &amp; cathedral level 4.</div>
    </div>
    <div class="htp-title-rung">
        <div class="htp-title-icon">&#11088;</div>
        <div class="htp-title-name">Grand Duke / Grand Duchess</div>
        <div class="htp-title-req">4,000+ serfs &middot; 15,000+ fl treasury &middot; 25,000+ ha land &middot; Palace &amp; cathedral level 5.</div>
    </div>
    <div class="htp-title-rung">
        <div class="htp-title-icon">&#128081;</div>
        <div class="htp-title-name">Prince / Princess</div>
        <div class="htp-title-req">5,000+ serfs &middot; 35,000+ fl treasury &middot; 30,000+ ha land &middot; Palace &amp; cathedral level 6.</div>
    </div>
    <div class="htp-title-rung htp-title-win">
        <div class="htp-title-icon">&#127942;</div>
        <div class="htp-title-name"><strong>King / Queen</strong></div>
        <div class="htp-title-req">7,500+ serfs &middot; 75,000+ fl treasury &middot; 50,000+ ha land &middot; Palace &amp; cathedral level 7. <strong>First to reach this wins the game.</strong></div>
    </div>
</div>

<!-- ── Threats ─────────────────────────────────────────────────────────── -->
<h2 class="section-title">Threats to Your Reign</h2>

<div class="htp-threat">
    <div class="htp-threat-icon">💸</div>
    <div class="htp-threat-body">
        <strong>Bankruptcy</strong>
        <p>If your treasury falls below −10,000 florins multiplied by your title level, you are bankrupt and eliminated. Keep an eye on your spending, especially on soldiers and buildings.</p>
    </div>
</div>

<div class="htp-threat">
    <div class="htp-threat-icon">⚔️</div>
    <div class="htp-threat-body">
        <strong>Invasion</strong>
        <p>If you have fewer than one soldier for every three serfs <em>and</em> your treasury is empty, your strongest neighbour may invade and conquer you. Always maintain a proportionate army.</p>
    </div>
</div>

<div class="htp-threat">
    <div class="htp-threat-icon">💀</div>
    <div class="htp-threat-body">
        <strong>Natural Death</strong>
        <p>Your ruler's lifespan is fixed at the start of the game — somewhere between 21 and 55 years of reign. When their time is up, they die and are eliminated, regardless of how wealthy they are. Higher titles extend life expectancy, so climbing quickly pays off.</p>
    </div>
</div>

<div class="htp-threat">
    <div class="htp-threat-icon">🐀</div>
    <div class="htp-threat-body">
        <strong>Famine</strong>
        <p>Failing to release enough grain causes starvation, triggering mass migration out of your state. Starving serfs are also far more susceptible to plague. Always keep enough grain in reserve to cover at least one bad harvest.</p>
    </div>
</div>

<!-- ── Tips ────────────────────────────────────────────────────────────── -->
<h2 class="section-title">Beginner Tips</h2>

<div class="htp-tips-grid">
    <div class="htp-tip">
        <strong>Grain is your foundation</strong>
        Keep reserves high enough to survive a bad harvest (low weather roll). Releasing a bit more grain than demanded grows your serf population quickly.
    </div>
    <div class="htp-tip">
        <strong>Build markets early</strong>
        Markets generate reliable annual rent income. Even a small number of markets compounds significantly over many turns.
    </div>
    <div class="htp-tip">
        <strong>Mills reduce unemployment</strong>
        Idle serfs are a wasted resource. Woolen mills absorb surplus labour, generate profit, and lower land prices — buy them before buying more land.
    </div>
    <div class="htp-tip">
        <strong>Don't overtax</strong>
        Total taxes above 50% reduce your tax base and block promotion. Stay under 50% combined and watch your tax preview to find the efficient rate.
    </div>
    <div class="htp-tip">
        <strong>Very Fair Justice pays off</strong>
        It costs a little in lost fines, but Very Fair Justice attracts migrants, boosts mill profits, and is required for the fastest path to promotion.
    </div>
    <div class="htp-tip">
        <strong>Keep soldiers proportionate</strong>
        You need at least 1 soldier per 500 ha for promotion, and 1 per 3 serfs to avoid invasion risk. Don't buy land faster than you can defend it.
    </div>
    <div class="htp-tip">
        <strong>Time your buildings</strong>
        You cannot build your palace or cathedral to the next level until you are promoted. Plan building expenditure for just before a promotion push, not years in advance.
    </div>
    <div class="htp-tip">
        <strong>Watch your lifespan</strong>
        Your ruler's death year is fixed. If you are still a Baron at year 1440, start sacrificing efficiency for speed — push for promotions even at some economic cost.
    </div>
</div>

<span class="fleuron"></span>

<!-- ── CTA ─────────────────────────────────────────────────────────────── -->
<div class="htp-cta">
    <?php if (!empty($currentUserId)): ?>
        <a href="/game/new" class="btn btn-primary">Start a Game</a>
        <a href="/dashboard" class="btn btn-outline">Back to Dashboard</a>
    <?php else: ?>
        <a href="/register" class="btn btn-primary">Register &amp; Play</a>
        <a href="/login" class="btn btn-outline">Sign In</a>
    <?php endif; ?>
</div>
