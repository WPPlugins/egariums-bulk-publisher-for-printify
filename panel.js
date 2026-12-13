/* global egbpPanel, wp */
(() => {
	'use strict';
	const { __, sprintf } = wp.i18n;
	const el = id => document.getElementById('egbp-' + id);
	const config = egbpPanel;
	let shops = [], shop, page = 1, pages = 1, visible = [], busy = false;
	let selected = new Map(), results = new Map();
	const log = text => { el('message').textContent = text; };
	const states = {
		queued: __('Waiting to send', 'egariums-bulk-publisher-for-printify'),
		ready: __('Ready to retry', 'egariums-bulk-publisher-for-printify'),
		pending: __('Awaiting channel confirmation', 'egariums-bulk-publisher-for-printify'),
		review: __('Still unconfirmed. Verify the product in Printify and WooCommerce.', 'egariums-bulk-publisher-for-printify'),
		linked: __('Confirmed linked to WooCommerce', 'egariums-bulk-publisher-for-printify'),
		error: __('Could not complete the request', 'egariums-bulk-publisher-for-printify')
	};
	async function api(op, args = {}) {
		const body = new URLSearchParams({action: 'egbp_action', nonce: config.nonce, op, ...args});
		if (shop) { body.set('shop', shop.id); body.set('proof', shop.proof); }
		const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body});
		let json;
		try { json = await response.json(); } catch (_) { /* Session or gateway error. */ }
		if (!response.ok || !json || !json.success) {
			const error = new Error(typeof json?.data === 'string' ? json.data : __('Request interrupted. Refresh the page to reconnect.', 'egariums-bulk-publisher-for-printify'));
			error.status = response.status;
			throw error;
		}
		return json.data;
	}
	const cacheKey = () => 'egbp-2-' + config.scope + '-' + shop.id;
	function save() {
		try { sessionStorage.setItem(cacheKey(), JSON.stringify([Array.from(selected), Array.from(results)])); } catch (_) { /* Private browsing. */ }
	}
	function restore() {
		selected = new Map(); results = new Map();
		try {
			const cached = JSON.parse(sessionStorage.getItem(cacheKey()));
			if (cached) { selected = new Map(cached[0]); results = new Map(cached[1]); }
		} catch (_) { /* Start a fresh selection. */ }
	}
	function display() {
		el('rows').replaceChildren();
		for (const item of visible) {
			const li = document.createElement('li'), label = document.createElement('label'), box = document.createElement('input');
			box.type = 'checkbox'; box.checked = selected.has(item.id);
			box.disabled = busy || item.locked || ['pending', 'review', 'linked'].includes(results.get(item.id)?.state);
			box.onchange = () => { if (box.checked) selected.set(item.id, item.title); else selected.delete(item.id); save(); controls(); };
			label.append(box, ' ' + item.title + (item.locked ? ' — ' + states.pending : ''));
			li.append(label); el('rows').append(li);
		}
		if (!visible.length && shop) el('rows').textContent = __('No unlinked products on this page.', 'egariums-bulk-publisher-for-printify');
		el('page').textContent = shop ? page + ' / ' + pages : '';
		el('results').replaceChildren();
		for (const [id, row] of results) {
			const li = document.createElement('li');
			li.textContent = row.title + ' — ' + states[row.state] + (row.detail ? ' · ' + row.detail : '');
			if (['ready','error','queued','review'].includes(row.state)) {
				const b = document.createElement('button'); b.type = 'button'; b.className = 'button-link'; b.disabled = busy;
				b.textContent = row.state === 'review' ? __('I verified the previous attempt failed', 'egariums-bulk-publisher-for-printify') : __('Send again', 'egariums-bulk-publisher-for-printify');
				b.onclick = () => run(() => process([[id,row.title]], row.state === 'review' ? 'release' : 'publish'));
				li.append(' ', b);
			}
			el('results').append(li);
		}
		const rows = Array.from(results.values());
		el('progress').textContent = rows.length ? sprintf(__('Confirmed: %1$d · Awaiting confirmation: %2$d · Total: %3$d', 'egariums-bulk-publisher-for-printify'), rows.filter(r=>r.state==='linked').length, rows.filter(r=>['pending','review'].includes(r.state)).length, rows.length) : '';
		el('pro').hidden = !rows.some(r => r.state === 'linked');
		controls();
	}
	function controls() {
		el('publish').textContent = sprintf(__('Publish selected (%d)', 'egariums-bulk-publisher-for-printify'), selected.size);
		el('publish').disabled = busy || !selected.size;
		el('prev').disabled = busy || page <= 1; el('next').disabled = busy || page >= pages;
		el('select').disabled = busy || !visible.length;
		el('check').disabled = busy || !Array.from(results.values()).some(r=>['pending','review','error'].includes(r.state));
		for (const id of ['shop','save','disconnect']) el(id).disabled = busy;
	}
	async function run(fn) {
		if (busy) return;
		busy = true; log(''); display();
		try { await fn(); } catch (e) { log(e.message); }
		finally { busy = false; display(); }
	}
	async function loadPage(number) {
		const data = await api('list',{pageNum:number});
		visible = data.rows; pages = data.pages; page = number;
	}
	function account(data) {
		shops = data; shop = undefined; visible = []; selected.clear(); results.clear();
		el('shop').replaceChildren(new Option(__('Choose destination…', 'egariums-bulk-publisher-for-printify'), ''));
		for (const s of shops) el('shop').add(new Option(s.title + ' (#' + s.id + ')', s.id));
		el('connect').hidden = true; el('account').hidden = false; el('products').hidden = true;
		if (!shops.length) log(__('Connect a WooCommerce sales channel in Printify, then reload this page.', 'egariums-bulk-publisher-for-printify'));
	}
	async function process(entries, op) {
		for (const [id,title] of entries) {
			const old = results.get(id) || {title,state:'queued'};
			try {
				const data = await api(op,{product:id});
				results.set(id,{title,state:data.state}); selected.delete(id);
			} catch (e) {
				results.set(id,{title,state:op === 'publish' && (!e.status || e.status >= 500) ? 'pending' : op === 'check' || op === 'release' ? old.state : 'error',detail:e.message});
				if (results.get(id).state === 'pending') selected.delete(id);
				if ([401,403,429].includes(e.status)) { log(e.message); save(); break; }
			}
			save(); display();
		}
	}
	el('save').onclick = () => run(async () => { const data = await api('connect',{token:el('token').value}); el('token').value = ''; account(data); });
	el('disconnect').onclick = () => run(async () => { await api('disconnect'); window.location.reload(); });
	el('shop').onchange = () => run(async () => {
		shop = shops.find(s => String(s.id) === el('shop').value); visible = []; page = pages = 1;
		el('products').hidden = !shop; if (shop) { restore(); await loadPage(1); }
	});
	el('prev').onclick = () => run(() => loadPage(page-1)); el('next').onclick = () => run(() => loadPage(page+1));
	el('select').onclick = () => { for (const box of el('rows').querySelectorAll('input:not(:disabled):not(:checked)')) box.click(); };
	el('publish').onclick = () => run(async () => {
		const entries = Array.from(selected);
		for (const [id,title] of entries) results.set(id,{title,state:'queued'});
		save(); display(); await process(entries,'publish');
	});
	el('check').onclick = () => run(() => process(Array.from(results).filter(([,r])=>['pending','error','review'].includes(r.state)).map(([id,r])=>[id,r.title]), 'check'));
	if (config.connected) {
		el('account').hidden = false; run(async () => account(await api('shops')));
	} else { el('connect').hidden = false; controls(); }
})();
