<?php
// modules/admin/documents.php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/saas_guard.php';
requirePermission('documents.manage');
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>Digital Society Office &amp; Document Vault - SecureGate</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,600&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 font-sans min-h-screen flex flex-col">
    <?php $activeTab = 'documents'; require_once __DIR__ . '/navbar.php'; ?>
    <main class="flex-grow max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8 space-y-6">
        <?php if (renderPlanUpgradeGateIfLocked($conn, (int)$_SESSION['society_id'], 'document_vault', 'Digital Society Office & Document Vault')): ?>
    </main>
</body>
</html>
        <?php exit(); endif; ?>
        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 font-serif">Digital Society Office &amp; Document Vault</h1>
            <p class="text-sm text-slate-500 mt-1">Manage protected society records, bylaws, AGM minutes, and issue verified NOC/Address Proof PDF certificates.</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-6 h-fit">
                <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Upload Vault Document</h2>
                <form onsubmit="event.preventDefault(); uploadVaultDoc();" class="space-y-3 text-sm">
                    <input type="text" id="doc-title" required placeholder="Document Title (e.g., AGM Minutes 2026)" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    <select id="doc-cat" class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
                        <option value="Society_Rules">Society Rules &amp; Bylaws</option>
                        <option value="AGM_Minutes">AGM Minutes</option>
                        <option value="Financial_Audit">Financial Audit Report</option>
                        <option value="General_Circular">General Circular</option>
                        <option value="Flat_KYC">Flat KYC Record</option>
                    </select>
                    <select id="doc-vis" class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
                        <option value="Public_Members">Visible to All Society Members</option>
                        <option value="Committee_Only">Committee Only (Restricted)</option>
                    </select>
                    <div>
                        <label class="block text-xs text-slate-500 mb-1">PDF or Image Scan (Max 10 MB)</label>
                        <input type="file" id="doc-file" accept=".pdf,image/png,image/jpeg,image/webp" required class="w-full text-xs">
                    </div>
                    <button type="submit" id="doc-upload-btn" class="w-full py-2.5 bg-brand-900 text-white font-semibold rounded-lg cursor-pointer">🔒 Upload to Private Vault</button>
                </form>
            </div>

            <div class="lg:col-span-2 space-y-6">
                <div class="bg-white rounded-xl border border-slate-200 p-6">
                    <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Resident NOC &amp; Office Approval Queue</h2>
                    <div id="admin-doc-requests" class="space-y-3 text-sm">Loading requests...</div>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 p-6">
                    <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Protected Document Repository</h2>
                    <div id="admin-docs-list" class="space-y-2 text-sm">Loading vault...</div>
                </div>
            </div>
        </div>
    </main>

    <script>
        const csrfToken = document.getElementById('csrf_token').value;
        document.addEventListener('DOMContentLoaded', loadOffice);

        function readFileBase64(input) {
            return new Promise((resolve, reject) => {
                const file = input.files && input.files[0];
                if (!file) return resolve('');
                const rd = new FileReader();
                rd.onload = () => resolve(rd.result);
                rd.onerror = reject;
                rd.readAsDataURL(file);
            });
        }

        async function loadOffice() {
            try {
                const res = await fetch(appPath('/api/documents_office.php'));
                const raw = await res.text();
                let r = {};
                try { r = JSON.parse(raw); } catch (_) {}
                if (!res.ok || r.status !== 'success') {
                    showToast(r.message || `Unable to load Document Vault (HTTP ${res.status}).`, 'error');
                    return;
                }
            const d = r.data || r;

            const reqs = d.requests || [];
            document.getElementById('admin-doc-requests').innerHTML = reqs.length ? reqs.map(q => `
                <div class="p-4 border border-slate-200 rounded-xl bg-slate-50 space-y-2">
                    <div class="flex justify-between items-start gap-2">
                        <div>
                            <div class="font-bold text-slate-900">${escapeHtml(q.request_type.replace(/_/g, ' '))}: ${escapeHtml(q.subject)}</div>
                            <div class="text-xs text-slate-500">Unit ${escapeHtml(q.unit_number)} • ${escapeHtml(q.resident_name)}</div>
                        </div>
                        <span class="text-xs font-bold px-2.5 py-0.5 rounded-full ${q.status === 'Issued' || q.status === 'Approved' ? 'bg-emerald-100 text-emerald-800' : (q.status === 'Rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800')}">${escapeHtml(q.status)}</span>
                    </div>
                    <p class="text-xs text-slate-700">${escapeHtml(q.details)}</p>
                    <div class="flex flex-wrap gap-2 text-xs">
                        ${q.supporting_url ? `<a href="${escapeHtml(q.supporting_url)}" target="_blank" class="text-indigo-700 font-semibold hover:underline">📎 View Attachment</a>` : ''}
                        ${q.response_url ? `<a href="${escapeHtml(q.response_url)}" target="_blank" class="text-emerald-700 font-semibold hover:underline">📄 Issued Certificate PDF</a>` : ''}
                    </div>
                    ${q.status === 'Pending' || q.status === 'Under_Review' ? `
                    <div class="flex flex-wrap gap-2 pt-2 border-t border-slate-200 items-center">
                        <input type="text" id="req-rem-${q.id}" placeholder="Resident-facing remark..." class="flex-1 px-2.5 py-1 text-xs border border-slate-300 rounded">
                        <button onclick="procReq(${q.id},'Issued',true)" class="px-3 py-1 text-xs font-bold bg-emerald-700 text-white rounded cursor-pointer">✓ Approve &amp; Issue PDF</button>
                        <button onclick="procReq(${q.id},'Rejected',false)" class="px-3 py-1 text-xs font-bold bg-rose-600 text-white rounded cursor-pointer">Reject</button>
                    </div>` : ''}
                </div>`).join('') : '<p class="text-slate-400">No resident document requests in queue.</p>';

            const docs = d.documents || [];
            document.getElementById('admin-docs-list').innerHTML = docs.length ? docs.map(d => `
                <div class="p-3 border border-slate-100 rounded-lg flex justify-between items-center">
                    <div><div class="font-bold text-slate-900">${escapeHtml(d.title)}</div><div class="text-xs text-slate-500">${escapeHtml(d.category)} • <span class="font-semibold">${escapeHtml(d.visibility)}</span></div></div>
                    <a href="${escapeHtml(d.stream_url)}" target="_blank" class="px-3 py-1 text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-lg">Open</a>
                </div>`).join('') : '<p class="text-slate-400">No documents in vault yet.</p>';
            } catch (e) {
                showToast('Network error loading Document Vault.', 'error');
            }
        }

        async function uploadVaultDoc() {
            const title = document.getElementById('doc-title').value.trim();
            const fileInput = document.getElementById('doc-file');
            const file = fileInput.files && fileInput.files[0];
            if (!title) { showToast('Please enter a document title.', 'error'); return; }
            if (!file) { showToast('Please select a PDF or image file to upload.', 'error'); return; }
            const maxBytes = 10 * 1024 * 1024;
            if (file.size > maxBytes) {
                showToast(`File is too large (${(file.size / (1024 * 1024)).toFixed(1)} MB). Maximum allowed size is 10 MB.`, 'error');
                return;
            }
            const allowedTypes = ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'];
            if (file.type && !allowedTypes.includes(file.type)) {
                showToast('Unsupported file type. Please upload a PDF, PNG, JPEG, or WebP file.', 'error');
                return;
            }

            const btn = document.getElementById('doc-upload-btn');
            if (btn) { btn.disabled = true; btn.innerText = 'Uploading...'; }
            try {
                const b64 = await readFileBase64(fileInput);
                const res = await fetch(appPath('/api/documents_office.php'), {
                    method: 'POST', headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ csrf_token: csrfToken, action: 'upload_document', title, category: document.getElementById('doc-cat').value, visibility: document.getElementById('doc-vis').value, file_base64: b64 })
                });
                const raw = await res.text();
                let r = {};
                try { r = JSON.parse(raw); } catch (_) {}
                if (!res.ok || r.status !== 'success') {
                    const fallback = res.status === 413 ? 'File exceeds server upload size limit (max 10 MB).' : `Upload failed (HTTP ${res.status}).`;
                    showToast(r.message || fallback, 'error');
                    return;
                }
                showToast(r.message || 'Document uploaded cleanly!', 'success');
                document.getElementById('doc-title').value = '';
                fileInput.value = '';
                loadOffice();
            } catch (e) {
                showToast('Unable to upload document. Please check file size (max 10 MB) and connection.', 'error');
            } finally {
                if (btn) { btn.disabled = false; btn.innerText = '🔒 Upload to Private Vault'; }
            }
        }

        async function procReq(reqId, status, autoIssuePdf) {
            const rem = (document.getElementById('req-rem-' + reqId)?.value || '').trim();
            const res = await fetch(appPath('/api/documents_office.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ csrf_token: csrfToken, action: 'process_request', request_id: reqId, status, resident_remarks: rem, auto_issue_pdf: autoIssuePdf })
            });
            const r = await res.json();
            showToast(r.message || 'Processed', res.ok ? 'success' : 'error');
            if (res.ok) loadOffice();
        }
    </script>
</body>
</html>
