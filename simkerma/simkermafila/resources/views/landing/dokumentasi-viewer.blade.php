<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $record->judul }} — Dokumentasi Kegiatan SIMKERMA</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html,
        body {
            min-height: 100%;
            background: #e5e7eb;
            color: #111827;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            user-select: none;
            -webkit-user-select: none;
        }

        @media print {
            body {
                display: none !important;
            }
        }

        .reader-shell {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        .reader-bar {
            position: sticky;
            top: 0;
            z-index: 30;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            min-height: 52px;
            padding: 8px 16px;
            background: #ffffff;
            border-bottom: 1px solid #d1d5db;
        }

        .reader-doc {
            min-width: 0;
            flex: 1 1 240px;
        }

        .reader-title {
            font-size: 14px;
            font-weight: 600;
            color: #111827;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.3;
        }

        .reader-partner {
            font-size: 12px;
            color: #6b7280;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 1px;
        }

        .reader-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .reader-pages {
            font-size: 13px;
            color: #4b5563;
            font-variant-numeric: tabular-nums;
            padding: 0 4px;
        }

        .zoom-group {
            display: inline-flex;
            align-items: center;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            background: #f9fafb;
            overflow: hidden;
        }

        .zoom-btn {
            width: 28px;
            height: 28px;
            border: none;
            background: transparent;
            color: #374151;
            font-size: 15px;
            line-height: 1;
            cursor: pointer;
        }

        .zoom-btn:hover {
            background: #e5e7eb;
        }

        .zoom-value {
            min-width: 46px;
            text-align: center;
            font-size: 12px;
            font-weight: 500;
            color: #374151;
            font-variant-numeric: tabular-nums;
            border-left: 1px solid #d1d5db;
            border-right: 1px solid #d1d5db;
            line-height: 28px;
        }

        .close-btn {
            display: inline-flex;
            align-items: center;
            height: 30px;
            padding: 0 12px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            background: #ffffff;
            color: #374151;
            font-size: 13px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
        }

        .close-btn:hover {
            background: #f3f4f6;
        }

        .reader-stage {
            flex: 1;
            padding: 20px 16px 40px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 16px;
        }

        .page-sheet {
            position: relative;
            background: #ffffff;
            border: 1px solid #d1d5db;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.12);
            max-width: 100%;
        }

        .page-sheet canvas {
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
            pointer-events: auto;
        }

        .reader-message {
            margin: 48px auto;
            max-width: 460px;
            padding: 20px 24px;
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            text-align: center;
            font-size: 14px;
            color: #374151;
            line-height: 1.5;
        }

        .reader-message-sub {
            margin-top: 6px;
            font-size: 13px;
            color: #6b7280;
        }

        .reader-loading {
            margin-top: 48px;
            font-size: 14px;
            color: #4b5563;
        }

        @media (max-width: 640px) {
            .reader-bar {
                padding: 8px 12px;
            }

            .reader-pages {
                display: none;
            }
        }
    </style>
</head>
<body oncontextmenu="return false;" ondragstart="return false;">
    <div class="reader-shell">
        <header class="reader-bar">
            <div class="reader-doc">
                <div class="reader-title" title="{{ $record->judul }}">{{ $record->judul }}</div>
                <div class="reader-partner">{{ $mitraName }}</div>
            </div>

            <div class="reader-actions">
                <span class="reader-pages" id="pageIndicator"></span>
                <div class="zoom-group">
                    <button type="button" class="zoom-btn" id="zoomOutBtn" title="Perkecil" aria-label="Perkecil">-</button>
                    <span class="zoom-value" id="zoomLabel">100%</span>
                    <button type="button" class="zoom-btn" id="zoomInBtn" title="Perbesar" aria-label="Perbesar">+</button>
                </div>
                <a href="{{ url('/') }}" class="close-btn" onclick="if (window.opener) { window.close(); return false; }">Tutup</a>
            </div>
        </header>

        <main class="reader-stage" id="viewerStage">
            <div class="reader-loading" id="loadingNotice">Memuat dokumen...</div>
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

        function showMessage(title, detail = '') {
            stage.innerHTML = '';
            const box = document.createElement('div');
            box.className = 'reader-message';

            const mainText = document.createElement('div');
            mainText.textContent = title;
            box.appendChild(mainText);

            if (detail) {
                const subText = document.createElement('div');
                subText.className = 'reader-message-sub';
                subText.textContent = detail;
                box.appendChild(subText);
            }

            stage.appendChild(box);
        }

        async function loadPdfJs() {
            const pdfjs = await import(PDFJS_MODULE_URL);
            const resp = await fetch(PDFJS_WORKER_URL, { mode: 'cors' });
            if (!resp.ok) {
                throw new Error('Worker unavailable');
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

            const containerMaxWidth = Math.min(880, Math.max(300, stage.clientWidth - 32));
            const total = pdfDoc.numPages;
            pageIndicator.textContent = `1 / ${total}`;
            zoomLabel.textContent = `${Math.round(currentZoom * 100)}%`;

            const observer = new IntersectionObserver((entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting && entry.target.dataset.pageLabel) {
                        pageIndicator.textContent = `${entry.target.dataset.pageLabel} / ${total}`;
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

                const sheet = document.createElement('div');
                sheet.className = 'page-sheet';
                sheet.dataset.pageLabel = String(pageNum);
                sheet.style.width = `${Math.floor(viewport.width)}px`;

                const canvas = document.createElement('canvas');
                canvas.width = Math.floor(viewport.width * outputScale);
                canvas.height = Math.floor(viewport.height * outputScale);
                canvas.style.width = `${Math.floor(viewport.width)}px`;
                canvas.style.height = `${Math.floor(viewport.height)}px`;

                const ctx = canvas.getContext('2d', { alpha: false });
                ctx.setTransform(outputScale, 0, 0, outputScale, 0, 0);

                const shield = document.createElement('div');
                shield.className = 'canvas-shield';

                sheet.append(canvas, shield);
                stage.appendChild(sheet);
                observer.observe(sheet);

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
                    pageIndicator.textContent = '0 / 0';
                    showMessage(
                        'Belum ada halaman lampiran yang dapat ditampilkan.',
                        'Halaman awal dokumen ini tidak ditampilkan untuk pratinjau publik.'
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
                pageIndicator.textContent = '';
                showMessage(
                    'Dokumen tidak dapat dimuat.',
                    'Silakan kembali ke halaman utama dan coba buka ulang.'
                );
            }
        })();
    </script>
</body>
</html>
