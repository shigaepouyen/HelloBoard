<?php
/**
 * Template for the Guest List / Check-in view.
 *
 * Variables available:
 * - $currentCamp: array - Campaign configuration
 * - $participants: array - List of participants
 * - $slug: string - Campaign slug
 */

$type = $currentCamp['formType'] ?? 'Event';

$unitMap = [
    'Shop' => 'articles',
    'Checkout' => 'articles',
    'PaymentForm' => 'articles',
    'Event' => 'participants',
    'Membership' => 'adhérents',
    'Donation' => 'contributeurs',
    'Crowdfunding' => 'contributeurs'
];
$unit = $unitMap[$type] ?? 'inscrits';

$col1Map = [
    'Shop' => 'Acheteur',
    'Checkout' => 'Acheteur',
    'PaymentForm' => 'Acheteur',
    'Event' => 'Participant',
    'Membership' => 'Adhérent',
    'Donation' => 'Donateur',
    'Crowdfunding' => 'Donateur'
];
$col1Label = $col1Map[$type] ?? 'Inscription';

$col2Map = [
    'Shop' => 'Commande & Options',
    'Checkout' => 'Commande & Options',
    'PaymentForm' => 'Commande & Options',
    'Event' => 'Billets & Options',
    'Membership' => 'Adhésion & Options',
    'Donation' => 'Contribution',
    'Crowdfunding' => 'Contribution'
];
$col2Label = $col2Map[$type] ?? 'Détails';

$guestlistConfig = $currentCamp['guestlist'] ?? [
    'columns' => ['nom', 'prenom', 'formule', 'options'],
    'showCheckboxes' => true
];

$title = htmlspecialchars($currentCamp['title']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Check-in — <?= $title ?></title>
    <link rel="stylesheet" href="assets/lib/fontawesome-6.4.0/css/all.min.css">
    <style>
        @import url('assets/fonts/plus-jakarta-sans.css');

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        @media print {
            .no-print { display: none !important; }
            body { background: white !important; padding: 0 !important; }
            .print-container { width: 100% !important; max-width: none !important; box-shadow: none !important; border: none !important; padding: 0 !important; }
            table { border-collapse: collapse !important; width: 100% !important; }
            th, td { border: 1px solid #e2e8f0 !important; padding: 8px !important; }
            tr { page-break-inside: avoid !important; }
        }

        .checked-in {
            background-color: #f0fdf4 !important; /* emerald-50 */
            color: #94a3b8; /* slate-400 */
        }
        .checked-in .check-box {
            background-color: #10b981 !important; /* emerald-500 */
            border-color: transparent !important;
            color: white !important;
        }
        .checked-in .search-target span {
            text-decoration: line-through;
        }

        .uncheck-mode {
            background-color: #fef2f2 !important; /* red-50 */
            border-left: 4px solid #ef4444 !important; /* red-500 */
        }
        .uncheck-mode .check-box {
            background-color: #ef4444 !important;
            animation: pulse 1s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }

        /* Responsive adjustments for mobile/tablet check-in */
        @media (max-width: 640px) {
            .hide-mobile { display: none; }
        }
    </style>
    <link rel="stylesheet" href="assets/css/tailwind.css">
    <?= AdminAuth::headTags() ?>

</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">

    <div class="no-print sticky top-0 z-50 bg-slate-900 text-white p-3 md:p-4 shadow-lg">
        <div class="max-w-6xl mx-auto flex flex-col md:flex-row justify-between items-center gap-3 md:gap-4">
            <div class="flex items-center gap-4">
                <a href="admin.php" class="w-10 h-10 flex items-center justify-center bg-white/10 rounded-full hover:bg-white/20 transition">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
                <div>
                    <h1 class="text-sm font-black uppercase tracking-tighter"><?= $title ?></h1>
                    <div class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">
                        <span id="checked-count">0</span> / <span id="total-count"><?= count($participants) ?></span> <?= $unit ?> présents
                    </div>
                    <div id="pending-notice" class="text-[10px] text-orange-600 font-bold uppercase tracking-widest" role="status"></div>
                </div>
            </div>

            <div class="flex-1 w-full max-w-md">
                <div class="relative">
                    <i class="fa-solid fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-500"></i>
                    <input type="text" id="search" placeholder="Rechercher un nom, email..."
                           class="w-full bg-white/10 border border-white/10 rounded-2xl py-2 md:py-3 pl-12 pr-4 outline-none focus:bg-white/20 focus:border-blue-500 transition font-bold text-sm"
                           onkeyup="filterList()">
                </div>
            </div>

            <div class="flex gap-2 w-full md:w-auto">
                <a href="admin.php?action=export_csv&campaign=<?= $slug ?>" onclick="return btnDownloadLoading(this)" class="flex-1 md:flex-none justify-center bg-white/10 hover:bg-white/20 text-white px-4 py-2 md:px-6 md:py-3 rounded-2xl font-black uppercase text-[10px] tracking-widest transition flex items-center gap-2">
                    <i class="fa-solid fa-download"></i> CSV
                </a>
                <button onclick="printGuestList()" class="flex-1 md:flex-none justify-center bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 md:px-6 md:py-3 rounded-2xl font-black uppercase text-[10px] tracking-widest transition flex items-center gap-2">
                    <i class="fa-solid fa-print"></i> Imprimer
                </button>
            </div>
        </div>
    </div>

    <div class="max-w-6xl mx-auto p-4 md:p-8 print-container">
        <div class="bg-white rounded-[2rem] shadow-sm overflow-hidden print:shadow-none">
            <table class="w-full text-left border-collapse">
                <thead class="bg-slate-50 text-slate-400 uppercase text-[10px] font-black tracking-widest">
                    <tr>
                        <?php if($guestlistConfig['showCheckboxes']): ?>
                            <th class="px-2 py-4 md:p-4 w-12 md:w-16 text-center border-b border-slate-100">Check</th>
                        <?php endif; ?>

                        <?php if(in_array('nom', $guestlistConfig['columns']) || in_array('prenom', $guestlistConfig['columns'])): ?>
                            <th class="px-2 py-4 md:p-4 border-b border-slate-100"><?= $col1Label ?></th>
                        <?php endif; ?>

                        <?php if(in_array('formule', $guestlistConfig['columns']) || in_array('options', $guestlistConfig['columns'])): ?>
                            <th class="px-2 py-4 md:p-4 border-b border-slate-100"><?= $col2Label ?></th>
                        <?php endif; ?>

                        <?php if(in_array('email', $guestlistConfig['columns']) || in_array('phone', $guestlistConfig['columns']) || count($participants) > 0): ?>
                            <th class="px-2 py-4 md:p-4 border-b border-slate-100 hide-mobile">Contact</th>
                        <?php endif; ?>

                        <?php if(in_array('date', $guestlistConfig['columns'])): ?>
                            <th class="px-2 py-4 md:p-4 border-b border-slate-100 hide-mobile">Date</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody id="list-body">
                    <?php foreach($participants as $idx => $p):
                        $checkId = $p['ref'];
                    ?>
                        <tr class="border-b border-slate-50 hover:bg-slate-50/50 cursor-pointer transition group"
                            onclick="toggleCheck(this, '<?= $checkId ?>')"
                            data-check-id="<?= $checkId ?>">

                            <?php if($guestlistConfig['showCheckboxes']): ?>
                                <td class="px-2 py-3 md:p-4 w-12 md:w-16 text-center">
                                    <div class="w-7 h-7 md:w-8 md:h-8 border-2 border-slate-200 rounded-xl mx-auto check-box flex items-center justify-center text-transparent transition-all duration-300 group-hover:border-blue-300">
                                        <i class="fa-solid fa-check"></i>
                                    </div>
                                </td>
                            <?php endif; ?>

                            <?php if(in_array('nom', $guestlistConfig['columns']) || in_array('prenom', $guestlistConfig['columns'])): ?>
                                <td class="px-2 py-3 md:p-4 search-target">
                                    <div class="flex items-center gap-2">
                                        <div>
                                            <?php if(!empty($p['participant_names']) && count($p['participant_names']) > 1): ?>
                                                <?php foreach($p['participant_names'] as $uname): ?>
                                                    <span class="block font-black uppercase text-slate-800 leading-tight"><?= htmlspecialchars($uname) ?></span>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <?php if(in_array('nom', $guestlistConfig['columns'])): ?>
                                                    <span class="block font-black uppercase text-slate-800 leading-tight"><?= htmlspecialchars($p['nom']) ?></span>
                                                <?php endif; ?>
                                                <?php if(in_array('prenom', $guestlistConfig['columns'])): ?>
                                                    <span class="block text-sm text-slate-500 font-semibold leading-tight"><?= htmlspecialchars($p['prenom']) ?></span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                        <?php if($p['hasDonation']): ?>
                                            <span class="bg-rose-100 text-rose-600 text-[8px] font-black uppercase px-2 py-0.5 rounded-full flex items-center gap-1 shadow-sm whitespace-nowrap">
                                                <i class="fa-solid fa-heart"></i> Merci !
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            <?php endif; ?>

                            <?php if(in_array('formule', $guestlistConfig['columns']) || in_array('options', $guestlistConfig['columns'])): ?>
                                <td class="px-2 py-3 md:p-4">
                                    <div class="flex flex-wrap gap-1 mb-2">
                                        <?php foreach($p['main_items'] as $name => $qty): ?>
                                            <span class="inline-block px-2 py-1 bg-blue-50 text-blue-600 rounded-lg text-[10px] font-black uppercase border border-blue-100 transition-colors">
                                                <?= ($qty > 1 ? $qty.'x ' : '') . htmlspecialchars($name) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>

                                    <?php if(!empty($p['secondary_items']) || !empty($p['fields_map'])): ?>
                                        <div class="flex flex-col gap-1">
                                            <?php foreach($p['secondary_items'] as $name => $qty): ?>
                                                <div class="flex items-center gap-2 text-[9px] text-slate-400 font-bold uppercase italic">
                                                    <i class="fa-solid fa-plus text-[7px] opacity-50"></i>
                                                    <span><?= ($qty > 1 ? $qty.'x ' : '') . htmlspecialchars($name) ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                            <?php foreach($p['fields_map'] as $label => $value): ?>
                                                <div class="flex items-start gap-2 text-[9px] text-slate-400 italic leading-tight">
                                                    <i class="fa-solid fa-info-circle text-[7px] opacity-50 mt-1"></i>
                                                    <span><?= htmlspecialchars($label) ?>: <strong class="font-bold text-slate-600"><?= htmlspecialchars($value) ?></strong></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>

                            <?php if(in_array('email', $guestlistConfig['columns']) || in_array('phone', $guestlistConfig['columns']) || !empty($p['payer_name'])): ?>
                                <td class="px-2 py-3 md:p-4 hide-mobile">
                                    <?php if (!empty($p['payer_name'])): ?>
                                        <div class="text-[9px] font-black uppercase text-slate-400 mb-0.5">Acheteur</div>
                                        <div class="text-[10px] font-bold text-slate-700 mb-1"><?= htmlspecialchars($p['payer_name']) ?></div>
                                    <?php endif; ?>

                                    <?php if(in_array('email', $guestlistConfig['columns'])): ?>
                                        <div class="text-[10px] font-bold text-slate-500"><?= htmlspecialchars($p['email'] ?: '-') ?></div>
                                    <?php endif; ?>
                                    <?php if(in_array('phone', $guestlistConfig['columns'])): ?>
                                        <div class="text-[10px] text-slate-400 mt-1"><?= htmlspecialchars($p['phone'] ?: '-') ?></div>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>

                            <?php if(in_array('date', $guestlistConfig['columns'])): ?>
                                <td class="px-2 py-3 md:p-4 hide-mobile text-[10px] font-bold text-slate-300 italic text-right">
                                    <?= $p['date'] ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if(empty($participants)): ?>
                <div class="p-20 text-center">
                    <div class="w-20 h-20 bg-slate-100 rounded-full flex items-center justify-center mx-auto mb-4 text-slate-300 text-3xl">
                        <i class="fa-solid fa-users-slash"></i>
                    </div>
                    <p class="text-slate-400 font-bold italic">Aucun participant trouvé pour cette campagne.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function printGuestList() {
            const originalTitle = document.title;
            const now = new Date();
            const dateStr = now.toLocaleDateString('fr-FR').replace(/\//g, '-');
            const timeStr = now.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }).replace(':', 'h');
            const campaignTitle = <?= json_encode($currentCamp['title']) ?>;
            document.title = `Liste Presence - ${campaignTitle} - ${dateStr} ${timeStr}`;
            window.print();
            document.title = originalTitle;
        }

        function btnDownloadLoading(btn) {
            if (btn.dataset.loading === 'true') return false;
            btn.dataset.loading = 'true';
            const icon = btn.querySelector('i');
            if (icon) {
                const originalClass = icon.className;
                icon.className = 'fa-solid fa-circle-notch fa-spin';
                setTimeout(() => {
                    icon.className = originalClass;
                    delete btn.dataset.loading;
                }, 5000);
            }
            return true;
        }

        const storageKey = 'checkin_<?= $slug ?>';
        const campaignSlug = '<?= $slug ?>';
        let checkedCount = 0;
        let isSyncing = false;

        function filterList() {
            const query = document.getElementById('search').value.toLowerCase();
            const rows = document.querySelectorAll('#list-body tr');
            rows.forEach(row => {
                const text = row.innerText.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        }

        let uncheckTimeout = null;

        async function toggleCheck(row, id) {
            const isChecked = row.classList.contains('checked-in');

            if (isChecked) {
                // If it's already checked, we require a second click to uncheck
                if (!row.classList.contains('uncheck-mode')) {
                    // Reset any other row in uncheck mode
                    document.querySelectorAll('.uncheck-mode').forEach(r => r.classList.remove('uncheck-mode'));

                    row.classList.add('uncheck-mode');

                    if (uncheckTimeout) clearTimeout(uncheckTimeout);
                    uncheckTimeout = setTimeout(() => {
                        row.classList.remove('uncheck-mode');
                    }, 3000);
                    return;
                }
                row.classList.remove('uncheck-mode');
                row.classList.remove('checked-in');
            } else {
                row.classList.add('checked-in');
            }

            pending[id] = row.classList.contains('checked-in') ? 1 : 0;
            savePending();
            updateStats();
            await syncCheckins();
        }

        // Pointages faits ici et pas encore confirmés par le serveur. Gardés sur le
        // téléphone : une coupure de réseau ou un rechargement ne les perd pas.
        const pendingKey = storageKey + '_pending';
        let pending = JSON.parse(localStorage.getItem(pendingKey) || '{}');
        let syncAgain = false;

        function savePending() {
            localStorage.setItem(pendingKey, JSON.stringify(pending));
            const count = Object.keys(pending).length;
            const notice = document.getElementById('pending-notice');
            notice.innerText = count ? `${count} pointage(s) en attente d'envoi` : '';
        }

        async function syncCheckins() {
            if (isSyncing) { syncAgain = true; return; }
            isSyncing = true;
            const sent = { ...pending };
            const url = `admin.php?action=sync_checkins&campaign=${encodeURIComponent(campaignSlug)}`;
            try {
                let serverState;
                if (Object.keys(sent).length) {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ changes: sent })
                    });
                    const answer = await res.json();
                    if (!answer.success) throw new Error(answer.error);
                    serverState = answer.checkins;
                    // Une ligne retouchée pendant l'envoi reste en attente
                    for (const id in sent) if (pending[id] === sent[id]) delete pending[id];
                } else {
                    serverState = await (await fetch(url)).json();
                }
                showCheckins(serverState);
            } catch (e) {
                console.error("Synchronisation impossible, nouvel essai dans 10 secondes", e);
            }
            savePending();
            isSyncing = false;
            if (syncAgain) { syncAgain = false; await syncCheckins(); }
        }

        // Affiche l'état du serveur, complété par les pointages en attente
        function showCheckins(serverState) {
            const state = { ...serverState };
            for (const id in pending) {
                if (pending[id]) state[id] = 1; else delete state[id];
            }
            localStorage.setItem(storageKey, JSON.stringify(state));
            document.querySelectorAll('#list-body tr').forEach(row => {
                const present = !!state[row.getAttribute('data-check-id')];
                row.classList.toggle('checked-in', present);
                if (!present) row.classList.remove('uncheck-mode');
            });
            updateStats();
        }

        function updateStats() {
            const checked = document.querySelectorAll('.checked-in').length;
            document.getElementById('checked-count').innerText = checked;
        }

        // Initialize
        window.onload = async function() {
            // First load from local for instant feedback
            let localState = JSON.parse(localStorage.getItem(storageKey) || '{}');
            if (Array.isArray(localState)) localState = {}; // Safeguard
            showCheckins(localState);
            savePending();

            // Then sync with server
            await syncCheckins();

            // Periodically sync (every 10 seconds)
            setInterval(syncCheckins, 10000);
            window.addEventListener('online', syncCheckins);
        };
    </script>

</body>
</html>
