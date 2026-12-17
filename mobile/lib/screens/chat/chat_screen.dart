import 'dart:async';

import 'package:flutter/material.dart';

import '../../api/api_client.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

class ChatMessage {
  ChatMessage({required this.id, required this.body, required this.mine, required this.time});
  final int id;
  final String body;
  final bool mine;
  final String time;

  factory ChatMessage.fromJson(Map<String, dynamic> j) =>
      ChatMessage(id: (j['id'] as num).toInt(), body: j['body'] ?? '', mine: j['mine'] == true, time: j['time'] ?? '');
}

/// Pantau jumlah pesan belum dibaca untuk badge tombol chat (tiap 5 detik).
class ChatWatcher {
  ChatWatcher(this.api, {required this.onChange});
  final ApiClient api;
  final void Function(int unread, String? fromName) onChange;

  int? _rideId;
  int unread = 0;
  String? otherName;
  Timer? _timer;
  bool paused = false;

  void watch(int rideId, String? other) {
    otherName = other ?? otherName;
    if (_rideId == rideId) return;
    stop();
    _rideId = rideId;
    unread = 0;
    _peek();
    _timer = Timer.periodic(const Duration(seconds: 5), (_) => _peek());
  }

  Future<void> _peek() async {
    final id = _rideId;
    if (id == null || paused) return;
    try {
      final res = await api.get('/pesanan/$id/chat', query: {'peek': 1});
      if (_rideId != id) return;
      final n = (res['unread'] as num).toInt();
      final increased = n > unread;
      unread = n;
      onChange(n, increased ? otherName : null);
    } catch (_) {}
  }

  void markRead() {
    unread = 0;
    onChange(0, null);
  }

  void stop() {
    _timer?.cancel();
    _timer = null;
    _rideId = null;
    unread = 0;
  }
}

/// Tombol "Chat dengan …" dengan badge belum dibaca.
class ChatButton extends StatelessWidget {
  const ChatButton({super.key, required this.name, required this.unread, required this.onTap});
  final String name;
  final int unread;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => OutlinedButton(
        onPressed: onTap,
        child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
          const Text('💬'),
          const SizedBox(width: 8),
          Text('Chat dengan ${name.split(' ').first}'),
          if (unread > 0) ...[
            const SizedBox(width: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
              decoration: BoxDecoration(color: OjColors.red, borderRadius: BorderRadius.circular(99)),
              child: Text(unread > 9 ? '9+' : '$unread',
                  style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w800)),
            ),
          ],
        ]),
      );
}

/// Layar chat penumpang <-> driver untuk satu pesanan.
class ChatScreen extends StatefulWidget {
  const ChatScreen({super.key, required this.api, required this.rideId, required this.otherName, required this.quickReplies});
  final ApiClient api;
  final int rideId;
  final String otherName;
  final List<String> quickReplies;

  @override
  State<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends State<ChatScreen> {
  final List<ChatMessage> messages = [];
  final _input = TextEditingController();
  final _scroll = ScrollController();
  Timer? _timer;
  int lastId = 0;
  int readUpTo = 0;
  bool canSend = true;
  bool loading = true;
  bool sending = false;

  @override
  void initState() {
    super.initState();
    _fetch();
    _timer = Timer.periodic(const Duration(seconds: 3), (_) => _fetch());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _fetch() async {
    try {
      final res = await widget.api.get('/pesanan/${widget.rideId}/chat', query: {'after_id': lastId});
      if (!mounted) return;
      final fresh = (res['messages'] as List)
          .map((e) => ChatMessage.fromJson(Map<String, dynamic>.from(e)))
          .where((m) => !messages.any((x) => x.id == m.id))
          .toList();
      setState(() {
        messages.addAll(fresh);
        if (messages.isNotEmpty) lastId = messages.last.id;
        readUpTo = (res['read_up_to'] as num? ?? 0).toInt();
        canSend = res['can_send'] == true;
        loading = false;
      });
      if (fresh.isNotEmpty) _toBottom();
    } catch (e) {
      if (mounted && loading) {
        setState(() => loading = false);
        toast(context, errorText(e), error: true);
      }
    }
  }

  void _toBottom() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.animateTo(_scroll.position.maxScrollExtent, duration: const Duration(milliseconds: 200), curve: Curves.easeOut);
      }
    });
  }

  Future<void> _send(String text) async {
    final body = text.trim();
    if (body.isEmpty || sending) return;
    setState(() => sending = true);
    try {
      final res = await widget.api.post('/pesanan/${widget.rideId}/chat', {'body': body});
      if (!mounted) return;
      final m = ChatMessage.fromJson(Map<String, dynamic>.from(res['message']));
      setState(() {
        if (!messages.any((x) => x.id == m.id)) messages.add(m);
        lastId = m.id > lastId ? m.id : lastId;
      });
      _input.clear();
      _toBottom();
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final initials = widget.otherName.split(' ').where((w) => w.isNotEmpty).take(2).map((w) => w[0].toUpperCase()).join();
    return Scaffold(
      backgroundColor: const Color(0xFFEEF3F0),
      appBar: AppBar(
        titleSpacing: 0,
        title: Row(children: [
          Avatar(initials.isEmpty ? '?' : initials, size: 36, inverted: true),
          const SizedBox(width: 10),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(widget.otherName, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
              Text('Chat pesanan #${widget.rideId}',
                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.w400, color: Colors.white.withValues(alpha: .85))),
            ]),
          ),
        ]),
      ),
      body: Column(children: [
        Expanded(
          child: loading
              ? const Center(child: CircularProgressIndicator())
              : messages.isEmpty
                  ? Center(
                      child: Padding(
                        padding: const EdgeInsets.all(32),
                        child: Text('Belum ada pesan. Sapa ${widget.otherName.split(' ').first} atau pakai balasan cepat di bawah 👇',
                            textAlign: TextAlign.center, style: const TextStyle(color: OjColors.muted)),
                      ),
                    )
                  : ListView.builder(
                      controller: _scroll,
                      padding: const EdgeInsets.fromLTRB(12, 14, 12, 14),
                      itemCount: messages.length,
                      itemBuilder: (_, i) => _bubble(messages[i]),
                    ),
        ),
        Container(
          color: Colors.white,
          child: SafeArea(
            top: false,
            child: canSend
                ? Column(mainAxisSize: MainAxisSize.min, children: [
                    SizedBox(
                      height: 44,
                      child: ListView(
                        scrollDirection: Axis.horizontal,
                        padding: const EdgeInsets.fromLTRB(10, 8, 10, 0),
                        children: [
                          for (final q in widget.quickReplies)
                            Padding(
                              padding: const EdgeInsets.only(right: 6),
                              child: ActionChip(
                                label: Text(q, style: const TextStyle(color: OjColors.greenDark, fontSize: 12.5)),
                                backgroundColor: Colors.white,
                                side: const BorderSide(color: OjColors.line),
                                shape: const StadiumBorder(),
                                onPressed: sending ? null : () => _send(q),
                              ),
                            ),
                        ],
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(10, 8, 10, 10),
                      child: Row(children: [
                        Expanded(
                          child: TextField(
                            controller: _input,
                            maxLength: 1000,
                            minLines: 1,
                            maxLines: 4,
                            textInputAction: TextInputAction.send,
                            onSubmitted: _send,
                            decoration: InputDecoration(
                              hintText: 'Tulis pesan…',
                              counterText: '',
                              contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(99), borderSide: const BorderSide(color: OjColors.line)),
                              enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(99), borderSide: const BorderSide(color: OjColors.line, width: 1.5)),
                              focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(99), borderSide: const BorderSide(color: OjColors.green, width: 2)),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        IconButton.filled(
                          tooltip: 'Kirim',
                          style: IconButton.styleFrom(backgroundColor: OjColors.green, minimumSize: const Size(48, 48)),
                          onPressed: sending ? null : () => _send(_input.text),
                          icon: const Icon(Icons.send_rounded, color: Colors.white),
                        ),
                      ]),
                    ),
                  ])
                : const Padding(
                    padding: EdgeInsets.all(14),
                    child: Text('Perjalanan sudah selesai, chat ditutup.',
                        textAlign: TextAlign.center, style: TextStyle(color: OjColors.muted)),
                  ),
          ),
        ),
      ]),
    );
  }

  Widget _bubble(ChatMessage m) {
    final read = m.mine && m.id <= readUpTo;
    return Align(
      alignment: m.mine ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        margin: const EdgeInsets.only(bottom: 6),
        constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * .78),
        padding: const EdgeInsets.fromLTRB(11, 8, 11, 5),
        decoration: BoxDecoration(
          color: m.mine ? const Color(0xFFD6F5E3) : Colors.white,
          borderRadius: BorderRadius.only(
            topLeft: const Radius.circular(14),
            topRight: const Radius.circular(14),
            bottomLeft: Radius.circular(m.mine ? 14 : 4),
            bottomRight: Radius.circular(m.mine ? 4 : 14),
          ),
          boxShadow: const [BoxShadow(color: Color(0x11000000), blurRadius: 1, offset: Offset(0, 1))],
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.end, mainAxisSize: MainAxisSize.min, children: [
          Align(alignment: Alignment.centerLeft, child: Text(m.body, style: const TextStyle(fontSize: 15))),
          const SizedBox(height: 2),
          Row(mainAxisSize: MainAxisSize.min, children: [
            Text(m.time, style: const TextStyle(fontSize: 11, color: OjColors.muted)),
            if (m.mine) ...[
              const SizedBox(width: 4),
              Text(read ? '✓✓' : '✓',
                  style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: read ? OjColors.blue : OjColors.muted)),
            ],
          ]),
        ]),
      ),
    );
  }
}
