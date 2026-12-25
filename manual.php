<?php
$app_slug = 'driftlist';
$page_title = 'User Manual - Driftlist';
require_once __DIR__ . '/header.php';
?>

<main class="flex-grow">
    <section class="px-6 py-16 md:py-24 max-w-5xl mx-auto space-y-12">
        <div class="space-y-4">
            <span class="inline-block bg-brand-dark text-brand-orange text-xs font-black uppercase tracking-widest px-3 py-1">Household &amp; Team Guide</span>
            <h2 class="font-display font-black text-4xl md:text-6xl tracking-tighter uppercase leading-none">
                User Manual
            </h2>
            <p class="text-xl text-gray-700 font-medium max-w-3xl">
                How to set up your household workspace, tune task cadences, and use Energy-Budget Focus Queues.
            </p>
        </div>

        <div class="bg-white p-8 messy-border space-y-4">
            <div class="flex items-center gap-4">
                <span class="bg-brand-orange text-white font-display font-black text-xl px-3 py-1">01</span>
                <h3 class="font-display font-black text-2xl uppercase">Create or Join a Household</h3>
            </div>
            <ul class="space-y-2.5 text-gray-700 text-sm leading-relaxed list-disc list-inside">
                <li><strong>Register &amp; Starter Pack:</strong> Open <a href="/driftlist/" class="text-brand-orange underline font-semibold">/driftlist/</a> and create an account with your household name—Driftlist seeds 10 starter routines across daily, weekly, monthly, quarterly, and annual cadences.</li>
                <li><strong>Invite Members:</strong> Generate an 8-character invite code in workspace settings so partners, roommates, or teammates can join your shared pool.</li>
            </ul>
        </div>

        <div class="bg-white p-8 messy-border-alt space-y-4">
            <div class="flex items-center gap-4">
                <span class="bg-brand-dark text-brand-orange font-display font-black text-xl px-3 py-1">02</span>
                <h3 class="font-display font-black text-2xl uppercase">Work the Dynamic Queue</h3>
            </div>
            <ul class="space-y-2.5 text-gray-700 text-sm leading-relaxed list-disc list-inside">
                <li><strong>One-Tap Complete + 6s Undo:</strong> Mark tasks done to reset their floating timer from today; accidentally tapped? Hit Undo within 6 seconds.</li>
                <li><strong>Pick Your Energy Level:</strong> Switch between Low (15m), Medium (45m), and High (90m) focus modes to see only the highest-priority tasks that fit your time and effort budget.</li>
                <li><strong>Snooze or Soft Reset:</strong> Temporarily snooze a task or soft-reset after travel without logging fake completions.</li>
            </ul>
        </div>

        <div class="pt-4 flex flex-wrap gap-4">
            <a href="/driftlist/" class="bg-brand-dark text-brand-light px-8 py-4 font-bold text-sm uppercase tracking-widest messy-border hover:bg-brand-orange transition-colors">
                Open Driftlist &rarr;
            </a>
            <a href="/driftlist/api.php" class="bg-white text-brand-dark px-8 py-4 font-bold text-sm uppercase tracking-widest messy-border-alt hover:bg-gray-100 transition-colors">
                API Docs
            </a>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/footer.php'; ?>
