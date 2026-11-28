<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class AkademikController extends Controller
{
    /**
     * Menampilkan halaman akademik dengan statistik mahasiswa
     *
     */
    public function index(): View
    {
        $hasilApi = $this->getDataLulusan([
            'limit' => 1,    // Batasi hanya 1 baris (cukup untuk ambil total)
            'page' => 1,     // Halaman pertama
        ]);

        $totalLulusan = null;
        $statusLulusan = 'API tidak tersedia';

        // Jika API berhasil, ambil total mahasiswa lulus
        if ($hasilApi['tersedia']) {
            $totalLulusan = $hasilApi['total'];
            $statusLulusan = 'Tersambung API';
        }

        // Setiap item merupakan satu kartu/box yang menampilkan jumlah mahasiswa
        $stats = [
            [
                'title' => 'Total Mahasiswa',
                'value' => null,                           // Nilai tidak tersedia
                'description' => 'Seluruh mahasiswa terdaftar.',
                'status' => 'Belum tersedia',
                'href' => null,                            // Tombol tidak aktif
                'iconBg' => 'bg-blue-50',                  // Background icon warna biru
                'iconColor' => 'text-blue-600',            // Warna icon biru
            ],
            [
                'title' => 'Mahasiswa Aktif',
                'value' => null,
                'description' => 'Mahasiswa dengan status aktif kuliah.',
                'status' => 'Belum tersedia',
                'href' => null,
                'iconBg' => 'bg-emerald-50',
                'iconColor' => 'text-emerald-600',
            ],
            [
                'title' => 'Mahasiswa Tidak Aktif',
                'value' => null,
                'description' => 'Mahasiswa nonaktif, cuti, atau tidak aktif.',
                'status' => 'Belum tersedia',
                'href' => null,
                'iconBg' => 'bg-amber-50',
                'iconColor' => 'text-amber-600',
            ],
            [
                'title' => 'Mahasiswa Lulus',
                'value' => $totalLulusan,                  // Ini dari API yang berhasil diambil
                'description' => 'Seluruh mahasiswa dengan status lulus.',
                'status' => $statusLulusan,                // Status koneksi API
                'href' => route('akademik.mahasiswa-lulus'), // Link ke halaman detail
                'iconBg' => 'bg-indigo-50',
                'iconColor' => 'text-indigo-600',
            ],
            [
                'title' => 'Mahasiswa Baru',
                'value' => null,
                'description' => 'Mahasiswa periode masuk terbaru.',
                'status' => 'Belum tersedia',
                'href' => null,
                'iconBg' => 'bg-purple-50',
                'iconColor' => 'text-purple-600',
            ],
        ];

        return view('akademik', [
            'title' => 'Akademik',
            'stats' => $stats,
        ]);
    }

    /**
     * Menampilkan halaman list mahasiswa lulus dengan filter
     *
     */
    public function mahasiswaLulus(Request $request): View
    {
        // Ini mengamankan aplikasi dari input yang tidak valid/berbahaya
        $filter = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],           // Bisa kosong, teks max 100 karakter
            'kode_prodi' => ['nullable', 'string', 'max:20'],        // Kode program studi
            'angkatan' => ['nullable', 'integer', 'between:1900,'.(now()->year + 1)], // Tahun masuk
            'tahun_lulus' => ['nullable', 'integer', 'between:1900,'.(now()->year + 1)], // Tahun lulus
            'page' => ['nullable', 'integer', 'min:1'],              // Nomor halaman (minimal 1)
        ]);

        $parameterApi = [
            'limit' => 25,                    // Tampilkan 25 data per halaman
            'page' => $filter['page'] ?? 1,  // Halaman default ke-1 jika tidak ada
        ];

        if (! empty($filter['search'])) {
            $parameterApi['search'] = $filter['search'];
        }

        if (! empty($filter['kode_prodi'])) {
            $parameterApi['kode_prodi'] = $filter['kode_prodi'];
        }

        if (! empty($filter['angkatan'])) {
            $parameterApi['angkatan'] = $filter['angkatan'];
        }

        if (! empty($filter['tahun_lulus'])) {
            $parameterApi['tahun_lulus'] = $filter['tahun_lulus'];
        }

        $hasilApi = $this->getDataLulusan($parameterApi);

        return view('mahasiswa-lulus', [
            'title' => 'Mahasiswa Lulus',
            'mahasiswa' => $hasilApi['data'],      // Data mahasiswa dalam bentuk array
            'result' => $hasilApi,                  // Info pagination (total, halaman, dll)
        ]);
    }

    /**
     * FUNGSI PRIVATE: Mengambil data mahasiswa lulus dari API SIAKANG
     *
     * @param  array<string, int|string>  $parameter  - Parameter filter untuk API
     * @return array<string, mixed> - Hasil data atau array kosong jika error
     *
     */
    private function getDataLulusan(array $parameter): array
    {
        $baseUrl = config('services.siakang.base_url');
        $token = config('services.siakang.token');

        // Validasi URL - harus string dan URL valid
        if (! is_string($baseUrl) || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            return $this->hasilApiKosong();  // Kembalikan array kosong jika URL tidak valid
        }

        // Validasi token - tidak boleh kosong
        if (! is_string($token) || $token === '') {
            return $this->hasilApiKosong();  // Kembalikan array kosong jika token kosong
        }

        $url = rtrim($baseUrl, '/').'/v2/mahasiswa/lulusan';

        try {
            $response = Http::connectTimeout(5)      // Timeout koneksi 5 detik
                ->timeout(15)                         // Timeout total 15 detik
                ->acceptJson()                        // Terima response JSON
                ->withToken($token)                   // Kirim token sebagai Bearer token
                ->withHeaders([                       // Header tambahan untuk menghindari blokir
                    'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8',
                    'Referer' => rtrim($baseUrl, '/').'/',
                    'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/137.0.0.0 Safari/537.36',
                ])
                ->get($url, $parameter);  // GET request dengan parameter filter

        } catch (ConnectionException) {
            // Jika koneksi gagal (timeout, DNS error, dll), kembalikan array kosong
            return $this->hasilApiKosong();
        }

        if (! $response->successful()) {
            return $this->hasilApiKosong();  // Kembalikan array kosong jika response error
        }

        $isiResponse = $response->json();

        $hasilPagination = data_get($isiResponse, 'data.0');

        // Jika tidak ada data pagination, kembalikan array kosong
        if (! is_array($hasilPagination)) {
            return $this->hasilApiKosong();
        }

        // Ambil array data mahasiswa dari pagination object
        // Gunakan ?? [] untuk default ke array kosong jika tidak ada 'data' key
        $dataMahasiswa = $hasilPagination['data'] ?? [];

        if (! is_array($dataMahasiswa)) {
            $dataMahasiswa = [];
        }

        // Kembalikan data dengan struktur yang rapi dan mudah digunakan di controller/view
        return [
            'tersedia' => true,                                      // API berhasil
            'data' => $dataMahasiswa,                                // Array mahasiswa
            'total' => (int) ($hasilPagination['total'] ?? 0),        // Total records di database
            'halaman_sekarang' => (int) ($hasilPagination['current_page'] ?? 1), // Halaman saat ini
            'halaman_terakhir' => (int) ($hasilPagination['last_page'] ?? 1),    // Halaman terakhir
        ];
    }

    /**
     * FUNGSI PRIVATE: Return struktur array ketika API tidak tersedia
     *
     * Fungsi helper untuk menstandarisasi return value ketika API error,
     * sehingga tidak perlu cek isset di tempat lain
     *
     * @return array<string, mixed>
     */
    private function hasilApiKosong(): array
    {
        return [
            'tersedia' => false,           // Tandai API tidak tersedia
            'data' => [],                  // Data kosong
            'total' => 0,                  // Total 0
            'halaman_sekarang' => 1,       // Default halaman 1
            'halaman_terakhir' => 1,       // Default halaman terakhir 1
        ];
    }
}
