<?php
$app_slug = 'driftlist';
$page_title = 'About Driftlist';
require_once __DIR__ . '/header.php';
?>

<main class="flex-grow">
    <section class="px-6 py-16 md:py-24 max-w-5xl mx-auto space-y-16">
        <div class="space-y-4">
            <span class="inline-block bg-brand-orange text-white text-xs font-black uppercase tracking-widest px-3 py-1">Joyful Friction &middot; Zero-Debt Routines</span>
            <h2 class="font-display font-black text-4xl md:text-6xl tracking-tighter uppercase leading-none">
                Kill the guilt of <span class="text-brand-orange">red overdue badges.</span>
            </h2>
            <p class="text-xl text-gray-700 font-medium max-w-3xl">
                Driftlist is a multi-tenant family and team task engine built on Cadence-Based Dynamic Decay—replacing rigid calendar deadlines with mathematically normalized urgency, floating recurrence resets, and daily energy-budget focus queues.
            </p>
        </div>

        <div class="bg-brand-dark text-brand-light p-8 md:p-10 messy-border space-y-4">
            <h3 class="text-xs font-black uppercase tracking-[0.2em] text-brand-orange">The Unscrapable Insight</h3>
            <p class="text-2xl md:text-3xl font-display font-bold leading-snug">
                &ldquo;Traditional to-do apps punish you for living life—miss a week and you come back to 47 red overdue badges that make you abandon the app. Floating cadences with power-law urgency normalization mean you simply do what matters most for the energy you have right now.&rdquo;
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
            <div class="bg-white p-6 messy-border space-y-3">
                <div class="text-brand-orange font-display font-black text-4xl">01</div>
                <h4 class="font-display font-bold text-xl uppercase">Power-Law Urgency &amp; Saturation</h4>
                <p class="text-gray-700 text-sm leading-relaxed">
                    Daily chores never drown out quarterly or annual maintenance, and a sigmoidal saturation cap prevents severely delayed tasks from creating list paralysis.
                </p>
            </div>

            <div class="bg-white p-6 messy-border-alt space-y-3">
                <div class="text-brand-orange font-display font-black text-4xl">02</div>
                <h4 class="font-display font-bold text-xl uppercase">Zero-Debt Floating Recurrence</h4>
                <p class="text-gray-700 text-sm leading-relaxed">
                    Completing a routine resets its next window from today—no stacked overdue copies. Includes early-completion grace periods, virtual snooze, and vacation soft resets.
                </p>
            </div>

            <div class="bg-white p-6 messy-border space-y-3">
                <div class="text-brand-orange font-display font-black text-4xl">03</div>
                <h4 class="font-display font-bold text-xl uppercase">Energy-Budget Focus Queues</h4>
                <p class="text-gray-700 text-sm leading-relaxed">
                    Pick your available energy (Low 15m, Medium 45m, High 90m) and Driftlist automatically curates the highest-leverage tasks that fit your window.
                </p>
            </div>

            <div class="bg-white p-6 messy-border-alt space-y-3">
                <div class="text-brand-orange font-display font-black text-4xl">04</div>
                <h4 class="font-display font-bold text-xl uppercase">Household Workspaces &amp; Streaks</h4>
                <p class="text-gray-700 text-sm leading-relaxed">
                    Create an isolated household workspace, invite family or teammates with an 8-character invite code, delegate tasks, and track 30-day contribution leaderboards and streaks.
                </p>
            </div>
        </div>

        <div class="pt-4 flex flex-wrap gap-4">
            <a href="/driftlist/" class="bg-brand-dark text-brand-light px-8 py-4 font-bold text-sm uppercase tracking-widest messy-border hover:bg-brand-orange transition-colors">
                Launch Driftlist &rarr;
            </a>
            <a href="/driftlist/manual.php" class="bg-white text-brand-dark px-8 py-4 font-bold text-sm uppercase tracking-widest messy-border-alt hover:bg-gray-100 transition-colors">
                Read User Manual
            </a>
            <a href="https://github.com/thescovells/driftlist" target="_blank" rel="noopener noreferrer" class="bg-white text-brand-dark px-8 py-4 font-bold text-sm uppercase tracking-widest border-2 border-brand-dark hover:bg-brand-dark hover:text-white transition-colors">
                View Source on GitHub
            </a>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/footer.php'; ?>
