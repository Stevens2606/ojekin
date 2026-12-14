{{-- Ringkasan bintang + ulasan terbaru driver --}}
@php $total = max(1, array_sum($profile['rating_breakdown'])); @endphp
<div class="rating-summary">
    <div class="rating-big">
        <b>{{ number_format($profile['rating']['avg'], 1, ',', '.') }}</b>
        <span class="stars-static sm">{{ str_repeat('★', (int) round($profile['rating']['avg'])) }}<span class="off">{{ str_repeat('★', 5 - (int) round($profile['rating']['avg'])) }}</span></span>
        <small>{{ $profile['rating']['count'] }} penilaian</small>
    </div>
    <div class="rating-bars">
        @foreach ($profile['rating_breakdown'] as $star => $n)
            <div class="bar-row">
                <span>{{ $star }}★</span>
                <div class="bar"><i style="width: {{ round($n / $total * 100) }}%"></i></div>
                <span>{{ $n }}</span>
            </div>
        @endforeach
    </div>
</div>
<ul class="review-list">
    @foreach ($profile['reviews'] as $r)
        <li>
            <div class="review-head">
                <b>{{ $r['by'] }}</b>
                <span class="stars-static sm">{{ str_repeat('★', $r['rating']) }}<span class="off">{{ str_repeat('★', 5 - $r['rating']) }}</span></span>
                <small class="muted">{{ $r['date'] }}</small>
            </div>
            @if ($r['review']) <p class="review-text">“{{ $r['review'] }}”</p> @endif
        </li>
    @endforeach
</ul>
