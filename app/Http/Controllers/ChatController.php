<?php

namespace App\Http\Controllers;

use App\Models\Ride;
use App\Models\RideMessage;
use Illuminate\Http\Request;

/**
 * Chat penumpang <-> driver per pesanan (web & API memakai controller ini).
 * Pesan baru diambil dengan polling: GET ...?after_id=<id terakhir>.
 */
class ChatController extends Controller
{
    /**
     * Ambil pesan. Tanpa ?peek=1, pesan dari lawan bicara ditandai sudah dibaca.
     * ?peek=1 hanya menghitung pesan belum dibaca (untuk badge), tanpa menandai.
     */
    public function index(Request $request, Ride $ride)
    {
        $user = $request->user();
        abort_unless($ride->hasParticipant($user), 404);

        $unread = $ride->messages()->where('sender_id', '!=', $user->id)->whereNull('read_at');

        if ($request->boolean('peek')) {
            return response()->json(['unread' => (clone $unread)->count(), 'can_send' => $ride->chatOpen()]);
        }

        (clone $unread)->update(['read_at' => now()]);

        $afterId = max(0, (int) $request->query('after_id', 0));
        $messages = $ride->messages()->with('sender:id,name')
            ->where('id', '>', $afterId)->orderBy('id')->limit(200)->get();

        // Status "dibaca" untuk pesan milikku (supaya ✓✓ ikut diperbarui)
        $readMine = $ride->messages()->where('sender_id', $user->id)->whereNotNull('read_at')->max('id');

        return response()->json([
            'messages' => $messages->map->toClientArray($user)->values(),
            'can_send' => $ride->chatOpen(),
            'read_up_to' => (int) $readMine,
            'other' => $this->otherName($ride, $user->id),
        ]);
    }

    public function store(Request $request, Ride $ride)
    {
        $user = $request->user();
        abort_unless($ride->hasParticipant($user), 404);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.RideMessage::MAX_LENGTH],
        ], ['body.required' => 'Pesan tidak boleh kosong.']);

        $body = trim(preg_replace('/\s+/u', ' ', $data['body']) ?? '');
        if ($body === '') {
            return response()->json(['message' => 'Pesan tidak boleh kosong.', 'errors' => ['body' => ['Pesan tidak boleh kosong.']]], 422);
        }

        if (! $ride->chatOpen()) {
            return response()->json(['message' => $ride->driver_id === null
                ? 'Chat bisa dipakai setelah driver menerima pesanan.'
                : 'Perjalanan sudah selesai, chat ditutup.'], 409);
        }

        $message = $ride->messages()->create(['sender_id' => $user->id, 'body' => $body]);
        $message->setRelation('sender', $user);

        return response()->json(['message' => $message->toClientArray($user)], 201);
    }

    private function otherName(Ride $ride, int $userId): ?string
    {
        $ride->loadMissing('passenger:id,name', 'driver:id,name');

        return $userId === $ride->passenger_id ? $ride->driver?->name : $ride->passenger?->name;
    }
}
