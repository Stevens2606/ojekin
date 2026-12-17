<span class="status-pill status-{{ $ride->status }}">{{ $ride->statusLabel() }}</span>
@if ($ride->status === 'cancelled' && in_array($ride->cancelled_by, ['admin', 'driver'], true))
    <span class="tag tag-red" title="{{ $ride->cancel_reason }}">oleh {{ $ride->cancelled_by }}</span>
@endif
@if ($ride->cancel_fee > 0)
    <span class="tag tag-amber" title="Biaya pembatalan">+Rp {{ number_format($ride->cancel_fee, 0, ',', '.') }}</span>
@endif
