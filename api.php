<?php
$app_slug = 'cadence';
$page_title = 'API Documentation - Cadence';
require_once __DIR__ . '/header.php';
?>

<main class="flex-grow">
    <section class="px-6 py-16 md:py-24 max-w-5xl mx-auto space-y-12">
        <div class="space-y-4">
            <span class="inline-block bg-brand-orange text-white text-xs font-black uppercase tracking-widest px-3 py-1">REST JSON API Reference</span>
            <h2 class="font-display font-black text-4xl md:text-6xl tracking-tighter uppercase leading-none">
                API Documentation
            </h2>
            <p class="text-lg text-gray-700 font-medium max-w-3xl">
                Cadence exposes a clean REST JSON API under <code class="bg-gray-200 px-2 py-0.5 text-sm">/cadence/api/*</code> routed through <code class="bg-gray-200 px-2 py-0.5 text-sm">public/index.php</code>.
            </p>
        </div>

        <div class="bg-brand-dark text-brand-light p-6 md:p-8 messy-border space-y-3">
            <h3 class="font-display font-black text-xl uppercase text-brand-orange">Authentication &amp; Isolation</h3>
            <ul class="space-y-2 text-sm text-gray-300 list-disc list-inside">
                <li><strong>Session Cookie:</strong> Scoped strictly to <code class="text-white">/cadence/</code> under <code class="text-white">cadence_session</code> (HttpOnly, SameSite=Lax).</li>
                <li><strong>Bearer Token:</strong> API clients may also pass <code class="text-white">Authorization: Bearer &lt;session_id&gt;</code>.</li>
                <li><strong>Database Prefix:</strong> All 8 tables are prefixed with <code class="text-white">cadence_</code>.</li>
            </ul>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white p-6 messy-border space-y-2">
                <h4 class="font-display font-black uppercase text-brand-orange">Auth &amp; Households</h4>
                <code class="block text-xs bg-gray-100 p-2">POST /cadence/api/auth/register|login|logout</code>
                <code class="block text-xs bg-gray-100 p-2">GET /cadence/api/auth/me &amp; /cadence/api/tenants</code>
                <p class="text-xs text-gray-600">User authentication, household workspace switching, and 8-character invite code generation/redemption.</p>
            </div>
            <div class="bg-white p-6 messy-border space-y-2">
                <h4 class="font-display font-black uppercase text-brand-orange">Tasks, Completions &amp; Analytics</h4>
                <code class="block text-xs bg-gray-100 p-2">GET|POST /cadence/api/tasks</code>
                <code class="block text-xs bg-gray-100 p-2">POST /cadence/api/tasks/{id}/complete|snooze|reset</code>
                <code class="block text-xs bg-gray-100 p-2">GET /cadence/api/analytics/summary</code>
                <p class="text-xs text-gray-600">Dynamic urgency-ranked tasks, completion logging, snoozes, soft resets, streaks, and 30-day household leaderboards.</p>
            </div>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/footer.php'; ?>
