import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../api/api_client.dart';
import '../../models/models.dart';
import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

/// Saldo OjekinPay: isi saldo (Midtrans / demo), cek pembayaran, riwayat.
class WalletScreen extends StatefulWidget {
  const WalletScreen({super.key});

  @override
  State<WalletScreen> createState() => _WalletScreenState();
}

class _WalletScreenState extends State<WalletScreen> with WidgetsBindingObserver {
  late final ApiClient api = context.read<Session>().api;
  final amount = TextEditingController(text: '50000');

  WalletSummary? data;
  String? error;
  bool busy = false;

  /// Isi saldo yang sedang dibayar di browser; dicek saat kembali ke aplikasi.
  int? _payingId;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _load();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    amount.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && _payingId != null) {
      final id = _payingId!;
      _payingId = null;
      _check(id, quiet: true);
    }
  }

  Future<void> _load() async {
    try {
      final res = await api.get('/saldo');
      if (!mounted) return;
      setState(() {
        data = WalletSummary.fromJson(res);
        error = null;
      });
    } catch (e) {
      if (mounted) setState(() => error = errorText(e));
    }
  }

  int get _amount => int.tryParse(amount.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;

  Future<void> _topup(String method) async {
    setState(() => busy = true);
    try {
      final res = await api.post('/saldo/isi', {'amount': _amount, 'method': method});
      if (!mounted) return;
      final t = TopupInfo.fromJson(Map<String, dynamic>.from(res['topup']));
      setState(() => data = WalletSummary.fromJson(res));
      if (method == 'demo') {
        toast(context, 'Saldo demo ${t.amountLabel} ditambahkan 🎉');
      } else {
        await _pay(t);
      }
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  /// Buka halaman pembayaran Midtrans di browser. Saat kembali ke aplikasi, status dicek otomatis.
  Future<void> _pay(TopupInfo t) async {
    final url = t.redirectUrl;
    if (url == null) return;
    _payingId = t.id;
    final ok = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      _payingId = null;
      toast(context, 'Tidak bisa membuka halaman pembayaran.', error: true);
    }
  }

  Future<void> _check(int id, {bool quiet = false}) async {
    try {
      final res = await api.post('/saldo/isi/$id/cek');
      if (!mounted) return;
      final t = TopupInfo.fromJson(Map<String, dynamic>.from(res['topup']));
      setState(() => data = WalletSummary.fromJson(res));
      if (t.isPaid) {
        toast(context, 'Isi saldo ${t.amountLabel} berhasil 🎉');
      } else if (t.status == 'failed') {
        toast(context, 'Pembayaran gagal atau kedaluwarsa.', error: true);
      } else {
        toast(context, quiet ? 'Pembayaran belum diterima. Tekan "Cek status" setelah membayar.' : 'Pembayaran belum diterima.');
      }
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final d = data;
    return Scaffold(
      appBar: AppBar(title: const Text('Saldo OjekinPay')),
      body: d == null
          ? Center(
              child: error == null
                  ? const CircularProgressIndicator()
                  : Padding(padding: const EdgeInsets.all(24), child: Text(error!, textAlign: TextAlign.center)))
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(padding: const EdgeInsets.fromLTRB(16, 16, 16, 32), children: [
                _hero(d),
                if (d.driver != null) ...[const SizedBox(height: 12), _driverStats(d.driver!)],
                const SizedBox(height: 14),
                _topupCard(d),
                if (d.pending.isNotEmpty) ...[const SizedBox(height: 14), _pendingCard(d.pending)],
                const SizedBox(height: 14),
                _historyCard(d.transactions),
              ]),
            ),
    );
  }

  Widget _hero(WalletSummary d) {
    final minus = d.balance < 0;
    final isDriver = d.driver != null;
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(20),
        gradient: LinearGradient(colors: minus ? [const Color(0xFFC0392B), const Color(0xFF8E2A20)] : [OjColors.green, OjColors.greenDark]),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('Saldo OjekinPay', style: TextStyle(color: Colors.white.withValues(alpha: .85), fontWeight: FontWeight.w600)),
        const SizedBox(height: 4),
        Text(d.balanceLabel, style: const TextStyle(color: Colors.white, fontSize: 32, fontWeight: FontWeight.w800)),
        const SizedBox(height: 4),
        Text(
          minus
              ? 'Saldo minus karena komisi pesanan tunai belum disetor. Isi saldo untuk melunasinya.'
              : isDriver
                  ? 'Pendapatan pesanan OjekinPay masuk ke sini. Komisi ${d.driver!['commission_percent']}% pesanan tunai dipotong dari saldo ini.'
                  : 'Pakai saat memesan supaya tidak perlu menyiapkan uang tunai.',
          style: TextStyle(color: Colors.white.withValues(alpha: .9), fontSize: 13),
        ),
      ]),
    );
  }

  Widget _driverStats(Map<String, dynamic> s) => Row(children: [
        Expanded(child: _stat('Bersih hari ini', '${s['today_earning_label']}', accent: true)),
        const SizedBox(width: 8),
        Expanded(child: _stat('Komisi', '${s['today_commission_label']}')),
        const SizedBox(width: 8),
        Expanded(child: _stat('Perjalanan', '${s['today_trips']}')),
      ]);

  Widget _stat(String label, String value, {bool accent = false}) => Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: accent ? OjColors.greenSoft : Colors.white, borderRadius: BorderRadius.circular(14)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: const TextStyle(color: OjColors.muted, fontSize: 11.5)),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(value, style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: accent ? OjColors.greenDark : OjColors.ink)),
          ),
        ]),
      );

  Widget _card(String title, List<Widget> children) => Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          const SizedBox(height: 10),
          ...children,
        ]),
      );

  Widget _topupCard(WalletSummary d) => _card('Isi saldo', [
        Wrap(spacing: 8, runSpacing: 8, children: [
          for (final a in d.quickAmounts)
            ChoiceChip(
              label: Text(rupiah(a)),
              selected: _amount == a,
              selectedColor: OjColors.greenSoft,
              onSelected: (_) => setState(() => amount.text = '$a'),
            ),
        ]),
        const SizedBox(height: 10),
        TextField(
          controller: amount,
          keyboardType: TextInputType.number,
          inputFormatters: [FilteringTextInputFormatter.digitsOnly],
          onChanged: (_) => setState(() {}),
          style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
          decoration: InputDecoration(
            prefixText: 'Rp ',
            helperText: 'Minimal ${rupiah(d.topupMin)}, maksimal ${rupiah(d.topupMax)}.',
          ),
        ),
        const SizedBox(height: 12),
        FilledButton(
          onPressed: busy || !d.midtrans ? null : () => _topup('midtrans'),
          child: const Padding(
            padding: EdgeInsets.symmetric(vertical: 4),
            child: Column(children: [
              Text('Bayar lewat Midtrans'),
              Text('QRIS · GoPay · Transfer bank · Kartu', style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w400)),
            ]),
          ),
        ),
        const SizedBox(height: 6),
        Text(
          !d.midtrans
              ? 'Midtrans belum diatur di server (MIDTRANS_SERVER_KEY & MIDTRANS_CLIENT_KEY di .env).'
              : d.midtransProduction
                  ? 'Halaman pembayaran terbuka di browser. Kembali ke aplikasi setelah membayar.'
                  : 'Mode sandbox: uang bohongan. Halaman pembayaran terbuka di browser; kembali ke aplikasi setelah membayar.',
          style: const TextStyle(color: OjColors.muted, fontSize: 12),
        ),
        if (d.demo) ...[
          const SizedBox(height: 10),
          OutlinedButton(
            onPressed: busy ? null : () => _topup('demo'),
            child: const Text('🧪 Isi saldo demo (tanpa bayar)'),
          ),
        ],
      ]);

  Widget _pendingCard(List<TopupInfo> list) => _card('Menunggu pembayaran', [
        for (final t in list)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Row(children: [
              const Text('⏳', style: TextStyle(fontSize: 20)),
              const SizedBox(width: 10),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(t.amountLabel, style: const TextStyle(fontWeight: FontWeight.w700)),
                  Text(t.createdLabel, style: const TextStyle(color: OjColors.muted, fontSize: 12)),
                ]),
              ),
              if (t.redirectUrl != null) TextButton(onPressed: () => _pay(t), child: const Text('Bayar')),
              TextButton(onPressed: () => _check(t.id), child: const Text('Cek status')),
            ]),
          ),
      ]);

  static const _icons = {'topup': '⬆️', 'ride_payment': '🏍️', 'refund': '↩️', 'ride_income': '💰', 'commission': '🧾'};

  Widget _historyCard(List<WalletTx> list) => _card('Riwayat saldo', [
        if (list.isEmpty) const Text('Belum ada transaksi.', style: TextStyle(color: OjColors.muted)),
        for (final t in list)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Container(
                width: 38,
                height: 38,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: OjColors.bg, borderRadius: BorderRadius.circular(12)),
                child: Text(_icons[t.type] ?? '•'),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(t.typeLabel, style: const TextStyle(fontWeight: FontWeight.w700)),
                  Text(t.description, style: const TextStyle(color: OjColors.muted, fontSize: 12)),
                  Text(t.createdLabel, style: const TextStyle(color: OjColors.muted, fontSize: 11.5)),
                ]),
              ),
              const SizedBox(width: 8),
              Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                Text(t.amountLabel,
                    style: TextStyle(fontWeight: FontWeight.w800, color: t.amount >= 0 ? OjColors.greenDark : const Color(0xFF9B1C1C))),
                Text('saldo ${rupiah(t.balanceAfter)}', style: const TextStyle(color: OjColors.muted, fontSize: 11)),
              ]),
            ]),
          ),
      ]);
}
