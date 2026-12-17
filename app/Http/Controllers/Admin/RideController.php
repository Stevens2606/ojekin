<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Services\Payment\RidePayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RideController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(Ride::STATUS_LABELS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = Ride::query()->with('passenger', 'driver')
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    if (ctype_digit(ltrim($term, '#'))) {
                        $w->orWhere('id', (int) ltrim($term, '#'));
                    }
                    $w->orWhere('pickup_address', 'like', "%{$term}%")
                        ->orWhere('dest_address', 'like', "%{$term}%")
                        ->orWhereHas('passenger', fn ($u) => $u->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('driver', fn ($u) => $u->where('name', 'like', "%{$term}%"));
                });
            });

        $summary = (clone $query)->toBase()->reorder()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'completed' THEN price ELSE 0 END) as revenue")
            ->first();

        return view('admin.rides.index', [
            'rides' => $query->latest()->paginate(20)->withQueryString(),
            'filters' => $filters,
            'summary' => ['total' => (int) ($summary->total ?? 0), 'revenue' => (int) ($summary->revenue ?? 0)],
        ]);
    }

    public function show(Ride $ride)
    {
        $ride->load('passenger', 'driver');

        return view('admin.rides.show', ['ride' => $ride]);
    }

    /** Admin membatalkan pesanan yang macet (mis. driver menghilang). */
    public function cancel(Request $request, Ride $ride)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ], ['reason.required' => 'Tulis alasan pembatalan.']);

        $updated = DB::transaction(function () use ($ride, $data) {
            $n = Ride::whereKey($ride->id)
                ->whereIn('status', [Ride::SEARCHING, Ride::ACCEPTED, Ride::PICKED_UP])
                ->update([
                    'status' => Ride::CANCELLED,
                    'cancelled_by' => 'admin',
                    'cancel_reason' => trim($data['reason']),
                    'cancelled_at' => now(),
                    'updated_at' => now(),
                ]);
            if ($n) {
                // Dibatalkan admin: tanpa biaya, saldo OjekinPay dikembalikan.
                RidePayment::settleCancelled(Ride::find($ride->id), 0);
            }

            return $n;
        });

        return back()->with($updated ? 'success' : 'error', $updated
            ? "Pesanan #{$ride->id} dibatalkan."
            : 'Pesanan ini sudah selesai atau sudah dibatalkan.');
    }
}
