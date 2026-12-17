/* Halaman Saldo OjekinPay: isi saldo (Midtrans Snap / demo), cek status, riwayat. */
(function () {
    const { api, toast, escapeHtml } = window.Ojekin;
    const cfg = window.OJEKIN_WALLET;
    const $ = (id) => document.getElementById(id);
    let summary = cfg.summary;

    // ---------- Pilihan jumlah ----------
    const amountInput = $('topup-amount');
    document.querySelectorAll('.chip-amount').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('.chip-amount').forEach((x) => x.classList.toggle('active', x === b));
        amountInput.value = b.dataset.amount;
    }));
    amountInput.addEventListener('input', () => {
        document.querySelectorAll('.chip-amount').forEach((x) => x.classList.toggle('active', x.dataset.amount === amountInput.value));
    });
    const amount = () => parseInt(amountInput.value, 10) || 0;

    // ---------- Tampilan ----------
    function render(s) {
        summary = s;
        $('wallet-balance').textContent = s.balance_label;
        document.querySelector('.wallet-hero').classList.toggle('minus', s.balance < 0);
        const minus = $('wallet-minus');
        if (minus && s.balance >= 0) minus.remove();

        const navBal = document.querySelector('a[href$="/saldo"] span');
        if (navBal) navBal.textContent = s.balance_label;

        $('tx-list').innerHTML = s.transactions.length ? s.transactions.map((t) => `
            <li class="tx ${t.amount >= 0 ? 'in' : 'out'}">
                <span class="tx-ico">${{ topup: '⬆️', ride_payment: '🏍️', refund: '↩️', ride_income: '💰', commission: '🧾' }[t.type] || '•'}</span>
                <div class="tx-body"><b>${escapeHtml(t.type_label)}</b><small>${escapeHtml(t.description)}</small><small>${escapeHtml(t.created_label || '')}</small></div>
                <div class="tx-amt"><b>${escapeHtml(t.amount_label)}</b><small>saldo ${escapeHtml(rp(t.balance_after))}</small></div>
            </li>`).join('') : '<li class="muted tx-empty">Belum ada transaksi.</li>';

        const pend = s.pending_topups || [];
        $('pending-wrap').hidden = pend.length === 0;
        $('pending-list').innerHTML = pend.map((t) => `
            <li class="tx pending">
                <span class="tx-ico">⏳</span>
                <div class="tx-body"><b>${escapeHtml(t.amount_label)}</b><small>${escapeHtml(t.created_label || '')} · ${escapeHtml(t.status_label)}</small></div>
                <div class="tx-actions">
                    ${t.snap_token ? `<button type="button" class="btn btn-small" data-pay="${t.id}">Bayar</button>` : ''}
                    <button type="button" class="btn btn-small" data-check="${t.id}">Cek status</button>
                </div>
            </li>`).join('');
    }
    const rp = (n) => (n < 0 ? '-' : '') + 'Rp ' + Math.abs(n).toLocaleString('id-ID');

    document.addEventListener('click', (e) => {
        const pay = e.target.closest('[data-pay]');
        if (pay) {
            const t = (summary.pending_topups || []).find((x) => x.id == pay.dataset.pay);
            if (t) openSnap(t);
        }
        const chk = e.target.closest('[data-check]');
        if (chk) check(chk.dataset.check, true);
    });

    // ---------- Cek status ----------
    async function check(id, loud = false) {
        try {
            const res = await api(cfg.urls.check.replace('__ID__', id), 'POST');
            render(res);
            if (res.topup.status === 'paid') toast(`Isi saldo ${res.topup.amount_label} berhasil 🎉`);
            else if (res.topup.status === 'failed') toast('Pembayaran gagal atau kedaluwarsa.', true);
            else if (loud) toast('Pembayaran belum diterima. Selesaikan pembayaran lalu cek lagi.');
            return res.topup;
        } catch (err) {
            toast(err.message, true);
        }
    }

    // ---------- Midtrans Snap ----------
    function openSnap(t) {
        if (!window.snap) {
            window.location.href = t.redirect_url;
            return;
        }
        window.snap.pay(t.snap_token, {
            onSuccess: () => check(t.id),
            onPending: () => { check(t.id); toast('Menunggu pembayaran. Selesaikan pembayaranmu, saldo masuk otomatis setelah dicek.'); },
            onError: () => { toast('Pembayaran gagal.', true); check(t.id); },
            onClose: () => check(t.id),
        });
    }

    const btnMid = $('btn-midtrans');
    if (btnMid) btnMid.addEventListener('click', async () => {
        btnMid.disabled = true;
        try {
            const res = await api(cfg.urls.topup, 'POST', { amount: amount(), method: 'midtrans' });
            render(res);
            openSnap(res.topup);
        } catch (err) {
            toast(err.message, true);
        } finally {
            btnMid.disabled = !summary.midtrans;
        }
    });

    const btnDemo = $('btn-demo');
    if (btnDemo) btnDemo.addEventListener('click', async () => {
        btnDemo.disabled = true;
        try {
            const res = await api(cfg.urls.topup, 'POST', { amount: amount(), method: 'demo' });
            render(res);
            toast(`Saldo demo ${res.topup.amount_label} ditambahkan 🎉`);
        } catch (err) {
            toast(err.message, true);
        } finally {
            btnDemo.disabled = false;
        }
    });

    render(summary);
    if (cfg.returned) {
        if (cfg.returned.status === 'paid') toast(`Isi saldo ${cfg.returned.amount_label} berhasil 🎉`);
        else if (cfg.returned.status === 'pending') toast('Pembayaran belum diterima. Tekan "Cek status" setelah membayar.');
        history.replaceState(null, '', location.pathname);
    }
})();
