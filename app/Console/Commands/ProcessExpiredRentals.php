<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Models\TrainingSession;
use App\Services\RaspberryPiClient;
use App\WaitingList;
use App\Mail\WaitingListApprovedMail;
use Illuminate\Support\Facades\Mail;

class ProcessExpiredRentals extends Command
{
    protected $signature = 'rentals:process-expired';

    protected $description = 'Mengakhiri sesi sewa yang sudah melewati batas waktu';

    public function handle(RaspberryPiClient $raspberry)
    {
        $expiredSessions = TrainingSession::where('status', 'running')
            ->whereNotNull('rental_expires_at')
            ->where('rental_expires_at', '<=', Carbon::now())
            ->orderBy('id', 'asc')
            ->get();

        if ($expiredSessions->isEmpty()) {
            $this->info('Tidak ada sesi sewa yang kedaluwarsa.');
            return 0;
        }

        foreach ($expiredSessions as $session) {

            // --------------------------------------------------
            // PASTIKAN PICO MENERIMA PERINTAH STOP
            // --------------------------------------------------

            try {
                $stopResponse = $raspberry->send([
                    'action' => 'stop',
                    'request_id' => bin2hex(random_bytes(16)),
                ]);

                $this->info(
                    'Perintah STOP dikirim untuk sesi ID ' . $session->id
                );

            } catch (\Throwable $e) {
                $this->error(
                    'Gagal mengirim STOP ke Pico untuk sesi ID ' .
                    $session->id . ': ' . $e->getMessage()
                );

                // Jangan tutup sesi dan jangan berikan antrean
                // jika perintah STOP gagal dikirim.
                continue;
            }

            // --------------------------------------------------
            // TUTUP SESI DAN PROSES ANTREAN
            // --------------------------------------------------

            $approvedUser = null;

            try {
                $processed = DB::transaction(function () use (
                    $session,
                    &$approvedUser
                ) {
                    $lockedSession = TrainingSession::where('id', $session->id)
                        ->where('status', 'running')
                        ->lockForUpdate()
                        ->first();

                    if (
                        !$lockedSession ||
                        !$lockedSession->rental_expires_at
                    ) {
                        return false;
                    }

                    $now = Carbon::now();

                    // Periksa kembali waktu kedaluwarsa.
                    if ($lockedSession->rental_expires_at->gt($now)) {
                        return false;
                    }

                    // --------------------------------------------------
                    // HITUNG DURASI MESIN YANG BENAR-BENAR BERJALAN
                    // --------------------------------------------------

                    $totalRunningSeconds = (int) $lockedSession->duration_seconds;

                    if ($lockedSession->machine_started_at) {
                        $elapsedSeconds = max(
                            0,
                            $now->timestamp -
                            $lockedSession->machine_started_at->timestamp
                        );

                        $totalRunningSeconds += $elapsedSeconds;
                    }

                    // --------------------------------------------------
                    // SELESAIKAN SESI SEWA
                    // --------------------------------------------------

                    $lockedSession->duration_seconds = $totalRunningSeconds;
                    $lockedSession->machine_status = 'stopped';
                    $lockedSession->machine_started_at = null;
                    $lockedSession->status = 'completed';
                    $lockedSession->ended_at = $now;

                    $lockedSession->save();

                    // --------------------------------------------------
                    // SETUJUI ANTREAN BERIKUTNYA
                    // --------------------------------------------------

                    $nextQueue = WaitingList::where('slot_id', 1)
                        ->where('status', 'waiting')
                        ->where('position', 1)
                        ->lockForUpdate()
                        ->first();

                    if ($nextQueue) {
                        $nextQueue->update([
                            'status' => 'approved',
                            'position' => 0,
                        ]);

                        $approvedUser = $nextQueue->user;

                        // Geser posisi antrean berikutnya.
                        $remainingQueues = WaitingList::where('slot_id', 1)
                            ->where('status', 'waiting')
                            ->orderBy('position', 'asc')
                            ->get();

                        foreach ($remainingQueues as $queue) {
                            $queue->decrement('position');
                        }
                    }

                    return true;
                });

                if (!$processed) {
                    continue;
                }

                // --------------------------------------------------
                // KIRIM EMAIL SETELAH TRANSAKSI BERHASIL
                // --------------------------------------------------

                if ($approvedUser) {
                    try {
                        Mail::to($approvedUser->email)
                            ->send(
                                new WaitingListApprovedMail($approvedUser)
                            );

                        $this->info(
                            'Email persetujuan antrean dikirim kepada ' .
                            $approvedUser->email
                        );

                    } catch (\Throwable $mailException) {
                        $this->error(
                            'Sesi selesai, tetapi email gagal dikirim: ' .
                            $mailException->getMessage()
                        );
                    }
                }

                $this->info(
                    'Sesi sewa ID ' . $session->id .
                    ' berhasil diselesaikan.'
                );

            } catch (\Throwable $e) {
                $this->error(
                    'Gagal memproses sesi ID ' .
                    $session->id . ': ' . $e->getMessage()
                );

                continue;
            }
        }

        return 0;
    }
}
