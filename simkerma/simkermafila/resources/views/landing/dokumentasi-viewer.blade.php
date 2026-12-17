<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $record->judul }} — Dokumentasi Kegiatan SIMKERMA</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <style>
        :root {
            color-scheme: dark;
            --bg: #0f172a;
            --bar: #1e293b;
            --border: rgba(148, 163, 184, 0.22);
            --text: #f8fafc;
            --muted: #94a3b8;
            --primary: #3b82f6;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html,
        body {
            height: 100%;
            background: var(--bg);
            color: var(--text);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            user-select: none;
            -webkit-user-select: none;
        }

        @media print {
            body {
                display: none !important;
            }
        }

        .viewer-shell {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        .viewer-header {
            position: sticky;
            top: 0;
            z-index: 30;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.75rem 1.25rem;
            background: rgba(30, 41, 59, 0.96);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--border);
            flex-wrap: wrap;
        }

        .viewer-title-group {
            min-width: 0;
            flex: 1 1 260px;
        }

        .viewer-title {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .viewer-meta {
            font-size: 0.78rem;
            color: var(--muted);
            margin-top: 2px;
        }

        .viewer-controls {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .viewer-pill {
            padding: 0.35rem 0.7rem;
            border-radius: 8px;
            background: rgba(15, 23, 42, 0.65);
            border: 1px solid var(--border);
            font-size: 0.8rem;
            color: var(--muted);
            font-variant-numeric: tabular-nums;
        }

        .viewer-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            padding: 0.38rem 0.72rem;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: #0f172a;
            color: var(--text);
            font-size: 0.82rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: border-color 0.15s ease, background 0.15s ease;
        }

        .viewer-btn:hover {
            border-color: var(--primary);
            background: #1e293b;
        }

        .viewer-stage {
            flex: 1;
            padding: 1.5rem 1rem 3rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1.25rem;
        }

        .page-wrap {
            position: relative;
            background: #ffffff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.45);
            max-width: 100%;
        }

        .page-wrap canvas {
            display: block;
            max-width: 100%;
            height: auto;
            pointer-events: none;
        }

        .canvas-shield {
            position: absolute;
            inset: 0;
            z-index: 5;
            background: transparent;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: auto;
            overflow: hidden;
        }

        .canvas-watermark {
            font-size: 1.25rem;
            font-weight: 700;
            letter-spacing: 0.18em;
            color: rgba(15, 23, 42, 0.06);
            transform: rotate(-28deg);
            white-space: nowrap;
            pointer-events: none;
        }

        .viewer-notice {
            margin: 3rem auto;
            max-width: 520px;
            padding: 1.5rem;
            border-radius: 12px;
            background: var(--bar);
            border: 1px solid var(--border);
            text-align: center;
            line-height: 1.6;
        }

        .viewer-notice h2 {
            font-size: 1.05rem;
            margin-bottom: 0.5rem;
        }

        .viewer-notice p {
            font-size: 0.88rem;
            color: var(--muted);
        }

        .spinner {
            width: 30px;
            height: 30px;
            border: 3px solid rgba(148, 163, 184, 0.25);
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            margin: 0 auto 0.85rem;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }
    </style>
</head>
<body oncontextmenu="return false;" ondragstart="return false;">
    <div class="viewer-shell">
        <header class="viewer-header">
            <div class="viewer-title-group">
                <div class="viewer-title" title="{{ $record->judul }}">{{ $record->judul }}</div>
                <div class="viewer-meta">
                    {{ $mitraName }} · Pratinjau hanya menampilkan halaman 3 ke atas (halaman 1–2 disembunyikan)
                </div>
            </div>

            <div class="viewer-controls">
                <span class="viewer-pill" id="pageIndicator">Memuat...</span>
                <button type="button" class="viewer-btn" id="zoomOutBtn" title="Perkecil">−</button>
                <span class="viewer-pill" id="zoomLabel">100%</span>
                <button type="button" class="viewer-btn" id="zoomInBtn" title="Perbesar">+</button>
                <a href="{{ url('/') }}" class="viewer-btn" onclick="if (window.opener) { window.close(); return false; }">Tutup</a>
            </div>
        </header>

        <main class="viewer-stage" id="viewerStage">
            <div class="viewer-notice" id="loadingNotice">
                <div class="spinner"></div>
                <h2>Memuat pratinjau dokumen...</h2>
                <p>Menyiapkan halaman pratinjau aman tanpa unduhan.</p>
            </div>
        </main>
    </div>

    <script type="module">
        const PDFJS_VERSION = '4.8.69';
        const PDFJS_MODULE_URL = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/build/pdf.min.mjs`;
        const PDFJS_WORKER_URL = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/build/pdf.worker.min.mjs`;
        const PDFJS_CMAP_URL = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/cmaps/`;
        const PDFJS_FONT_URL = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/standard_fonts/`;
        const STREAM_URL = @json($streamUrl);

        const stage = document.getElementById('viewerStage');
        const pageIndicator = document.getElementById('pageIndicator');
        const zoomLabel = document.getElementById('zoomLabel');
        const zoomInBtn = document.getElementById('zoomInBtn');
        const zoomOutBtn = document.getElementById('zoomOutBtn');

        // Blokir shortcut simpan, cetak, dan view source
        document.addEventListener('keydown', (event) => {
            const key = (event.key || '').toLowerCase();
            if ((event.ctrlKey || event.metaKey) && ['s', 'p', 'u'].includes(key)) {
                event.preventDefault();
                event.stopPropagation();
            }
        });

        let pdfDoc = null;
        let currentZoom = 1.0;
        let renderToken = 0;

        function showNotice(title, message) {
            stage.innerHTML = '';
            const box = document.createElement('div');
            box.className = 'viewer-notice';
            const h2 = document.createElement('h2');
            h2.textContent = title;
            const p = document.createElement('p');
            p.textContent = message;
            box.append(h2, p);
            stage.appendChild(box);
        }

        async function loadPdfJs() {
            const pdfjs = await import(PDFJS_MODULE_URL);
            const resp = await fetch(PDFJS_WORKER_URL, { mode: 'cors' });
            if (!resp.ok) {
                throw new Error('Gagal memuat worker PDF.js');
            }
            const workerCode = await resp.text();
            const blobUrl = URL.createObjectURL(new Blob([workerCode], { type: 'application/javascript' }));
            pdfjs.GlobalWorkerOptions.workerSrc = blobUrl;
            return pdfjs;
        }

        async function renderAllPages() {
            if (!pdfDoc) return;
            const myToken = ++renderToken;
            stage.innerHTML = '';

            const containerMaxWidth = Math.min(920, Math.max(300, stage.clientWidth - 32));
            const total = pdfDoc.numPages;
            pageIndicator.textContent = `${total} halaman ditampilkan`;
            zoomLabel.textContent = `${Math.round(currentZoom * 100)}%`;

            const observer = new IntersectionObserver((entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        const pageLabel = entry.target.dataset.pageLabel;
                        if (pageLabel) {
                            pageIndicator.textContent = `Halaman ${pageLabel} / ${total}`;
                        }
                    }
                }
            }, { threshold: 0.45 });

            for (let pageNum = 1; pageNum <= total; pageNum++) {
                if (myToken !== renderToken) return;

                const page = await pdfDoc.getPage(pageNum);
                const unscaled = page.getViewport({ scale: 1 });
                const baseScale = (containerMaxWidth / unscaled.width) * currentZoom;
                const outputScale = Math.min(window.devicePixelRatio || 1, 2);
                const viewport = page.getViewport({ scale: baseScale });

                const wrap = document.createElement('div');
                wrap.className = 'page-wrap';
                wrap.dataset.pageLabel = String(pageNum);
                wrap.style.width = `${Math.floor(viewport.width)}px`;

                const canvas = document.createElement('canvas');
                canvas.width = Math.floor(viewport.width * outputScale);
                canvas.height = Math.floor(viewport.height * outputScale);
                canvas.style.width = `${Math.floor(viewport.width)}px`;
                canvas.style.height = `${Math.floor(viewport.height)}px`;

                const ctx = canvas.getContext('2d', { alpha: false });
                ctx.setTransform(outputScale, 0, 0, outputScale, 0, 0);

                const shield = document.createElement('div');
                shield.className = 'canvas-shield';
                const wm = document.createElement('span');
                wm.className = 'canvas-watermark';
                wm.textContent = 'SIMKERMA POLINEMA · PRATINJAU';
                shield.appendChild(wm);

                wrap.append(canvas, shield);
                stage.appendChild(wrap);
                observer.observe(wrap);

                await page.render({ canvasContext: ctx, viewport }).promise;
            }
        }

        zoomInBtn.addEventListener('click', () => {
            currentZoom = Math.min(1.8, Number((currentZoom + 0.15).toFixed(2)));
            renderAllPages();
        });

        zoomOutBtn.addEventListener('click', () => {
            currentZoom = Math.max(0.6, Number((currentZoom - 0.15).toFixed(2)));
            renderAllPages();
        });

        (async () => {
            try {
                const resp = await fetch(STREAM_URL, { credentials: 'same-origin' });
                if (resp.status === 204 || resp.headers.get('X-Doc-Empty-After-Trim') === '1') {
                    pageIndicator.textContent = '0 halaman';
                    showNotice(
                        'Tidak ada halaman lampiran untuk ditampilkan',
                        'Dokumen ini hanya terdiri dari 1–2 halaman awal (sampul/identitas) yang disembunyikan dari pratinjau publik.'
                    );
                    return;
                }

                if (!resp.ok) {
                    throw new Error(`HTTP ${resp.status}`);
                }

                const pdfBytes = new Uint8Array(await resp.arrayBuffer());
                const pdfjs = await loadPdfJs();
                pdfDoc = await pdfjs.getDocument({
                    data: pdfBytes,
                    cMapUrl: PDFJS_CMAP_URL,
                    cMapPacked: true,
                    standardFontDataUrl: PDFJS_FONT_URL,
                    disableAutoFetch: true,
                    disableStream: true,
                }).promise;

                await renderAllPages();
            } catch (err) {
                pageIndicator.textContent = 'Gagal memuat';
                showNotice(
                    'Pratinjau dokumen tidak dapat dimuat',
                    'Tautan pratinjau mungkin kedaluwarsa atau berkas tidak tersedia. Silakan buka ulang dari halaman utama.'
                );
            }
        })();
    </script>
</body>
</html>
