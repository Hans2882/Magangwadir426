<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DokumentasiKegiatanViewerController;
use App\Http\Controllers\KerjasamaCalendarController;

Route::get('/', \App\Livewire\Landing\LandingPage::class)->name('home');

Route::get('/login', function () {
    return redirect(route('filament.admin.auth.login'));
})->name('login');

Route::get('/view-dokumen', function (\Illuminate\Http\Request $request) {
    $path = $request->query('path');
    $id = $request->query('id');

    if (! $path || $path === '-') {
        return abort(404);
    }

    $pathNormalized = str_replace(['\\', '&'], ['/', '_'], $path);
    $pathClean = str_replace('\\', '/', $path);

    // Cek apakah dokumen ini merupakan Case Study publik yang sudah selesai
    $isPublicCaseStudy = false;
    if ($id) {
        $isPublicCaseStudy = \App\Models\Kerjasama::where('id', $id)
            ->where('jenis_dokumen_id', 8)
            ->where('status_workflow', 'Selesai')
            ->exists();
    }

    if (! $isPublicCaseStudy && (str_contains($pathNormalized, 'StudyCase') || str_contains($pathNormalized, 'Case_Study'))) {
        $isPublicCaseStudy = \App\Models\Kerjasama::where('jenis_dokumen_id', 8)
            ->where('status_workflow', 'Selesai')
            ->where(function ($q) use ($path, $pathClean, $pathNormalized) {
                $q->where('link_dokumen', $path)
                    ->orWhere('link_dokumen', $pathClean)
                    ->orWhere('link_dokumen', $pathNormalized)
                    ->orWhere('link_dokumen', 'like', '%' . $path . '%')
                    ->orWhere('link_dokumen', 'like', '%' . $pathClean . '%')
                    ->orWhere('link_dokumen', 'like', '%' . $pathNormalized . '%');
            })
            ->exists();
    }

    // Jika bukan Case Study publik yang selesai dan pengunjung belum login, arahkan ke login
    if (! $isPublicCaseStudy && ! $request->user()) {
        return redirect()->guest(route('login'));
    }

    // Jika login sebagai mahasiswa:
    // Izinkan jika Case Study publik yang selesai. Tolak jika bukan publik atau dokumen lain yang dibatasi.
    if ($request->user()?->isMahasiswa() && ! $isPublicCaseStudy && (str_contains($pathNormalized, 'StudyCase') || str_contains($pathNormalized, 'Case_Study'))) {
        return abort(403, 'Anda tidak memiliki hak akses untuk mengunduh atau melihat dokumen ini.');
    }

    if (str_starts_with($path, 'http')) {
        $parsedHost = parse_url($path, PHP_URL_HOST);
        $allowedHosts = [
            'drive.google.com',
            'docs.google.com',
            'sheets.google.com',
            'storage.googleapis.com',
        ];

        $appHost = parse_url(config('app.url'), PHP_URL_HOST);
        if ($appHost) {
            $allowedHosts[] = $appHost;
        }

        $isAllowed = false;
        if ($parsedHost) {
            foreach ($allowedHosts as $allowedHost) {
                if ($parsedHost === $allowedHost || str_ends_with($parsedHost, '.' . $allowedHost)) {
                    $isAllowed = true;
                    break;
                }
            }
        }

        if (! $isAllowed) {
            return abort(400, 'Tautan dokumen tidak sah atau domain tidak diizinkan.');
        }

        return redirect($path);
    }

    try {
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = \Illuminate\Support\Facades\Storage::disk('google');

        // Flysystem Google Drive adapter converts '&' to '_'
        $pathNormalized = str_replace('&', '_', $path);
        $url            = $disk->url($pathNormalized);
        preg_match('/id=([^&]+)/', $url, $matches);
        $finalUrl = isset($matches[1]) ? "https://drive.google.com/file/d/{$matches[1]}/view" : $url;

        return redirect($finalUrl);
    } catch (\Exception $e) {
        \Illuminate\Support\Facades\Log::error('Google Drive View Error: ' . $e->getMessage(), ['path' => $path]);

        return abort(404, 'Dokumen tidak ditemukan atau sedang tidak dapat diakses di Google Drive.');
    }
})->name('view-dokumen');

Route::get('/dokumentasi-kegiatan/{id}', [DokumentasiKegiatanViewerController::class, 'show'])
    ->whereNumber('id')
    ->name('dokumentasi.viewer');

Route::get('/dokumentasi-kegiatan/{id}/stream', [DokumentasiKegiatanViewerController::class, 'stream'])
    ->whereNumber('id')
    ->middleware('signed')
    ->name('dokumentasi.stream');

Route::get('/calendar/kerjasama', KerjasamaCalendarController::class)
    ->middleware('auth')
    ->name('calendar.kerjasama');

Route::post('/autofill/client-ocr', function (\Illuminate\Http\Request $request) {
    $validated = $request->validate([
        'filename' => ['required', 'string', 'max:255'],
        'text' => ['nullable', 'string', 'max:200000'],
        'source' => ['required', 'string', 'in:pdfjs_digital,tesseract_js_scanned_pdf,tesseract_js_direct_image'],
        'first_page_image_base64' => ['nullable', 'string', 'max:3500000'],
        'first_page_mime_type' => ['nullable', 'string', 'in:image/jpeg,image/png,image/webp'],
    ]);

    $rawImageBase64 = $validated['first_page_image_base64'] ?? null;
    $imageBytes = null;
    $imageMime = $validated['first_page_mime_type'] ?? 'image/jpeg';

    if (is_string($rawImageBase64) && $rawImageBase64 !== '') {
        if (str_starts_with($rawImageBase64, 'data:')) {
            $rawImageBase64 = preg_replace('/^data:image\/[a-zA-Z0-9+.-]+;base64,/', '', $rawImageBase64) ?? $rawImageBase64;
        }
        $decoded = base64_decode($rawImageBase64, true);
        if ($decoded === false || $decoded === '') {
            return response()->json(['ok' => false, 'message' => 'Data gambar halaman 1 tidak valid.'], 422);
        }
        $imageBytes = $decoded;
    }

    $cacheKey = \App\Services\GeminiOcrService::buildClientOcrCacheKey(
        $request->user()->id,
        $validated['filename']
    );

    \Illuminate\Support\Facades\Cache::put($cacheKey, [
        'text' => (string) ($validated['text'] ?? ''),
        'source' => $validated['source'],
        'first_page_image' => $imageBytes !== null ? [
            'mime_type' => $imageMime,
            'data_base64' => base64_encode($imageBytes),
        ] : null,
    ], now()->addSeconds(180));

    return response()->json(['ok' => true]);
})->middleware('auth')->name('autofill.client-ocr');

Route::get('/api/mitra-docs', function () {
    return view('api.mitra');
})->name('api.mitra.docs');