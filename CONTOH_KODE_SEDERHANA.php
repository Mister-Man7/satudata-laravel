<?php

/**
 * File ini menunjukkan versi paling sederhana
 * dari apa yang ada di AkademikController.php
 * 
 * Gunakan ini sebagai referensi untuk memahami
 * konsep dasar sebelum belajar kode yang lebih kompleks.
 */

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ContohSederhanaController extends Controller
{
    /**
     * CONTOH 1: GET DATA DARI API (SANGAT SEDERHANA)
     * 
     * Alur:
     */
    public function contohDasarAmbilData()
    {
        $url = 'https://api.siakang.com/v2/mahasiswa/lulusan';
        $token = 'my-secret-token-123';

        $response = Http::withToken($token)
            ->acceptJson()
            ->get($url, [
                'limit' => 25,
                'page' => 1,
            ]);

        // 3. Return data ke view
        return view('list-mahasiswa', [
            'mahasiswa' => $response->json()
        ]);
    }

    /**
     * CONTOH 2: DENGAN ERROR HANDLING (LEBIH AMAN)
     * 
     * Selalu gunakan try-catch untuk API calls!
     */
    public function contohDenganErrorHandling()
    {
        try {
            // Setup request dengan timeout
            $response = Http::timeout(15)    // Tunggu maksimal 15 detik
                ->withToken('my-token')
                ->acceptJson()
                ->get('https://api.siakang.com/v2/mahasiswa/lulusan');

            if ($response->successful()) {
                $data = $response->json();
                return view('list-mahasiswa', ['mahasiswa' => $data]);
            } else {
                // Response error (status 4xx atau 5xx)
                return view('error', ['pesan' => 'API tidak responsif']);
            }

        } catch (ConnectionException $e) {
            // Koneksi timeout atau network error
            return view('error', ['pesan' => 'Jaringan terputus']);
        }
    }

    /**
     * CONTOH 3: DENGAN VALIDASI INPUT DARI USER
     * 
     * Ketika user mengirim filter (search, page, dll)
     * kita harus validasi dulu sebelum digunakan!
     */
    public function contohDenganValidasiInput($request)
    {
        $filter = $request->validate([
            'search' => 'nullable|string|max:100',  // Boleh kosong, max 100 karakter
            'page' => 'nullable|integer|min:1',     // Boleh kosong, minimal 1
        ]);

        $params = [
            'limit' => 25,
            'page' => $filter['page'] ?? 1,  // Default ke 1 jika kosong
        ];

        // Tambahkan search parameter jika ada
        if (!empty($filter['search'])) {
            $params['search'] = $filter['search'];
        }

        $response = Http::withToken('my-token')
            ->get('https://api.siakang.com/v2/mahasiswa/lulusan', $params);

        return $response->json();
    }

    /**
     * CONTOH 4: MEMBUAT FUNCTION PEMBANTU (PRIVATE FUNCTION)
     * 
     * Ini adalah cara profesional: pisahkan logic ke function terpisah
     * agar kode lebih rapi dan bisa digunakan berulang kali.
     */
    public function contohDenganPrivateFunction()
    {
        // Panggil private function
        $dataMahasiswa = $this->ambilDataDariAPI([
            'limit' => 25,
            'page' => 1,
        ]);

        return view('list-mahasiswa', ['mahasiswa' => $dataMahasiswa]);
    }

    /**
     * Private function: Ambil data dari API
     * (hanya bisa dipanggil dari dalam controller ini)
     */
    private function ambilDataDariAPI($parameter)
    {
        try {
            $response = Http::timeout(15)
                ->withToken('my-token')
                ->acceptJson()
                ->get('https://api.siakang.com/v2/mahasiswa/lulusan', $parameter);

            // Cek sukses atau tidak
            if (!$response->successful()) {
                return [];  // Return array kosong jika error
            }

            // Return data
            return $response->json();

        } catch (ConnectionException) {
            return [];  // Return array kosong jika timeout
        }
    }

    /**
     * CONTOH 5: EXTRACT DATA DARI RESPONSE
     * 
     * Kadang response API berstruktur nested (data dalam data).
     * Gunakan data_get() untuk extract dengan aman.
     */
    public function contohExtractData()
    {
        $response = Http::withToken('my-token')->get('...');
        $data = $response->json();

        // ❌ BAHAYA - Bisa error jika key tidak ada
        // $mahasiswa = $data['data'][0]['mahasiswa'];

        // ✅ AMAN - data_get() return null jika key tidak ada
        $mahasiswa = data_get($data, 'data.0.mahasiswa');

        // ✅ AMAN DENGAN DEFAULT VALUE
        $total = data_get($data, 'pagination.total', 0);  // Default ke 0
    }

    /**
     * CONTOH 6: KODE PALING LENGKAP (STANDAR PRODUKSI)
     * 
     * Ini adalah cara ideal untuk production code.
     */
    public function contohStandarProduksi($request)
    {
        $filter = $request->validate([
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
        ]);

        $params = ['limit' => 25, 'page' => $filter['page'] ?? 1];
        if (!empty($filter['search'])) {
            $params['search'] = $filter['search'];
        }

        $hasil = $this->ambilDataWithErrorHandling($params);

        return view('list-mahasiswa', [
            'mahasiswa' => $hasil['data'] ?? [],
            'tersedia' => $hasil['tersedia'],
            'pesan_error' => $hasil['pesan_error'] ?? null,
        ]);
    }

    /**
     * Private function dengan error handling lengkap
     */
    private function ambilDataWithErrorHandling($parameter)
    {
        // Validasi konfigurasi
        $baseUrl = config('services.siakang.base_url');
        $token = config('services.siakang.token');

        if (empty($baseUrl) || empty($token)) {
            return [
                'tersedia' => false,
                'data' => [],
                'pesan_error' => 'Konfigurasi API tidak lengkap',
            ];
        }

        try {
            $response = Http::connectTimeout(5)   // Timeout koneksi
                ->timeout(15)                     // Timeout total
                ->withToken($token)
                ->acceptJson()
                ->get($baseUrl . '/v2/mahasiswa/lulusan', $parameter);

            if (!$response->successful()) {
                return [
                    'tersedia' => false,
                    'data' => [],
                    'pesan_error' => 'API mengembalikan error (status ' . $response->status() . ')',
                ];
            }

            $data = $response->json();
            return [
                'tersedia' => true,
                'data' => $data,
                'pesan_error' => null,
            ];

        } catch (ConnectionException $e) {
            return [
                'tersedia' => false,
                'data' => [],
                'pesan_error' => 'Koneksi ke API timeout atau gagal',
            ];
        }
    }
}

/**
 * 
 *    - API bisa timeout
 *    - Network bisa terputus
 *    - Server bisa error
 * 
 *    - User bisa kirim data yang berbahaya
 *    - Gunakan $request->validate()
 * 
 *    - Jangan langsung json_decode
 *    - Gunakan $response->successful()
 * 
 *    - Gunakan data_get() bukan array access langsung
 *    - Sediakan default value
 * 
 *    - Kode lebih rapi
 *    - Bisa digunakan berulang kali
 *    - Lebih mudah di-test
 * 
 *    - Selalu return array dengan kunci yang sama
 *    - Mudah dihandle di view/controller lain
 */
