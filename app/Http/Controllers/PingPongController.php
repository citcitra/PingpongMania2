<?php

namespace App\Http\Controllers;

use App\Models\TrainingSession;
use App\Services\RaspberryPiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;
use App\WaitingList;
use App\Mail\WaitingListApprovedMail;
use Illuminate\Support\Facades\Mail;

class PingPongController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    // ==================================================
    // PEMERIKSAAN HAK AKSES
    // ==================================================

    private function ensureUserCanControl()
    {
        if (auth()->user()->role !== 'user') {
            abort(403, 'Hanya pengguna yang dapat mengontrol mesin.');
        }
    }

    // ==================================================
    // PENYELESAIAN OTOMATIS SESI YANG KEDALUWARSA
    // ==================================================

    private function finalizeExpiredSessions($forceSessionId = null)
    {
        $now = Carbon::now();

        DB::transaction(function () use ($now, $forceSessionId) {

            $query = TrainingSession::where('status', 'running');

            if ($forceSessionId !== null) {
                $query->where('id', $forceSessionId);
            } else {
                $query->whereNotNull('rental_expires_at')
                    ->where('rental_expires_at', '<=', $now);
            }

            $expiredSessions = $query
                ->lockForUpdate()
                ->get();

            foreach ($expiredSessions as $session) {

                // Hitung sisa waktu mesin yang benar-benar berjalan.
                if ($session->machine_started_at) {
                    $runningSeconds = max(
                        0,
                        $session->machine_started_at->diffInSeconds(
                            $now
                        )
                    );

                    $session->duration_seconds =
                        (int) $session->duration_seconds + $runningSeconds;
                }

                // Selesaikan sesi sewa.
                $session->status = 'expired';
                $session->machine_status = 'stopped';
                $session->machine_started_at = null;
                $session->ended_at = $now;

                $session->save();
            }
        });
    }

    // ==================================================
    // DASHBOARD
    // ==================================================

    public function dashboard()
    {
        $userId = auth()->id();

        // Selesaikan sesi yang sudah melewati waktu sewa.
        $this->finalizeExpiredSessions();

        $sessions = TrainingSession::where('user_id', $userId)
            ->latest()
            ->limit(8)
            ->get();

        $totalSessions = TrainingSession::where('user_id', $userId)
            ->where('status', 'completed')
            ->count();

        $averageScore = TrainingSession::where('user_id', $userId)
            ->whereNotNull('score')
            ->avg('score');

        $totalSeconds = (int) TrainingSession::where('user_id', $userId)
            ->where('status', 'completed')
            ->sum('duration_seconds');

        // Hanya sesi yang belum melewati batas waktu
        // yang boleh dianggap sebagai sesi aktif.
        $activeSession = TrainingSession::where('status', 'running')
            ->whereNotNull('rental_expires_at')
            ->where('rental_expires_at', '>', Carbon::now())
            ->latest()
            ->first();

        $slotId = 1;
        $slotPenuh = false;
        $rentalRemainingSeconds = 0;
        $machineIsRunning = false;

        if ($activeSession) {

            if ((int) $activeSession->user_id !== (int) $userId) {
                $slotPenuh = true;
            }

            if ($activeSession->rental_expires_at) {
                $rentalRemainingSeconds = max(
                    0,
                    Carbon::now()->diffInSeconds(
                        $activeSession->rental_expires_at,
                        false
                    )
                );
            }

            $machineIsRunning =
                $activeSession->machine_status === 'running';
        }

        return view('pingpong.dashboard', compact(
            'sessions',
            'totalSessions',
            'averageScore',
            'totalSeconds',
            'activeSession',
            'slotId',
            'slotPenuh',
            'rentalRemainingSeconds',
            'machineIsRunning'
        ));
    }

    // ==================================================
    // STOP MESIN
    // STOP TIDAK MENGAKHIRI WAKTU SEWA
    // ==================================================

    public function stop(RaspberryPiClient $raspberry)
    {
        $this->ensureUserCanControl();

        $userId = auth()->id();

        // Selesaikan sesi yang sudah kedaluwarsa dahulu.
        $this->finalizeExpiredSessions();

        $active = TrainingSession::where('status', 'running')
            ->latest()
            ->first();

        if (
            $active &&
            (int) $active->user_id !== (int) $userId
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Mesin sedang digunakan oleh pengguna lain.'
            ], 409);
        }

        // Kirim perintah STOP ke Pico WH.
        try {
            $reply = $raspberry->send([
                'action' => 'stop',
                'request_id' => bin2hex(random_bytes(16)),
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghentikan mesin melalui Pico WH: ' .
                    $e->getMessage()
            ], 502);
        }

        if (!$active) {
            return response()->json([
                'success' => true,
                'message' => 'Perintah STOP berhasil dikirim. Tidak ada sesi sewa aktif.',
                'rental_active' => false,
                'machine_status' => 'stopped',
                'device' => $reply
            ]);
        }

        try {
            DB::transaction(function () use ($active, $userId) {

                $session = TrainingSession::where('id', $active->id)
                    ->where('status', 'running')
                    ->lockForUpdate()
                    ->first();

                if (!$session) {
                    return;
                }

                if ((int) $session->user_id !== (int) $userId) {
                    throw new RuntimeException(
                        'Sesi sedang digunakan pengguna lain.'
                    );
                }

                $stoppedAt = Carbon::now();

                if ($session->machine_started_at) {

                    $runningSeconds = max(
                        0,
                        $session->machine_started_at->diffInSeconds(
                            $stoppedAt
                        )
                    );

                    $session->duration_seconds =
                        (int) $session->duration_seconds + $runningSeconds;
                }

                // STOP hanya menjeda mesin.
                // Masa sewa tetap berjalan.
                $session->machine_status = 'stopped';
                $session->machine_started_at = null;

                $session->save();
            });

        } catch (Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Mesin sudah menerima STOP, tetapi pencatatan database gagal: ' .
                    $e->getMessage()
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Mesin dihentikan sementara. Waktu sewa tetap berjalan.',
            'rental_active' => true,
            'machine_status' => 'stopped',
            'device' => $reply
        ]);
    }

    // ==================================================
    // RIWAYAT LATIHAN
    // ==================================================

    public function history(Request $request)
    {
        // Selesaikan sesi kedaluwarsa sebelum menampilkan riwayat.
        $this->finalizeExpiredSessions();

        $query = TrainingSession::where('user_id', auth()->id())
            ->latest();

        if ($request->filled('mode')) {
            $query->where('mode', $request->input('mode'));
        }

        if ($request->filled('date')) {
            $query->whereDate(
                'created_at',
                $request->input('date')
            );
        }

        $sessions = $query->paginate(15)
            ->appends($request->only('mode', 'date'));

        return view('pingpong.history', compact('sessions'));
    }

    // ==================================================
    // START / RESUME / PERBARUI PENGATURAN
    // ==================================================

    public function control(
        Request $request,
        RaspberryPiClient $raspberry
    ) {
        $this->ensureUserCanControl();

        $userId = auth()->id();

        // --------------------------------------------------
        // NORMALISASI MODE DAN ARAH
        // --------------------------------------------------

        $mode = strtolower(trim(
            (string) $request->input('mode')
        ));

        if ($mode === 'sequence') {
            $request->merge([
                'direction' => 'sequence'
            ]);
        } elseif ($mode === 'random') {
            $request->merge([
                'direction' => 'random'
            ]);
        } else {
            $request->merge([
                'direction' => strtolower(trim(
                    (string) $request->input('direction')
                ))
            ]);
        }

        // --------------------------------------------------
        // NORMALISASI SEQUENCE
        // --------------------------------------------------

        if ($mode === 'sequence') {

            $rawSequence = (string) $request->input(
                'sequence',
                ''
            );

            $directions = array_map(function ($item) {

                $item = strtolower(trim($item));

                $mapping = [
                    'kiri' => 'left',
                    'left' => 'left',
                    'tengah' => 'center',
                    'center' => 'center',
                    'kanan' => 'right',
                    'right' => 'right',
                ];

                return isset($mapping[$item])
                    ? $mapping[$item]
                    : $item;

            }, explode(',', $rawSequence));

            $request->merge([
                'sequence' => implode(',', $directions)
            ]);
        }

        // --------------------------------------------------
        // VALIDASI INPUT
        // --------------------------------------------------

        $data = $request->validate([
            'action' => 'required|in:start',
            'mode' => 'required|in:fixed,sequence,random',
            'speed' => 'required|in:low,medium,high',
            'interval_seconds' => 'required|integer|min:1|max:30',
            'direction' => 'required|in:left,center,right,random,sequence',
            'sequence' => 'nullable|string|max:500',
            'rental_duration_minutes' => 'nullable|integer|min:1|max:60',
        ]);

        // --------------------------------------------------
        // VALIDASI MODE
        // --------------------------------------------------

        $sequenceString = null;

        if ($data['mode'] === 'fixed') {

            if (!in_array(
                $data['direction'],
                ['left', 'center', 'right'],
                true
            )) {
                return response()->json([
                    'success' => false,
                    'message' => 'Arah Fixed Mode tidak valid.'
                ], 422);
            }

        } elseif ($data['mode'] === 'sequence') {

            if (empty($data['sequence'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Urutan Sequence Mode belum diisi.'
                ], 422);
            }

            $directions = array_map(
                'trim',
                explode(',', $data['sequence'])
            );

            if (
                count($directions) < 2 ||
                count($directions) > 20
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Urutan harus berisi minimal 2 dan maksimal 20 arah.'
                ], 422);
            }

            foreach ($directions as $direction) {

                if (!in_array(
                    $direction,
                    ['left', 'center', 'right'],
                    true
                )) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Urutan hanya boleh menggunakan kiri, tengah, dan kanan.'
                    ], 422);
                }
            }

            $sequenceString = implode(',', $directions);

        } elseif ($data['mode'] === 'random') {

            if ($data['direction'] !== 'random') {
                return response()->json([
                    'success' => false,
                    'message' => 'Arah Random Mode tidak valid.'
                ], 422);
            }
        }

        // --------------------------------------------------
        // SELESAIKAN SESI LAMA YANG SUDAH KEDALUWARSA
        // --------------------------------------------------

        $this->finalizeExpiredSessions();

        // --------------------------------------------------
        // PERIKSA SESI SEWA GLOBAL
        // --------------------------------------------------

        $globalActive = TrainingSession::where('status', 'running')
            ->latest()
            ->first();

        if (
            $globalActive &&
            (int) $globalActive->user_id !== (int) $userId
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Mesin sedang digunakan pengguna lain. Silakan tunggu sampai waktu sewanya selesai.'
            ], 409);
        }

        $isExistingRental = $globalActive !== null;

        $checkTime = Carbon::now();

        // --------------------------------------------------
        // TENTUKAN DURASI DAN SISA WAKTU SEWA
        // --------------------------------------------------

        $rentalMinutes = 0;
        $rentalRemainingSeconds = 0;
        $rentalSessionNew = !$isExistingRental;

        if (!$isExistingRental) {

            if (
                empty($data['rental_duration_minutes']) ||
                (int) $data['rental_duration_minutes'] < 1 ||
                (int) $data['rental_duration_minutes'] > 60
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Masukkan durasi sewa antara 1 sampai 60 menit.'
                ], 422);
            }

            $rentalMinutes = (int) $data['rental_duration_minutes'];

            $rentalRemainingSeconds = $rentalMinutes * 60;

        } else {

            if (
                !$globalActive->rental_expires_at ||
                $globalActive->rental_expires_at->lte($checkTime)
            ) {

                // Jika timer Pico sudah berakhir tetapi database
                // belum sempat memperbarui status sesi, paksa
                // penyelesaian sesi lama.
                $this->finalizeExpiredSessions($globalActive->id);

                return response()->json([
                    'success' => false,
                    'message' => 'Waktu sewa sudah berakhir. Sesi lama telah diselesaikan. Silakan muat ulang dashboard untuk memulai sesi baru.'
                ], 409);
            }

            $remaining = $checkTime->diffInSeconds(
                $globalActive->rental_expires_at,
                false
            );

            $rentalRemainingSeconds = max(
                0,
                (int) $remaining
            );

            if ($rentalRemainingSeconds <= 0) {
                $this->finalizeExpiredSessions($globalActive->id);

                return response()->json([
                    'success' => false,
                    'message' => 'Waktu sewa sudah berakhir. Silakan muat ulang dashboard untuk memulai sesi baru.'
                ], 409);
            }
        }

        // --------------------------------------------------
        // PERIKSA STATUS PICO WH
        // --------------------------------------------------

        try {

            $deviceStatus = $raspberry->status();

        } catch (Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Gagal memeriksa status Pico WH: ' .
                    $e->getMessage()
            ], 502);
        }

        $deviceRunning = (
            isset($deviceStatus['status']) &&
            strtoupper($deviceStatus['status']) === 'RUNNING'
        );

        $deviceRentalExpired = (
            isset($deviceStatus['rental_expired']) &&
            $deviceStatus['rental_expired'] === true
        );

        // Jika Pico menyatakan timer telah berakhir,
        // akhiri sesi lama di database.
        if ($isExistingRental && $deviceRentalExpired) {

            $this->finalizeExpiredSessions($globalActive->id);

            return response()->json([
                'success' => false,
                'message' => 'Waktu sewa sudah berakhir. Sesi lama telah diselesaikan. Silakan muat ulang dashboard untuk memulai sesi baru.'
            ], 409);
        }

        // Pico berjalan tetapi tidak ada sesi di database.
        // Jangan kirim START kedua kali.
        if ($deviceRunning && !$globalActive) {

            return response()->json([
                'success' => false,
                'message' => 'Pico WH sedang berjalan tetapi sesi sewa belum tercatat. Periksa status mesin terlebih dahulu.'
            ], 409);
        }

        // --------------------------------------------------
        // TENTUKAN START ATAU CONFIGURE
        // --------------------------------------------------

        if (!$globalActive) {
            $action = 'start';
        } elseif ($deviceRunning) {
            $action = 'configure';
        } else {
            $action = 'start';
        }

        // --------------------------------------------------
        // SIAPKAN PERINTAH KE PICO WH
        // --------------------------------------------------

        $command = [
            'action' => $action,
            'request_id' => bin2hex(random_bytes(16)),

            'mode' => $data['mode'],
            'speed' => $data['speed'],
            'interval_seconds' => (int) $data['interval_seconds'],
            'direction' => $data['direction'],
            'sequence' => $sequenceString,

            'rental_remaining_seconds' =>
                (int) $rentalRemainingSeconds,

            'rental_session_new' => $rentalSessionNew,
        ];

        // --------------------------------------------------
        // KIRIM PERINTAH KE PICO WH
        // --------------------------------------------------

        try {

            $deviceReply = $raspberry->send($command);

        } catch (Throwable $e) {

            $stopAttempted = false;
            $stopError = null;

            if ($action === 'start') {

                try {

                    $raspberry->send([
                        'action' => 'stop',
                        'request_id' => bin2hex(random_bytes(16)),
                    ]);

                    $stopAttempted = true;

                } catch (Throwable $stopException) {

                    $stopError = $stopException->getMessage();
                }
            }

            return response()->json([
                'success' => false,
                'message' => 'Komunikasi dengan Pico WH gagal: ' .
                    $e->getMessage() .
                    ($stopAttempted
                        ? ' Perintah STOP pengaman berhasil dikirim.'
                        : ' Status mesin perlu diperiksa melalui Pico WH.' .
                            ($stopError ? ' Detail STOP: ' . $stopError : '')
                    ),
                'safety_stop_attempted' => $stopAttempted,
            ], 502);
        }

        $commandSucceededAt = Carbon::now();

        // --------------------------------------------------
        // HITUNG WAKTU KEDALUWARSA SEWA
        // --------------------------------------------------

        if (!$isExistingRental) {

            $rentalExpiresAt = $commandSucceededAt
                ->copy()
                ->addMinutes($rentalMinutes);

        } else {

            $rentalExpiresAt = $globalActive->rental_expires_at;
        }

        // --------------------------------------------------
        // SIMPAN / PERBARUI SESI SEWA
        // --------------------------------------------------

        try {

            DB::transaction(function () use (
                $userId,
                $data,
                $sequenceString,
                $action,
                $commandSucceededAt,
                $rentalMinutes
            ) {

                $active = TrainingSession::where('status', 'running')
                    ->latest()
                    ->lockForUpdate()
                    ->first();

                if (
                    $active &&
                    (int) $active->user_id !== (int) $userId
                ) {
                    throw new RuntimeException(
                        'Sesi sedang digunakan pengguna lain.'
                    );
                }

                if ($active) {

                    if (
                        !$active->rental_expires_at ||
                        $active->rental_expires_at->lte($commandSucceededAt)
                    ) {
                        throw new RuntimeException(
                            'Waktu sewa sudah habis. Sesi tidak dapat dilanjutkan.'
                        );
                    }

                    $active->mode = $data['mode'];
                    $active->speed = $data['speed'];
                    $active->interval_seconds =
                        (int) $data['interval_seconds'];
                    $active->direction = $data['direction'];
                    $active->sequence = $sequenceString;

                    if (
                        $action === 'start' ||
                        !$active->machine_started_at
                    ) {
                        $active->machine_started_at =
                            $commandSucceededAt;
                    }

                    $active->machine_status = 'running';
                    $active->save();

                } else {

                    $newExpiry = $commandSucceededAt
                        ->copy()
                        ->addMinutes($rentalMinutes);

                    TrainingSession::create([
                        'user_id' => $userId,

                        'mode' => $data['mode'],
                        'speed' => $data['speed'],
                        'interval_seconds' =>
                            (int) $data['interval_seconds'],
                        'direction' => $data['direction'],
                        'sequence' => $sequenceString,

                        'rental_duration_minutes' => $rentalMinutes,
                        'rental_expires_at' => $newExpiry,

                        'status' => 'running',
                        'machine_status' => 'running',

                        'started_at' => $commandSucceededAt,
                        'machine_started_at' => $commandSucceededAt,

                        'duration_seconds' => 0,
                    ]);
                }
            });

        } catch (Throwable $e) {

            $stopAttempted = false;
            $stopError = null;

            try {

                $raspberry->send([
                    'action' => 'stop',
                    'request_id' => bin2hex(random_bytes(16)),
                ]);

                $stopAttempted = true;

            } catch (Throwable $stopException) {

                $stopError = $stopException->getMessage();
            }

            return response()->json([
                'success' => false,
                'message' => 'Perintah perangkat berhasil dikirim, tetapi pencatatan sesi gagal. ' .
                    ($stopAttempted
                        ? 'Perintah STOP pengaman berhasil dikirim. '
                        : 'Status mesin harus diperiksa secara langsung. ') .
                    'Detail: ' . $e->getMessage() .
                    ($stopError ? ' Detail STOP: ' . $stopError : ''),
                'safety_stop_attempted' => $stopAttempted,
            ], 500);
        }

        // --------------------------------------------------
        // RESPONSE
        // --------------------------------------------------

        if (!$isExistingRental) {

            $message = 'Mesin berhasil dimulai. Waktu sewa mulai dihitung.';

        } elseif ($action === 'start') {

            $message = 'Mesin berhasil dijalankan kembali. Waktu sewa melanjutkan sesi sebelumnya.';

        } else {

            $message = 'Pengaturan berhasil diperbarui. Mesin tetap berjalan.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'session_updated' => $isExistingRental,
            'rental_active' => true,
            'rental_remaining_seconds' => (int) $rentalRemainingSeconds,
            'rental_expires_at' => $rentalExpiresAt,
            'device' => $deviceReply,
        ]);
    }
}
