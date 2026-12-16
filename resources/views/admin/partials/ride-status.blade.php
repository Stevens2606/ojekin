<span class="status-pill status-{{ $ride->status }}">{{ $ride->statusLabel() }}</span>
@if ($ride->status === 'cancelled' && $ride->cancelled_by === 'admin')
    <span class="tag tag-red" title="{{ $ride->cancel_reason }}">oleh admin</span>
@endif
