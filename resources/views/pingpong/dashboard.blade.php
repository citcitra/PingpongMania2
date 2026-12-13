@extends('layouts.app')

@section('title', 'Dashboard — PingPong Mania')

@push('styles')
<style>
    .user-guide-panel {
        background: linear-gradient(180deg, #ffffff 0%, #fbfdff 100%);
    }

    .guide-intro {
        color: #718096;
        font-size: 12px;
        line-height: 1.6;
        margin-top: -8px;
        margin-bottom: 18px;
    }

    .guide-item {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 15px;
    }

    .guide-icon {
        width: 36px;
        height: 36px;
        flex: 0 0 36px;
        border-radius: 11px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #edf5ff;
        color: #1677f8;
        font-size: 17px;
    }

    .guide-copy strong {
        display: block;
        color: #172b45;
        font-size: 13px;
        margin: 1px 0 3px;
    }

    .guide-copy span {
        display: block;
        color: #718096;
        font-size: 12px;
        line-height: 1.5;
    }

    .guide-warning {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 11px 12px;
        margin-top: 17px;
        background: #fff8e8;
        border: 1px solid #f7e8bf;
        border-radius: 12px;
        color: #8b681c;
        font-size: 11px;
        line-height: 1.5;
    }

    .guide-warning strong {
        display: block;
        color: #795713;
        margin-bottom: 2px;
    }

    .session-status-card {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 14px;
        background: #f7faff;
        border: 1px solid #e7eff9;
        border-radius: 13px;
    }

    .session-status-icon {
        width: 36px;
        height: 36px;
        flex: 0 0 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 11px;
        background: #e8f7f0;
        color: #159568;
        font-size: 16px;
    }

    .session-status-card.is-idle .session-status-icon {
        background: #edf2f7;
        color: #718096;
    }

    .session-status-title {
        font-size: 13px;
        font-weight: 800;
        color: #172b45;
        margin-bottom: 3px;
    }

    .session-status-detail {
        color: #718096;
        font-size: 11px;
        line-height: 1.5;
    }

    .machine-action-notes {
        margin-top: 12px;
        padding: 11px 13px;
        border: 1px solid #e8eff8;
        border-radius: 12px;
        background: #f8fbff;
    }

    .machine-action-note {
        display: flex;
        align-items: flex-start;
        gap: 9px;
        color: #718096;
        font-size: 11px;
        line-height: 1.5;
    }

    .machine-action-note + .machine-action-note {
        margin-top: 7px;
        padding-top: 7px;
        border-top: 1px solid #e8eff8;
    }

    .machine-action-note strong {
        color: #34465d;
    }

    .rental-timer {
        margin-top: 12px;
        padding: 14px;
        border: 1px solid #dce9fa;
        border-radius: 13px;
        background: #f4f8ff;
    }

    .rental-timer-label {
        font-size: 11px;
        color: #718096;
        margin-bottom: 4px;
    }

    .rental-timer-value {
        font-size: 25px;
        font-weight: 800;
        letter-spacing: 1px;
        color: #1677f8;
    }

    .rental-timer-note {
        font-size: 11px;
        color: #718096;
        margin-top: 4px;
    }

    @media (max-width: 991.98px) {
        .user-guide-panel {
            height: auto !important;
        }
    }
</style>
@endpush

@section('content')

@php
    $currentUserOwnsSession = $activeSession &&
        (int) $activeSession->user_id === (int) Auth::id();

    $rentalLocked = $activeSession !== null;
@endphp

<div class="d-flex justify-content-between align-items-start flex-wrap mb-4">
    <div>
        <div class="eyebrow">DASHBOARD PENGGUNA</div>
        <h1 class="page-title">Halo, {{ Auth::user()->name }} 👋</h1>
        <div class="muted">Siap meningkatkan skill pingpong hari ini?</div>
    </div>

    <span class="control-status mt-2">
        <span id="status-dot"
            class="status-dot {{ $machineIsRunning ? 'running' : '' }}">
        </span>

        <span id="status-text">
            @if($slotPenuh)
                Mesin digunakan pengguna lain
            @elseif($machineIsRunning)
                Mesin berjalan
            @elseif($currentUserOwnsSession)
                Mesin dijeda - sewa berjalan
            @else
                Mesin tidak aktif
            @endif
        </span>
    </span>
</div>

{{-- STATISTIK --}}
<div class="row mb-4">
    <div class="col-md-4 mb-3">
        <div class="stat-card">
            <div class="stat-icon">▣</div>
            <div class="stat-number">{{ $totalSessions }}</div>
            <div class="stat-label">Sesi latihan selesai</div>
        </div>
    </div>

    <div class="col-md-4 mb-3">
        <div class="stat-card">
            <div class="stat-icon">◉</div>
            <div class="stat-number">
                {{ $averageScore === null ? '—' : number_format($averageScore, 0) . '%' }}
            </div>
            <div class="stat-label">Skor rata-rata</div>
        </div>
    </div>

    <div class="col-md-4 mb-3">
        <div class="stat-card">
            <div class="stat-icon">◷</div>
            <div class="stat-number">
                {{ floor($totalSeconds / 3600) }}j
                {{ floor(($totalSeconds % 3600) / 60) }}m
            </div>
            <div class="stat-label">Total durasi latihan selesai</div>
        </div>
    </div>
</div>

{{-- HERO --}}
<div class="hero-banner mb-4">
    <div class="eyebrow" style="color:#91c7ff">YOUR NEXT SESSION</div>
    <h3 class="mt-2">Latihan yang konsisten, progres yang nyata.</h3>
    <p class="mb-3">
        Pilih mode latihan, tentukan interval pelontaran, dan atur durasi
        sewa sebelum memulai.
    </p>
    <a href="#mode-latihan" class="btn btn-light">Atur latihan &nbsp; ↓</a>
</div>

<div class="row" id="mode-latihan">

    {{-- PENGATURAN MESIN --}}
    <div class="col-lg-7 mb-4">
        <div class="panel h-100">
            <div class="panel-title">Pengaturan Mesin</div>

            <div id="control-alert" class="alert d-none" role="alert"></div>

            @if($slotPenuh)
                <div class="alert alert-warning">
                    Mesin sedang digunakan pengguna lain. Pengaturan mesin
                    belum dapat digunakan.
                </div>
            @endif

            <form id="machine-form">

                {{-- MODE --}}
                <div class="form-group">
                    <label for="mode">Mode Latihan</label>

                    <select class="form-control"
                        id="mode"
                        name="mode"
                        {{ $slotPenuh ? 'disabled' : '' }}>

                        <option value="fixed">Fixed Mode</option>
                        <option value="sequence">Sequence Mode</option>
                        <option value="random">Random Mode</option>
                    </select>

                    <small class="muted">
                        Pilih pola latihan yang ingin digunakan.
                    </small>
                </div>

                {{-- KETERANGAN MODE --}}
                <div class="alert alert-info" id="mode-description">
                    Fixed Mode: bola diarahkan terus-menerus ke satu arah pilihan.
                </div>

                {{-- ARAH FIXED --}}
                <div class="form-group" id="fixed-direction-group">
                    <label>Arah Bola</label>

                    <div class="d-flex flex-wrap" role="group">
                        <label class="btn btn-outline-primary mr-2 mb-2">
                            <input type="radio"
                                name="direction"
                                value="left"
                                {{ $slotPenuh ? 'disabled' : '' }}>
                            Kiri
                        </label>

                        <label class="btn btn-outline-primary mr-2 mb-2">
                            <input type="radio"
                                name="direction"
                                value="center"
                                checked
                                {{ $slotPenuh ? 'disabled' : '' }}>
                            Tengah
                        </label>

                        <label class="btn btn-outline-primary mb-2">
                            <input type="radio"
                                name="direction"
                                value="right"
                                {{ $slotPenuh ? 'disabled' : '' }}>
                            Kanan
                        </label>
                    </div>
                </div>

                {{-- URUTAN SEQUENCE --}}
                <div class="form-group d-none" id="sequence-group">
                    <label for="sequence">Urutan Arah Bola</label>

                    <input type="text"
                        class="form-control"
                        id="sequence"
                        name="sequence"
                        value="right,center,left"
                        placeholder="Contoh: right,center,left"
                        {{ $slotPenuh ? 'disabled' : '' }}>

                    <small class="muted">
                        Gunakan pemisah koma. Pilihan arah:
                        right, center, left.
                    </small>

                    <div class="mt-2">
                        <strong>Contoh urutan:</strong>
                        <div class="d-flex flex-wrap mt-2">
                            <span class="badge badge-primary mr-2">Kanan</span>
                            <span class="badge badge-primary mr-2">Tengah</span>
                            <span class="badge badge-primary">Kiri</span>
                        </div>
                    </div>
                </div>

                {{-- RANDOM --}}
                <div class="alert alert-secondary d-none" id="random-description">
                    Random Mode: sistem menentukan arah bola secara acak
                    antara kiri, tengah, dan kanan.
                </div>

                {{-- KECEPATAN --}}
                <div class="form-group">
                    <label for="speed">Tingkat Kecepatan</label>

                    <select class="form-control"
                        id="speed"
                        name="speed"
                        {{ $slotPenuh ? 'disabled' : '' }}>

                        <option value="low">Rendah</option>
                        <option value="medium" selected>Sedang</option>
                        <option value="high">Tinggi</option>
                    </select>
                </div>

                {{-- INTERVAL --}}
                <div class="form-group">
                    <label for="interval_seconds">
                        Interval Pelontaran (detik)
                    </label>

                    <input type="number"
                        class="form-control"
                        id="interval_seconds"
                        name="interval_seconds"
                        value="{{ $currentUserOwnsSession ? $activeSession->interval_seconds : 2 }}"
                        min="1"
                        max="30"
                        step="1"
                        required
                        {{ $slotPenuh ? 'disabled' : '' }}>

                    <small class="muted">
                        Masukkan interval antara 1 sampai 30 detik.
                    </small>
                </div>

                {{-- DURASI SEWA --}}
                <div class="form-group">
                    <label for="rental_duration_minutes">
                        Durasi Sewa (menit)
                    </label>

                    <input type="number"
                        class="form-control"
                        id="rental_duration_minutes"
                        name="rental_duration_minutes"
                        value="{{ $currentUserOwnsSession && $activeSession->rental_duration_minutes ? $activeSession->rental_duration_minutes : 10 }}"
                        min="1"
                        max="60"
                        step="1"
                        required
                        {{ $rentalLocked ? 'disabled' : '' }}>

                    <small class="muted">
                        Tentukan durasi sewa antara 1 sampai 60 menit.
                        Waktu mulai dihitung ketika START pertama berhasil.
                    </small>

                    @if($currentUserOwnsSession)
                        <small class="text-primary d-block mt-1">
                            Durasi sewa sudah ditetapkan dan tidak dapat diubah
                            selama sesi berlangsung.
                        </small>
                    @endif
                </div>

                {{-- TOMBOL START DAN STOP --}}
                <div class="d-flex flex-wrap align-items-center mt-4">

                    <button type="button"
                        id="start-btn"
                        class="btn btn-primary mr-2 mb-2"
                        {{ $slotPenuh ? 'disabled' : '' }}>
                        ▶ {{ $currentUserOwnsSession ? 'LANJUTKAN / UPDATE' : 'START' }}
                    </button>

                    <button type="button"
                        id="stop-btn"
                        class="btn btn-danger mb-2"
                        {{ $slotPenuh ? 'disabled' : '' }}>
                        ■ STOP
                    </button>

                </div>

                {{-- PETUNJUK --}}
                <div class="machine-action-notes">
                    <div class="machine-action-note">
                        <span aria-hidden="true">▶</span>
                        <span>
                            <strong>START:</strong>
                            Memulai mesin atau melanjutkan sesi sewa yang masih aktif.
                        </span>
                    </div>

                    <div class="machine-action-note">
                        <span aria-hidden="true">■</span>
                        <span>
                            <strong>STOP:</strong>
                            Menghentikan mesin sementara. Waktu sewa tetap berjalan.
                        </span>
                    </div>
                </div>

            </form>
        </div>
    </div>

    {{-- PANDUAN DAN STATUS --}}
    <div class="col-lg-5 mb-4">
        <div class="panel user-guide-panel h-100">

            <div class="panel-title mb-2">Sebelum Memulai Latihan</div>

            <div class="guide-intro">
                Pastikan tiga hal berikut sebelum menekan START.
            </div>

            <div class="guide-item">
                <div class="guide-icon" aria-hidden="true">⏻</div>
                <div class="guide-copy">
                    <strong>Mesin siap digunakan</strong>
                    <span>Pastikan mesin dan sumber daya menyala.</span>
                </div>
            </div>

            <div class="guide-item">
                <div class="guide-icon" aria-hidden="true">🏓</div>
                <div class="guide-copy">
                    <strong>Bola tersedia</strong>
                    <span>Pastikan bola ping pong sudah disiapkan.</span>
                </div>
            </div>

            <div class="guide-item mb-0">
                <div class="guide-icon" aria-hidden="true">↗</div>
                <div class="guide-copy">
                    <strong>Area latihan aman</strong>
                    <span>Pastikan jalur pelontaran bebas dari orang dan benda.</span>
                </div>
            </div>

            <div class="guide-warning">
                <span aria-hidden="true">⚠</span>
                <div>
                    <strong>Utamakan keselamatan</strong>
                    Jauhkan tangan dari bagian mesin yang bergerak.
                    Gunakan emergency stop fisik saat darurat.
                </div>
            </div>

            <hr class="my-4">

            {{-- STATUS LATIHAN --}}
            <div class="panel-title mb-3">Status Latihan</div>

            <div class="session-status-card {{ !$activeSession ? 'is-idle' : '' }}"
                id="session-status-card">

                <div class="session-status-icon" id="session-status-icon">
                    @if($slotPenuh)
                        !
                    @elseif($machineIsRunning)
                        ▶
                    @elseif($currentUserOwnsSession)
                        Ⅱ
                    @else
                        ○
                    @endif
                </div>

                <div>
                    <div class="session-status-title" id="session-status-title">
                        @if($slotPenuh)
                            Mesin sedang digunakan
                        @elseif($machineIsRunning)
                            Mesin sedang berjalan
                        @elseif($currentUserOwnsSession)
                            Mesin dijeda
                        @else
                            Belum ada sesi aktif
                        @endif
                    </div>

                    <div class="session-status-detail" id="session-status-detail">
                        @if($slotPenuh)
                            Silakan tunggu sampai sesi pengguna lain selesai.
                        @elseif($currentUserOwnsSession)
                            {{ ucfirst($activeSession->mode) }}
                            · {{ ucfirst($activeSession->speed) }}
                            · Interval {{ $activeSession->interval_seconds }} detik
                        @elseif($machineIsRunning)
                            Mesin sedang digunakan.
                        @else
                            Atur latihanmu, lalu tekan START untuk memulai.
                        @endif
                    </div>
                </div>
            </div>

            {{-- TIMER SEWA --}}
            @if($activeSession)
                <div class="rental-timer" id="rental-timer">
                    <div class="rental-timer-label">SISA WAKTU SEWA</div>

                    <div class="rental-timer-value" id="rental-countdown">
                        --:--
                    </div>

                    <div class="rental-timer-note" id="rental-timer-note">
                        @if($slotPenuh)
                            Menunggu sesi pengguna lain selesai.
                        @elseif($machineIsRunning)
                            Waktu sewa sedang berjalan.
                        @else
                            Mesin dijeda, tetapi waktu sewa tetap berjalan.
                        @endif
                    </div>
                </div>
            @else
                <div class="rental-timer d-none" id="rental-timer">
                    <div class="rental-timer-label">SISA WAKTU SEWA</div>
                    <div class="rental-timer-value" id="rental-countdown">
                        --:--
                    </div>
                    <div class="rental-timer-note" id="rental-timer-note">
                        Waktu sewa akan dimulai setelah START berhasil.
                    </div>
                </div>
            @endif

        </div>
    </div>

</div>

{{-- RIWAYAT --}}
<div class="panel">

    <div class="d-flex justify-content-between align-items-center flex-wrap">
        <div class="panel-title mb-0">Riwayat Latihan Terbaru</div>

        <a href="{{ route('training.history') }}"
            class="btn btn-outline-primary btn-sm">
            Lihat semua
        </a>
    </div>

    <div class="table-responsive mt-3">
        <table class="table">

            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Mode</th>
                    <th>Kecepatan</th>
                    <th>Interval</th>
                    <th>Arah / Urutan</th>
                    <th>Status</th>
                    <th>Durasi</th>
                </tr>
            </thead>

            <tbody>

                @forelse($sessions as $session)

                    <tr>
                        <td>{{ $session->created_at->format('d M Y H:i') }}</td>

                        <td>
                            @if($session->mode === 'fixed')
                                Fixed Mode
                            @elseif($session->mode === 'sequence')
                                Sequence Mode
                            @elseif($session->mode === 'random')
                                Random Mode
                            @else
                                {{ ucfirst($session->mode) }}
                            @endif
                        </td>

                        <td>
                            @if($session->speed === 'low')
                                Rendah
                            @elseif($session->speed === 'medium')
                                Sedang
                            @elseif($session->speed === 'high')
                                Tinggi
                            @else
                                {{ ucfirst($session->speed) }}
                            @endif
                        </td>

                        <td>{{ $session->interval_seconds }} detik</td>

                        <td>
                            @if($session->mode === 'sequence' && $session->sequence)
                                {{ str_replace(
                                    ['right', 'center', 'left'],
                                    ['Kanan', 'Tengah', 'Kiri'],
                                    $session->sequence
                                ) }}
                            @elseif($session->mode === 'random')
                                Acak
                            @elseif($session->direction === 'left')
                                Kiri
                            @elseif($session->direction === 'center')
                                Tengah
                            @elseif($session->direction === 'right')
                                Kanan
                            @else
                                -
                            @endif
                        </td>

                        <td>{{ ucfirst($session->status) }}</td>

                        <td>
                            {{ floor($session->duration_seconds / 60) }}m
                            {{ $session->duration_seconds % 60 }}s
                        </td>
                    </tr>

                @empty

                    <tr>
                        <td colspan="7" class="text-center muted py-4">
                            Belum ada riwayat latihan.
                        </td>
                    </tr>

                @endforelse

            </tbody>
        </table>
    </div>

</div>

@endsection

@push('scripts')

<script>
(function () {

    var form = document.getElementById('machine-form');
    var alertBox = document.getElementById('control-alert');

    var mode = document.getElementById('mode');
    var fixedGroup = document.getElementById('fixed-direction-group');
    var sequenceGroup = document.getElementById('sequence-group');
    var randomDescription = document.getElementById('random-description');
    var modeDescription = document.getElementById('mode-description');

    var startButton = document.getElementById('start-btn');
    var stopButton = document.getElementById('stop-btn');

    var sessionIsActive = @json((bool) $activeSession);
    var machineIsRunning = @json((bool) $machineIsRunning);
    var slotIsFull = @json((bool) $slotPenuh);

    var remainingSeconds = @json((int) $rentalRemainingSeconds);
    var countdownInterval = null;
    var requestInProgress = false;

    var rentalInput = document.getElementById('rental_duration_minutes');

    // --------------------------------------------------
    // TAMPILAN MODE
    // --------------------------------------------------

    function updateModeDisplay() {

        var selectedMode = mode.value;

        fixedGroup.classList.add('d-none');
        sequenceGroup.classList.add('d-none');
        randomDescription.classList.add('d-none');

        if (selectedMode === 'fixed') {
            fixedGroup.classList.remove('d-none');

            modeDescription.textContent =
                'Fixed Mode: bola diarahkan terus-menerus ke satu arah pilihan.';

        } else if (selectedMode === 'sequence') {
            sequenceGroup.classList.remove('d-none');

            modeDescription.textContent =
                'Sequence Mode: bola mengikuti urutan arah yang sudah ditentukan.';

        } else if (selectedMode === 'random') {
            randomDescription.classList.remove('d-none');

            modeDescription.textContent =
                'Random Mode: arah bola ditentukan secara acak oleh sistem.';
        }
    }

    mode.addEventListener('change', updateModeDisplay);
    updateModeDisplay();

    // --------------------------------------------------
    // NOTIFIKASI
    // --------------------------------------------------

    function showMessage(message, success) {

        alertBox.className = 'alert ' +
            (success ? 'alert-success' : 'alert-danger');

        alertBox.textContent = message;
    }

    // --------------------------------------------------
    // STATUS MESIN
    // --------------------------------------------------

    function updateMachineDisplay() {

        var statusText = document.getElementById('status-text');
        var statusDot = document.getElementById('status-dot');

        var statusTitle = document.getElementById('session-status-title');
        var statusDetail = document.getElementById('session-status-detail');
        var statusIcon = document.getElementById('session-status-icon');

        var statusCard = document.getElementById('session-status-card');
        var timerNote = document.getElementById('rental-timer-note');

        if (slotIsFull) {

            statusText.textContent = 'Mesin digunakan pengguna lain';
            statusTitle.textContent = 'Mesin sedang digunakan';
            statusDetail.textContent =
                'Silakan tunggu sampai sesi pengguna lain selesai.';
            statusIcon.textContent = '!';

        } else if (machineIsRunning) {

            statusText.textContent = 'Mesin berjalan';
            statusTitle.textContent = 'Mesin sedang berjalan';
            statusDetail.textContent =
                'Pengaturan mesin sedang dijalankan.';
            statusIcon.textContent = '▶';

            timerNote.textContent = 'Waktu sewa sedang berjalan.';

        } else if (sessionIsActive) {

            statusText.textContent = 'Mesin dijeda - sewa berjalan';
            statusTitle.textContent = 'Mesin dijeda';
            statusDetail.textContent =
                'Mesin berhenti sementara. Kamu masih dapat melanjutkan sesi sewa.';
            statusIcon.textContent = 'Ⅱ';

            timerNote.textContent =
                'Mesin dijeda, tetapi waktu sewa tetap berjalan.';

        } else {

            statusText.textContent = 'Mesin tidak aktif';
            statusTitle.textContent = 'Belum ada sesi aktif';
            statusDetail.textContent =
                'Atur latihanmu, lalu tekan START untuk memulai.';
            statusIcon.textContent = '○';

            timerNote.textContent =
                'Waktu sewa akan dimulai setelah START berhasil.';
        }

        statusDot.classList.toggle('running', machineIsRunning);

        statusCard.classList.toggle(
            'is-idle',
            !sessionIsActive && !slotIsFull
        );

        startButton.disabled = slotIsFull || requestInProgress;

        // STOP tetap aktif selama tidak sedang digunakan pengguna lain.
        // Ini memungkinkan pemulihan jika Pico berjalan tanpa sesi database.
        stopButton.disabled = slotIsFull || requestInProgress;

        if (sessionIsActive) {
            rentalInput.disabled = true;
            startButton.textContent = '▶ LANJUTKAN / UPDATE';
        } else {
            rentalInput.disabled = slotIsFull;
            startButton.textContent = '▶ START';
        }
    }

    // --------------------------------------------------
    // FORMAT HITUNG MUNDUR
    // --------------------------------------------------

    function formatTime(seconds) {

        seconds = Math.max(0, seconds);

        var hours = Math.floor(seconds / 3600);
        var minutes = Math.floor((seconds % 3600) / 60);
        var secs = seconds % 60;

        function pad(value) {
            return value < 10 ? '0' + value : value;
        }

        if (hours > 0) {
            return pad(hours) + ':' +
                pad(minutes) + ':' + pad(secs);
        }

        return pad(minutes) + ':' + pad(secs);
    }

    function updateCountdownDisplay() {

        var timer = document.getElementById('rental-timer');
        var countdown = document.getElementById('rental-countdown');
        var timerNote = document.getElementById('rental-timer-note');

        if (!sessionIsActive) {
            timer.classList.add('d-none');
            return;
        }

        timer.classList.remove('d-none');

        countdown.textContent = formatTime(remainingSeconds);

        if (remainingSeconds <= 0) {
            timerNote.textContent =
                'Waktu sewa habis. Mesin menunggu proses penyelesaian otomatis oleh server.';
        }
    }

    function startCountdown(seconds) {

        if (countdownInterval) {
            clearInterval(countdownInterval);
            countdownInterval = null;
        }

        remainingSeconds = Math.max(0, parseInt(seconds, 10) || 0);

        updateCountdownDisplay();

        if (!sessionIsActive || remainingSeconds <= 0) {
            return;
        }

        countdownInterval = setInterval(function () {

            if (remainingSeconds > 0) {
                remainingSeconds--;
            }

            updateCountdownDisplay();

            if (remainingSeconds <= 0) {
                clearInterval(countdownInterval);
                countdownInterval = null;
            }

        }, 1000);
    }

    // --------------------------------------------------
    // PENGATURAN FORM
    // --------------------------------------------------

    function settings() {

        var data = {};

        new FormData(form).forEach(function (value, key) {
            data[key] = value;
        });

        if (mode.value === 'random') {
            data.direction = 'random';
        }

        if (mode.value === 'sequence') {
            data.direction = 'sequence';
        }

        return data;
    }

    // --------------------------------------------------
    // KIRIM PERINTAH
    // --------------------------------------------------

    function send(action) {

        if (requestInProgress) {
            return;
        }

        if (slotIsFull) {
            showMessage(
                'Mesin sedang digunakan pengguna lain.',
                false
            );
            return;
        }

        var payload = {};

        if (action === 'start') {

            payload = settings();

            var interval = parseInt(payload.interval_seconds, 10);

            if (
                !Number.isInteger(interval) ||
                interval < 1 ||
                interval > 30
            ) {
                showMessage(
                    'Interval pelontaran harus antara 1 sampai 30 detik.',
                    false
                );
                return;
            }

            if (!sessionIsActive) {

                var rentalDuration = parseInt(
                    payload.rental_duration_minutes,
                    10
                );

                if (
                    !Number.isInteger(rentalDuration) ||
                    rentalDuration < 1 ||
                    rentalDuration > 60
                ) {
                    showMessage(
                        'Durasi sewa harus antara 1 sampai 60 menit.',
                        false
                    );
                    return;
                }
            }

            payload.action = 'start';

        } else {
            payload.action = 'stop';
        }

        console.log('DATA DIKIRIM KE LARAVEL:', payload);

        requestInProgress = true;
        updateMachineDisplay();

        var endpoint = action === 'stop'
            ? '{{ route('machine.stop') }}'
            : '{{ route('machine.control') }}';

        fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document
                    .querySelector('meta[name="csrf-token"]')
                    .getAttribute('content')
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        })

        .then(function (response) {

            return response.json().then(function (body) {

                if (!response.ok || body.success === false) {
                    throw new Error(
                        body.message || 'Perintah gagal dikirim.'
                    );
                }

                return body;
            });

        })

        .then(function (body) {

            showMessage(
                body.message || 'Perintah berhasil diterima.',
                true
            );

            if (action === 'start') {

                sessionIsActive = true;
                machineIsRunning = true;

                if (body.rental_expires_at) {

                    var expiry = new Date(
                        body.rental_expires_at.replace(' ', 'T')
                    ).getTime();

                    if (!isNaN(expiry)) {
                        remainingSeconds = Math.max(
                            0,
                            Math.floor((expiry - Date.now()) / 1000)
                        );
                    }
                } else if (body.rental_remaining_seconds !== undefined) {

                    remainingSeconds = parseInt(
                        body.rental_remaining_seconds,
                        10
                    ) || 0;
                }

                rentalInput.disabled = true;

                startCountdown(remainingSeconds);
            }

            if (action === 'stop') {

                // Ikuti status sesi yang dikembalikan Laravel.
                sessionIsActive = body.rental_active === true;
                machineIsRunning = false;

                if (!sessionIsActive) {

                    remainingSeconds = 0;

                    if (countdownInterval) {
                        clearInterval(countdownInterval);
                        countdownInterval = null;
                    }

                    rentalInput.disabled = false;
                }
            }

            updateMachineDisplay();
            updateCountdownDisplay();

        })

        .catch(function (error) {

            showMessage(
                error.message ||
                'Terjadi kesalahan koneksi. Periksa status Pico WH sebelum mencoba kembali.',
                false
            );

            // Jangan menganggap mesin sudah STOPPED atau sesi sudah aktif
            // hanya berdasarkan kegagalan respons HTTP.
            console.error('Kesalahan perintah mesin:', error);

        })

        .finally(function () {

            requestInProgress = false;
            updateMachineDisplay();

        });
    }

    // --------------------------------------------------
    // TOMBOL START DAN STOP
    // --------------------------------------------------

    startButton.addEventListener('click', function () {
        send('start');
    });

    stopButton.addEventListener('click', function () {
        send('stop');
    });

    // --------------------------------------------------
    // INISIALISASI DASHBOARD
    // --------------------------------------------------

    updateMachineDisplay();

    if (sessionIsActive) {
        startCountdown(remainingSeconds);
    }

})();
</script>

@endpush
