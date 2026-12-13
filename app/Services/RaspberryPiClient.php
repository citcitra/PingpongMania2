<?php

namespace App\Services;

use RuntimeException;

class RaspberryPiClient
{
    protected $baseUrl;
    protected $timeout;
    protected $caCertPath;

    public function __construct()
    {
        $this->baseUrl = rtrim(
            (string) config('pingpong.raspberry_url'),
            '/'
        );

        $this->timeout = max(
            1,
            (int) config('pingpong.request_timeout', 5)
        );

        $this->caCertPath = (string) config('pingpong.ca_cert', '');

        if (
            $this->baseUrl === '' ||
            strpos($this->baseUrl, 'https://') !== 0
        ) {
            throw new RuntimeException(
                'Alamat Pico WH harus menggunakan HTTPS.'
            );
        }

        if (
            $this->caCertPath === '' ||
            !is_file($this->caCertPath) ||
            !is_readable($this->caCertPath)
        ) {
            throw new RuntimeException(
                'File sertifikat CA tidak ditemukan atau tidak dapat dibaca.'
            );
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException(
                'Ekstensi cURL PHP belum aktif.'
            );
        }
    }

    /**
     * Mengambil status perangkat Pico WH.
     */
    public function status()
    {
        return $this->request('/status');
    }

    /**
     * Mengirim perintah START.
     */
    public function start(array $settings = [])
    {
        $settings['action'] = 'start';

        return $this->send($settings);
    }

    /**
     * Mengirim perintah STOP.
     */
    public function stop()
    {
        return $this->send([
            'action' => 'stop',
        ]);
    }

    /**
     * Mengirim pengaturan perangkat.
     */
    public function configure(array $settings)
    {
        $settings['action'] = 'configure';

        return $this->send($settings);
    }

    /**
     * Mengirim HTTP request ke Pico WH melalui HTTPS.
     */
    protected function request(
        $endpoint,
        $method = 'GET',
        $payload = null
    ) {
        $url = $this->baseUrl . $endpoint;

        $ch = curl_init($url);

        if ($ch === false) {
            throw new RuntimeException(
                'Gagal memulai koneksi cURL ke Pico WH.'
            );
        }

        $headers = [
            'Accept: application/json',
        ];

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,

            // Validasi sertifikat HTTPS tetap diaktifkan.
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CAINFO => $this->caCertPath,
        ];

        if ($payload !== null) {
            $json = json_encode($payload);

            if ($json === false) {
                curl_close($ch);

                throw new RuntimeException(
                    'Gagal membuat data JSON untuk Pico WH.'
                );
            }

            $options[CURLOPT_POSTFIELDS] = $json;
            $options[CURLOPT_HTTPHEADER][] =
                'Content-Type: application/json';
        }

        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);

        if ($body === false) {
            $error = curl_error($ch);

            curl_close($ch);

            throw new RuntimeException(
                'Koneksi HTTPS ke Pico WH gagal: ' . $error
            );
        }

        $httpStatus = curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );

        curl_close($ch);

        if ($httpStatus < 200 || $httpStatus >= 300) {
            throw new RuntimeException(
                'Pico WH memberikan HTTP ' .
                $httpStatus .
                '. Respons: ' .
                $body
            );
        }

        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            throw new RuntimeException(
                'Respons Pico WH bukan JSON yang valid.'
            );
        }

        if (
            isset($decoded['success']) &&
            !$decoded['success']
        ) {
            throw new RuntimeException(
                isset($decoded['message'])
                    ? $decoded['message']
                    : 'Pico WH menolak perintah.'
            );
        }

        return $decoded;
    }

    /**
     * Memvalidasi dan mengirim perintah ke Pico WH.
     */
    public function send(array $command)
    {
        $action = isset($command['action'])
            ? $command['action']
            : '';

        if (!in_array(
            $action,
            ['start', 'configure', 'stop'],
            true
        )) {
            throw new RuntimeException(
                'Perintah Pico WH tidak dikenali.'
            );
        }

        if (
            $action === 'start' ||
            $action === 'configure'
        ) {
            $required = [
                'mode',
                'speed',
                'interval_seconds',
                'direction',
            ];

            foreach ($required as $field) {
                if (
                    !isset($command[$field]) ||
                    $command[$field] === ''
                ) {
                    throw new RuntimeException(
                        'Pengaturan ' .
                        $field .
                        ' belum tersedia.'
                    );
                }
            }

            if (
                isset($command['rental_remaining_seconds']) &&
                (
                    !is_numeric(
                        $command['rental_remaining_seconds']
                    ) ||
                    (int) $command['rental_remaining_seconds'] <= 0
                )
            ) {
                throw new RuntimeException(
                    'Sisa waktu sewa harus lebih dari 0 detik.'
                );
            }
        }

        return $this->request(
            '/' . $action,
            'POST',
            $command
        );
    }
}
