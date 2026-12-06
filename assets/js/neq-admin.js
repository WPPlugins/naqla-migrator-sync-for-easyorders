/* Naqla Migrator & Sync for EasyOrders — Interactive Admin Controller JS */
(function () {
	'use strict';

	const cfg = window.NAQLA_EO_ADMIN || {};
	let stopRequested = false;

	function toast(msg, type = 'success') {
		const area = document.getElementById('neq-toast-area');
		if (!area) return;
		const el = document.createElement('div');
		el.className = 'neq-toast neq-toast-' + type;
		el.textContent = msg;
		area.appendChild(el);
		setTimeout(() => el.remove(), 4500);
	}

	async function postAjax(action, data = {}) {
		const fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', cfg.nonce || '');
		Object.keys(data).forEach((k) => fd.append(k, data[k]));

		const res = await fetch(cfg.ajaxUrl, {
			method: 'POST',
			body: fd,
			credentials: 'same-origin',
		});
		return res.json();
	}

	function serializeNestedForm(form) {
		const out = {};
		const elements = form.querySelectorAll('input[name], select[name], textarea[name]');
		elements.forEach((el) => {
			if (el.disabled) return;
			const keys = el.name.replace(/\]/g, '').split('[');
			let ref = out;
			for (let i = 0; i < keys.length - 1; i++) {
				if (typeof ref[keys[i]] !== 'object' || ref[keys[i]] === null) {
					ref[keys[i]] = {};
				}
				ref = ref[keys[i]];
			}
			const leaf = keys[keys.length - 1];
			if (el.type === 'checkbox') {
				ref[leaf] = !!el.checked;
			} else if (el.type === 'number') {
				ref[leaf] = el.value === '' ? 0 : Number(el.value);
			} else {
				ref[leaf] = el.value;
			}
		});
		return out;
	}

	// Highlight selected entity radio card.
	document.querySelectorAll('input[name="naqla_eo_entity_type"]').forEach((radio) => {
		radio.addEventListener('change', () => {
			document.querySelectorAll('.neq-entity-choice').forEach((card) => card.classList.remove('is-selected'));
			const parent = radio.closest('.neq-entity-choice');
			if (parent) parent.classList.add('is-selected');
		});
	});

	// Generic nested settings forms.
	document.querySelectorAll('.neq-settings-form').forEach((form) => {
		form.addEventListener('submit', async (e) => {
			e.preventDefault();
			const payload = serializeNestedForm(form);
			try {
				const json = await postAjax('naqla_eo_save_settings', { payload: JSON.stringify(payload) });
				if (json.success) {
					toast(json.data.message || cfg.i18n?.saved || 'Saved');
					if (payload.general && (payload.general.ui_language || payload.general.theme_mode)) {
						setTimeout(() => window.location.reload(), 650);
					}
				} else {
					toast(json.data?.message || cfg.i18n?.error || 'Error', 'error');
				}
			} catch (err) {
				toast(cfg.i18n?.error || 'Error', 'error');
			}
		});
	});

	// Test EasyOrders API connection.
	const testBtn = document.getElementById('neq-btn-test-conn');
	if (testBtn) {
		testBtn.addEventListener('click', async () => {
			const apiKeyEl = document.getElementById('neq-api-key');
			const resultBox = document.getElementById('neq-conn-result');
			testBtn.disabled = true;
			const origText = testBtn.textContent;
			testBtn.textContent = cfg.i18n?.testing || 'Testing...';
			try {
				const json = await postAjax('naqla_eo_test_connection', {
					api_key: apiKeyEl ? apiKeyEl.value : '',
				});
				if (resultBox) {
					resultBox.style.display = 'block';
					resultBox.className = 'neq-alert-box ' + (json.success ? 'neq-alert-success' : 'neq-alert-danger');
					if (json.success) {
						resultBox.textContent =
							'✅ ' +
							(json.data.message || 'Connected') +
							' — Products: ' +
							(json.data.sample_products ?? 0) +
							' | Categories: ' +
							(json.data.sample_categories ?? 0);
					} else {
						resultBox.textContent = '❌ ' + (json.data?.message || 'Connection failed');
					}
				}
				toast(json.data?.message || (json.success ? 'Connected' : 'Error'), json.success ? 'success' : 'error');
			} catch (err) {
				toast(cfg.i18n?.error || 'Error', 'error');
			} finally {
				testBtn.disabled = false;
				testBtn.textContent = origText;
			}
		});
	}

	// Chunked Migration Runner.
	const startMigBtn = document.getElementById('neq-btn-start-migration');
	const stopMigBtn = document.getElementById('neq-btn-stop-migration');

	if (stopMigBtn) {
		stopMigBtn.addEventListener('click', () => {
			stopRequested = true;
			stopMigBtn.disabled = true;
		});
	}

	if (startMigBtn) {
		startMigBtn.addEventListener('click', async () => {
			const selected = document.querySelector('input[name="naqla_eo_entity_type"]:checked');
			const entityType = selected ? selected.value : 'products';
			const dryRunEl = document.getElementById('neq-dry-run-toggle');
			const dryRun = dryRunEl && dryRunEl.checked ? '1' : '0';

			const panel = document.getElementById('neq-progress-panel');
			const fill = document.getElementById('neq-progress-fill');
			const pctEl = document.getElementById('neq-progress-pct');
			const lblEl = document.getElementById('neq-progress-label');
			const feed = document.getElementById('neq-live-feed');

			stopRequested = false;
			startMigBtn.disabled = true;
			if (stopMigBtn) {
				stopMigBtn.style.display = 'inline-flex';
				stopMigBtn.disabled = false;
			}
			if (panel) panel.style.display = 'block';
			if (feed) feed.innerHTML = '';

			let totCreated = 0,
				totUpdated = 0,
				totSkipped = 0,
				totFailed = 0,
				totProcessed = 0;

			const appendFeed = (line) => {
				if (!feed) return;
				const div = document.createElement('div');
				div.textContent = line;
				feed.prepend(div);
			};

			try {
				const startJson = await postAjax('naqla_eo_start_batch', { entity_type: entityType, dry_run: dryRun });
				if (!startJson.success) {
					toast(startJson.data?.message || cfg.i18n?.error, 'error');
					startMigBtn.disabled = false;
					if (stopMigBtn) stopMigBtn.style.display = 'none';
					return;
				}

				const batchId = startJson.data.batch_id;
				appendFeed('🚀 Batch #' + batchId + ' (' + entityType + ') started...');

				let page = 1;
				let keepGoing = true;

				while (keepGoing && !stopRequested) {
					if (lblEl) lblEl.textContent = (cfg.i18n?.migrating || 'Migrating...') + ' #' + batchId + ' (Page ' + page + ')';
					const chunk = await postAjax('naqla_eo_process_chunk', {
						batch_id: batchId,
						entity_type: entityType,
						page: page,
						dry_run: dryRun,
					});

					if (!chunk.success) {
						appendFeed('❌ ' + (chunk.data?.message || 'Chunk failed'));
						toast(chunk.data?.message || cfg.i18n?.error, 'error');
						break;
					}

					const d = chunk.data;
					totCreated += Number(d.created || 0);
					totUpdated += Number(d.updated || 0);
					totSkipped += Number(d.skipped || 0);
					totFailed += Number(d.failed || 0);
					totProcessed += Number(d.processed || 0);

					document.getElementById('neq-cnt-created').textContent = String(totCreated);
					document.getElementById('neq-cnt-updated').textContent = String(totUpdated);
					document.getElementById('neq-cnt-skipped').textContent = String(totSkipped);
					document.getElementById('neq-cnt-failed').textContent = String(totFailed);

					const total = Math.max(totProcessed, Number(d.total || 1));
					const pct = d.has_more ? Math.min(96, Math.round((totProcessed / total) * 100)) : 100;
					if (fill) fill.style.width = pct + '%';
					if (pctEl) pctEl.textContent = pct + '%';

					appendFeed('✔ Page ' + page + ': +' + d.created + ' created, ' + d.updated + ' updated, ' + d.failed + ' failed.');

					if (d.has_more && d.next_page > 0) {
						page = d.next_page;
					} else {
						keepGoing = false;
						if (lblEl) lblEl.textContent = '✅ ' + (cfg.i18n?.completed || 'Completed!');
						toast(cfg.i18n?.completed || 'Migration completed!');
					}
				}
			} catch (err) {
				toast(cfg.i18n?.error || 'Error', 'error');
			} finally {
				startMigBtn.disabled = false;
				if (stopMigBtn) stopMigBtn.style.display = 'none';
			}
		});
	}

	// Manual Live Sync buttons.
	['neq-btn-sync-now', 'neq-btn-sync-now-2'].forEach((id) => {
		const btn = document.getElementById(id);
		if (!btn) return;
		btn.addEventListener('click', async () => {
			btn.disabled = true;
			try {
				const json = await postAjax('naqla_eo_run_sync_now');
				if (json.success) {
					toast(json.data.message + ' (' + json.data.products_synced + ' / ' + json.data.orders_synced + ')');
				} else {
					toast(json.data?.message || cfg.i18n?.error, 'error');
				}
			} finally {
				btn.disabled = false;
			}
		});
	});

	// Add & Delete 301 redirects.
	const redForm = document.getElementById('neq-add-redirect-form');
	if (redForm) {
		redForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const fd = new FormData(redForm);
			const json = await postAjax('naqla_eo_add_redirect', {
				source_path: fd.get('source_path') || '',
				target_url: fd.get('target_url') || '',
				status_code: fd.get('status_code') || '301',
			});
			if (json.success) {
				toast(json.data.message);
				setTimeout(() => window.location.reload(), 600);
			} else {
				toast(json.data?.message || cfg.i18n?.error, 'error');
			}
		});
	}

	document.querySelectorAll('.neq-del-redirect').forEach((btn) => {
		btn.addEventListener('click', async () => {
			const json = await postAjax('naqla_eo_delete_redirect', { id: btn.dataset.id });
			if (json.success) {
				btn.closest('tr')?.remove();
				toast('Deleted');
			}
		});
	});

	// One-Click Batch Rollback.
	document.querySelectorAll('.neq-rollback-btn').forEach((btn) => {
		btn.addEventListener('click', async () => {
			if (!window.confirm(cfg.i18n?.confirmRollback || 'Rollback this batch?')) return;
			btn.disabled = true;
			const json = await postAjax('naqla_eo_rollback_batch', { batch_id: btn.dataset.batch });
			if (json.success) {
				toast('Rollback complete!');
				setTimeout(() => window.location.reload(), 750);
			} else {
				toast(json.data?.message || cfg.i18n?.error, 'error');
				btn.disabled = false;
			}
		});
	});

	// Copy buttons & webhook secret regen.
	document.querySelectorAll('.neq-copy-btn').forEach((btn) => {
		btn.addEventListener('click', () => {
			const target = document.querySelector(btn.dataset.copy || '');
			if (target && navigator.clipboard) {
				navigator.clipboard.writeText(target.value || '');
				toast(cfg.i18n?.copied || 'Copied!');
			}
		});
	});

	const regenBtn = document.getElementById('neq-btn-regen-secret');
	if (regenBtn) {
		regenBtn.addEventListener('click', async () => {
			const json = await postAjax('naqla_eo_regen_webhook');
			if (json.success) {
				const el = document.getElementById('neq-webhook-secret');
				if (el) el.value = json.data.secret;
				toast(json.data.message);
			}
		});
	}

	// Import JSON & Purge logs.
	const importBtn = document.getElementById('neq-btn-import-settings');
	if (importBtn) {
		importBtn.addEventListener('click', async () => {
			const val = document.getElementById('neq-import-json')?.value || '';
			const json = await postAjax('naqla_eo_import_settings', { json: val });
			toast(json.data?.message || (json.success ? 'Imported' : 'Error'), json.success ? 'success' : 'error');
			if (json.success) setTimeout(() => window.location.reload(), 700);
		});
	}

	const purgeBtn = document.getElementById('neq-btn-purge-logs');
	if (purgeBtn) {
		purgeBtn.addEventListener('click', async () => {
			if (!window.confirm(cfg.i18n?.confirmPurge || 'Clear logs?')) return;
			const json = await postAjax('naqla_eo_purge_logs');
			if (json.success) {
				toast(json.data.message);
				setTimeout(() => window.location.reload(), 600);
			}
		});
	}
})();
