<?php
// modules/admin/buildings.php
if (!isset($_SESSION['logged_in'])) {
    header('Location: ' . appBasePath() . '/login');
    exit();
}
requirePermission('buildings.manage');
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>Buildings & Flats - SecureGate</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 antialiased font-sans flex flex-col min-h-screen">
<?php $activeTab = 'buildings'; require_once __DIR__ . '/navbar.php'; ?>

<main class="flex-grow max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8 space-y-8">
    <div>
        <h1 class="text-2xl font-bold text-slate-900 font-serif">Buildings, Towers & Flats Registry</h1>
        <p class="text-sm text-slate-500 mt-1">Manage towers and flat configurations (flat types power automated billing & targeted notices).</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="space-y-6">
            <form onsubmit="event.preventDefault(); saveBuilding();" class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 id="b-form-title" class="font-bold text-base font-serif text-slate-900">Add Building / Tower</h2>
                    <button type="button" id="b-cancel-edit" onclick="resetBuildingForm()" class="hidden text-xs font-bold text-slate-500 hover:text-slate-800 cursor-pointer">Reset</button>
                </div>
                <input type="hidden" id="b_id" value="0">
                <input type="text" id="b_name" required placeholder="Building Name (e.g., Tower D)" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <input type="text" id="b_code" aria-label="Building Code" required placeholder="Code (e.g., D)" class="px-3 py-2 border border-slate-300 rounded-lg">
                    <input type="number" id="b_floors" aria-label="Total Floors" value="10" min="1" max="150" required placeholder="Floors" class="px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <label class="flex items-center gap-2 font-semibold text-slate-700"><input type="checkbox" id="b_active" checked> Active Building (accepts unit assignments)</label>
                <button type="submit" class="w-full py-2 bg-brand-900 hover:bg-brand-800 text-white font-bold rounded-lg cursor-pointer">Save Building</button>
            </form>

            <form onsubmit="event.preventDefault(); saveUnit();" class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 id="u-form-title" class="font-bold text-base font-serif text-slate-900">Add Flat / Unit</h2>
                    <button type="button" id="u-cancel-edit" onclick="resetUnitForm()" class="hidden text-xs font-bold text-slate-500 hover:text-slate-800 cursor-pointer">Reset</button>
                </div>
                <input type="hidden" id="u_id" value="0">
                <select id="u_building" aria-label="Select Building" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white"></select>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <input type="text" id="u_number" aria-label="Unit Number" required placeholder="Unit No (e.g., D-402)" class="px-3 py-2 border border-slate-300 rounded-lg">
                    <input type="number" id="u_floor" aria-label="Floor Number" value="1" min="0" max="150" required placeholder="Floor" class="px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <select id="u_type" aria-label="Flat Type" class="px-3 py-2 border border-slate-300 rounded-lg bg-white">
                        <option>1BHK</option><option selected>2BHK</option><option>3BHK</option><option>4BHK</option><option>Penthouse</option><option>Studio</option><option>Villa</option><option>Commercial</option>
                    </select>
                    <input type="number" id="u_sqft" aria-label="Area SqFt" value="1200" min="100" required placeholder="Area SqFt" class="px-3 py-2 border border-slate-300 rounded-lg">
                    <select id="u_status" aria-label="Unit Occupancy Status" class="px-3 py-2 border border-slate-300 rounded-lg bg-white">
                        <option value="Occupied">Occupied</option><option value="Vacant">Vacant</option><option value="Maintenance">Maintenance</option>
                    </select>
                </div>
                <button type="submit" class="w-full py-2 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-lg cursor-pointer">Save Flat / Unit</button>
            </form>
        </div>

        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="p-4 border-b border-slate-100 font-bold font-serif text-slate-900">Towers &amp; Blocks</div>
                <div id="buildings-grid" class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 text-xs"></div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="font-bold font-serif text-slate-900">Registered Flats (<span id="units-count-label">0</span>)</div>
                    <div class="flex flex-wrap gap-2 text-xs">
                        <select id="filter_building" onchange="applyUnitFilters()" aria-label="Filter by building" class="px-2.5 py-1.5 border border-slate-300 rounded-lg bg-white">
                            <option value="all">All Towers</option>
                        </select>
                        <select id="filter_floor" onchange="applyUnitFilters()" aria-label="Filter by floor" class="px-2.5 py-1.5 border border-slate-300 rounded-lg bg-white">
                            <option value="all">All Floors</option>
                        </select>
                        <input type="search" id="filter_unit_q" oninput="applyUnitFilters()" placeholder="Search unit..." class="px-2.5 py-1.5 border border-slate-300 rounded-lg bg-white w-32">
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <tr><th class="px-4 py-3">Unit</th><th class="px-4 py-3">Tower</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Area</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Actions</th></tr>
                        </thead>
                        <tbody id="units-tbody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
const csrf = <?php echo json_encode($csrfToken); ?>;
let allBuildings = [];
let allUnits = [];
document.addEventListener('DOMContentLoaded', loadBuildings);

async function loadBuildings() {
    const res = await fetch(appPath('/api/admin_manage_buildings.php'));
    const json = await res.json();
    if (!res.ok || json.status !== 'success') return;
    allBuildings = json.buildings || [];
    allUnits = json.units || [];

    const activeBlds = allBuildings.filter(b => Number(b.is_active) === 1);
    document.getElementById('u_building').innerHTML = activeBlds.map(b => `<option value="${Number(b.id)}">${escapeHtml(b.building_name)} (${escapeHtml(b.building_code)}) • Max ${Number(b.total_floors)} Flr</option>`).join('');

    const fb = document.getElementById('filter_building');
    const prevFb = fb.value;
    fb.innerHTML = '<option value="all">All Towers</option>' + allBuildings.map(b => `<option value="${Number(b.id)}">${escapeHtml(b.building_name)}</option>`).join('');
    if ([...fb.options].some(o => o.value === prevFb)) fb.value = prevFb;

    const floors = [...new Set(allUnits.map(u => Number(u.floor_number)))].sort((a, b) => a - b);
    const ff = document.getElementById('filter_floor');
    const prevFf = ff.value;
    ff.innerHTML = '<option value="all">All Floors</option>' + floors.map(f => `<option value="${f}">Floor ${f}</option>`).join('');
    if ([...ff.options].some(o => o.value === prevFf)) ff.value = prevFf;

    document.getElementById('buildings-grid').innerHTML = allBuildings.map(b => {
        const active = Number(b.is_active) === 1;
        return `
        <div class="p-3 rounded-lg border ${active ? 'bg-slate-50 border-slate-200' : 'bg-rose-50/40 border-rose-200'} space-y-2">
            <div class="flex items-start justify-between gap-2">
                <div class="font-bold text-slate-900">${escapeHtml(b.building_name)}</div>
                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold ${active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}">${active ? 'Active' : 'Inactive'}</span>
            </div>
            <div class="text-slate-500">Code: ${escapeHtml(b.building_code)} • Floors: ${Number(b.total_floors)}</div>
            <div class="flex items-center justify-between pt-1">
                <span class="text-brand-900 font-bold">${Number(b.unit_count)} Flats</span>
                <div class="flex gap-1.5">
                    <button type="button" onclick="editBuilding(${Number(b.id)})" class="px-2 py-0.5 bg-white border border-slate-300 rounded font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">Edit</button>
                    <button type="button" onclick="toggleBuildingStatus(${Number(b.id)}, ${active ? 0 : 1})" class="px-2 py-0.5 rounded font-bold cursor-pointer ${active ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200'}">${active ? 'Deactivate' : 'Activate'}</button>
                </div>
            </div>
        </div>`;
    }).join('');

    applyUnitFilters();
}

function applyUnitFilters() {
    const fb = document.getElementById('filter_building').value;
    const ff = document.getElementById('filter_floor').value;
    const q = document.getElementById('filter_unit_q').value.trim().toLowerCase();
    const filtered = allUnits.filter(u => {
        if (fb !== 'all' && Number(u.building_id) !== Number(fb)) return false;
        if (ff !== 'all' && Number(u.floor_number) !== Number(ff)) return false;
        if (q !== '' && !String(u.unit_number || '').toLowerCase().includes(q)) return false;
        return true;
    });
    document.getElementById('units-count-label').textContent = String(filtered.length);
    document.getElementById('units-tbody').innerHTML = filtered.length ? filtered.map(u => `
        <tr>
            <td class="px-4 py-2.5 font-bold text-slate-900">${escapeHtml(u.unit_number)}</td>
            <td class="px-4 py-2.5">${escapeHtml(u.building_name)} (Flr ${Number(u.floor_number)})</td>
            <td class="px-4 py-2.5"><span class="px-2 py-0.5 bg-blue-50 text-blue-800 rounded font-bold">${escapeHtml(u.flat_type)}</span></td>
            <td class="px-4 py-2.5">${Number(u.area_sqft)} sq.ft</td>
            <td class="px-4 py-2.5">${escapeHtml(u.status)}</td>
            <td class="px-4 py-2.5 text-right"><button type="button" onclick="editUnit(${Number(u.id)})" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 rounded font-bold text-slate-700 cursor-pointer">Edit</button></td>
        </tr>
    `).join('') : '<tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No flats match the selected filter.</td></tr>';
}

function editBuilding(id) {
    const b = allBuildings.find(x => Number(x.id) === Number(id));
    if (!b) return;
    document.getElementById('b_id').value = b.id;
    document.getElementById('b_name').value = b.building_name;
    document.getElementById('b_code').value = b.building_code;
    document.getElementById('b_floors').value = b.total_floors;
    document.getElementById('b_active').checked = Number(b.is_active) === 1;
    document.getElementById('b-form-title').textContent = 'Edit Building: ' + b.building_name;
    document.getElementById('b-cancel-edit').classList.remove('hidden');
}

function resetBuildingForm() {
    document.getElementById('b_id').value = 0;
    document.getElementById('b_name').value = '';
    document.getElementById('b_code').value = '';
    document.getElementById('b_floors').value = 10;
    document.getElementById('b_active').checked = true;
    document.getElementById('b-form-title').textContent = 'Add Building / Tower';
    document.getElementById('b-cancel-edit').classList.add('hidden');
}

async function toggleBuildingStatus(id, nextState) {
    const b = allBuildings.find(x => Number(x.id) === Number(id));
    if (!b) return;
    const res = await fetch(appPath('/api/admin_manage_buildings.php'), {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'save_building', id: b.id, building_name: b.building_name,
            building_code: b.building_code, total_floors: b.total_floors, is_active: nextState, csrf_token: csrf
        })
    });
    const j = await res.json();
    showToast(j.message || 'Done', res.ok ? 'success' : 'error');
    if (res.ok) loadBuildings();
}

function editUnit(id) {
    const u = allUnits.find(x => Number(x.id) === Number(id));
    if (!u) return;
    document.getElementById('u_id').value = u.id;
    document.getElementById('u_building').value = u.building_id;
    document.getElementById('u_number').value = u.unit_number;
    document.getElementById('u_floor').value = u.floor_number;
    document.getElementById('u_type').value = u.flat_type;
    document.getElementById('u_sqft').value = u.area_sqft;
    document.getElementById('u_status').value = u.status;
    document.getElementById('u-form-title').textContent = 'Edit Flat: ' + u.unit_number;
    document.getElementById('u-cancel-edit').classList.remove('hidden');
}

function resetUnitForm() {
    document.getElementById('u_id').value = 0;
    document.getElementById('u_number').value = '';
    document.getElementById('u_floor').value = 1;
    document.getElementById('u_type').value = '2BHK';
    document.getElementById('u_sqft').value = 1200;
    document.getElementById('u_status').value = 'Occupied';
    document.getElementById('u-form-title').textContent = 'Add Flat / Unit';
    document.getElementById('u-cancel-edit').classList.add('hidden');
}

async function saveBuilding() {
    const res = await fetch(appPath('/api/admin_manage_buildings.php'), {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'save_building', id: Number(document.getElementById('b_id').value || 0),
            building_name: document.getElementById('b_name').value, building_code: document.getElementById('b_code').value,
            total_floors: document.getElementById('b_floors').value, is_active: document.getElementById('b_active').checked ? 1 : 0, csrf_token: csrf
        })
    });
    const j = await res.json();
    showToast(j.message || 'Done', res.ok ? 'success' : 'error');
    if (res.ok) { resetBuildingForm(); loadBuildings(); }
}

async function saveUnit() {
    const res = await fetch(appPath('/api/admin_manage_buildings.php'), {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'save_unit', id: Number(document.getElementById('u_id').value || 0),
            building_id: document.getElementById('u_building').value,
            unit_number: document.getElementById('u_number').value, floor_number: document.getElementById('u_floor').value,
            flat_type: document.getElementById('u_type').value, area_sqft: document.getElementById('u_sqft').value,
            status: document.getElementById('u_status').value, csrf_token: csrf
        })
    });
    const j = await res.json();
    showToast(j.message || 'Done', res.ok ? 'success' : 'error');
    if (res.ok) { resetUnitForm(); loadBuildings(); }
}
</script>
</body>
</html>
