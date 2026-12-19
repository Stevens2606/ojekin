<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Models\User;
use App\Services\AdminRideCancellation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['passenger', 'driver', 'admin'])],
            'status' => ['nullable', Rule::in(['active', 'pending', 'suspended'])],
        ]);

        $users = User::query()
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('vehicle_plate', 'like', "%{$term}%"));
            })
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            // Driver yang menunggu verifikasi tampil paling atas
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $counts = User::selectRaw('role, status, COUNT(*) as total')->groupBy('role', 'status')->get();

        return view('admin.users.index', [
            'users' => $users,
            'filters' => $filters,
            'counts' => [
                'passenger' => (int) $counts->where('role', 'passenger')->sum('total'),
                'driver' => (int) $counts->where('role', 'driver')->sum('total'),
                'pending' => (int) $counts->where('role', 'driver')->where('status', 'pending')->sum('total'),
                'suspended' => (int) $counts->where('status', 'suspended')->sum('total'),
            ],
        ]);
    }

    public function show(User $user)
    {
        $rides = $user->isDriver() ? $user->ridesAsDriver() : $user->ridesAsPassenger();
        $completed = (clone $rides)->where('status', Ride::COMPLETED);

        return view('admin.users.show', [
            'user' => $user,
            'profile' => $user->isAdmin() ? null : $user->publicProfile(),
            'stats' => [
                'total' => (clone $rides)->count(),
                'completed' => (clone $completed)->count(),
                'cancelled' => (clone $rides)->where('status', Ride::CANCELLED)->count(),
                'money' => (int) (clone $completed)->sum('price'),
            ],
            'rides' => $rides->with($user->isDriver() ? 'passenger' : 'driver')->latest()->limit(15)->get(),
        ]);
    }

    /** Setujui / tolak / blokir / aktifkan akun. */
    public function updateStatus(Request $request, User $user)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'Status akun admin tidak bisa diubah dari sini.');
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject', 'suspend', 'activate'])],
            'reason' => ['nullable', 'string', 'max:255', 'required_if:action,reject,suspend'],
        ], [
            'reason.required_if' => 'Tulis alasannya supaya pengguna tahu kenapa akunnya ditolak/diblokir.',
        ]);

        if ($data['action'] === 'approve' && ! $user->isPending()) {
            return back()->with('error', 'Akun ini tidak sedang menunggu verifikasi.');
        }

        $cancelled = DB::transaction(function () use ($user, $data) {
            $user->setAccountStatus(
                in_array($data['action'], ['approve', 'activate']) ? User::STATUS_ACTIVE : User::STATUS_SUSPENDED,
                in_array($data['action'], ['reject', 'suspend']) ? trim($data['reason']) : null,
            );

            return $user->isSuspended() ? AdminRideCancellation::cancelForSuspended($user) : 0;
        });

        $message = match ($data['action']) {
            'approve' => "Driver {$user->name} disetujui dan sekarang bisa menerima pesanan.",
            'reject' => "Pendaftaran driver {$user->name} ditolak.",
            'suspend' => "Akun {$user->name} diblokir.",
            'activate' => "Akun {$user->name} diaktifkan kembali.",
        };

        if ($cancelled > 0) {
            $message .= " {$cancelled} pesanan yang berjalan dibatalkan.";
        }

        return back()->with('success', $message);
    }
}
