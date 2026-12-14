{{-- Tombol zoom cepat ke titik di peta (diisi & ditampilkan oleh JavaScript) --}}
<div class="zoom-bar" id="zoom-bar" role="group" aria-label="Zoom ke lokasi" hidden>
    <button type="button" data-zoom="pickup" title="Zoom ke titik jemput" hidden>
        <span class="zdot pickup"></span><span class="zlabel">Jemput</span>
    </button>
    <button type="button" data-zoom="dest" title="Zoom ke tujuan" hidden>
        <span class="zdot dest"></span><span class="zlabel">Tujuan</span>
    </button>
    @if (!empty($withDriver))
        <button type="button" data-zoom="driver" title="Zoom ke posisi driver" hidden>
            <span class="zico">🏍️</span><span class="zlabel">Driver</span>
        </button>
    @endif
    <button type="button" data-zoom="route" title="Lihat seluruh rute" hidden>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span class="zlabel">Rute</span>
    </button>
</div>
