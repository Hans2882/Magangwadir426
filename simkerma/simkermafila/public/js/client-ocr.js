const PDFJS_VERSION = '4.8.69';
const TESSERACT_VERSION = '5.1.1';
const TESSERACT_CORE_VERSION = '5.1.0';

const PDFJS_MODULE_URL = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/build/pdf.min.mjs`;
const PDFJS_WORKER_URL = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/build/pdf.worker.min.mjs`;
const PDFJS_CMAP_URL = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/cmaps/`;
const PDFJS_FONT_URL = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/standard_fonts/`;

const TESSERACT_MODULE_URL = `https://cdn.jsdelivr.net/npm/tesseract.js@${TESSERACT_VERSION}/dist/tesseract.esm.min.js`;
const TESSERACT_WORKER_URL = `https://cdn.jsdelivr.net/npm/tesseract.js@${TESSERACT_VERSION}/dist/worker.min.js`;
const TESSERACT_CORE_URL = `https://cdn.jsdelivr.net/npm/tesseract.js-core@${TESSERACT_CORE_VERSION}`;

const MAX_PAGES = 4;
const OCR_MAX_WIDTH = 1800;
const FIRST_PAGE_PREVIEW_MAX_WIDTH = 1200;

let cachedPdfjs = null;
let cachedPdfWorkerBlobUrl = null;
let cachedTesseract = null;

/**
 * Dynamically import PDF.js from jsDelivr and create a same-origin Blob Worker
 * so cross-origin Worker instantiation never fails.
 */
async function loadPdfJs() {
    if (cachedPdfjs) {
        return cachedPdfjs;
    }

    const pdfjs = await import(PDFJS_MODULE_URL);

    if (!cachedPdfWorkerBlobUrl) {
        const resp = await fetch(PDFJS_WORKER_URL, { mode: 'cors' });
        if (!resp.ok) {
            throw new Error(`Gagal memuat PDF.js worker (${resp.status})`);
        }
        const workerCode = await resp.text();
        const blob = new Blob([workerCode], { type: 'application/javascript' });
        cachedPdfWorkerBlobUrl = URL.createObjectURL(blob);
    }

    pdfjs.GlobalWorkerOptions.workerSrc = cachedPdfWorkerBlobUrl;
    cachedPdfjs = pdfjs;
    return pdfjs;
}

/**
 * Dynamically import Tesseract.js ESM bundle from jsDelivr.
 */
async function loadTesseract() {
    if (cachedTesseract) {
        return cachedTesseract;
    }

    const mod = await import(TESSERACT_MODULE_URL);
    cachedTesseract = mod.default || mod;
    return cachedTesseract;
}

/**
 * Client-side equivalent of TesseractOcrService::evaluateQuality().
 */
function evaluateTextQuality(text) {
    const clean = (text || '').trim();
    const len = clean.length;

    if (len < 80) {
        return { isStruggling: true, reason: 'Teks terlalu pendek (< 80 karakter)' };
    }

    const validMatches = clean.match(/[a-zA-Z0-9\s.,\-/:()'\"–—]/g);
    const validCount = validMatches ? validMatches.length : 0;
    const noiseRatio = 1.0 - validCount / Math.max(len, 1);

    if (noiseRatio > 0.30) {
        return { isStruggling: true, reason: 'Tingkat karakter noise terlalu tinggi' };
    }

    const words = clean.split(/\s+/);
    const meaningful = words.filter((w) => w.length >= 3 && /[a-zA-Z]/.test(w));
    if (meaningful.length < 8) {
        return { isStruggling: true, reason: 'Jumlah kata bermakna < 8 kata' };
    }

    return { isStruggling: false, reason: null };
}

/**
 * Convert PDF.js textContent items into readable text while preserving line breaks.
 */
function extractPageTextFromContent(textContent) {
    const lines = [];
    let currentLine = '';

    for (const item of textContent.items || []) {
        const str = item.str || '';
        currentLine += str;
        if (item.hasEOL) {
            lines.push(currentLine.trimEnd());
            currentLine = '';
        } else if (str !== '' && !str.endsWith(' ')) {
            currentLine += ' ';
        }
    }

    if (currentLine.trim() !== '') {
        lines.push(currentLine.trimEnd());
    }

    return lines.join('\n').trim();
}

/**
 * Render a PDF page onto an HTMLCanvasElement capped at targetMaxWidth.
 */
async function renderPdfPageToCanvas(page, targetMaxWidth) {
    const baseViewport = page.getViewport({ scale: 1 });
    const scale = Math.min(2.2, targetMaxWidth / Math.max(baseViewport.width, 1));
    const viewport = page.getViewport({ scale });

    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(viewport.width));
    canvas.height = Math.max(1, Math.round(viewport.height));

    const ctx = canvas.getContext('2d', { willReadFrequently: false });
    await page.render({ canvasContext: ctx, viewport }).promise;
    return canvas;
}

/**
 * Resize/encode a canvas or Image into a compressed JPEG base64 string (without data URI prefix).
 */
function encodeCanvasAsJpegBase64(sourceCanvas, maxWidth = FIRST_PAGE_PREVIEW_MAX_WIDTH, quality = 0.85) {
    let targetCanvas = sourceCanvas;
    let shouldDisposeTarget = false;

    if (sourceCanvas.width > maxWidth) {
        const ratio = maxWidth / sourceCanvas.width;
        targetCanvas = document.createElement('canvas');
        targetCanvas.width = maxWidth;
        targetCanvas.height = Math.max(1, Math.round(sourceCanvas.height * ratio));
        const ctx = targetCanvas.getContext('2d');
        ctx.drawImage(sourceCanvas, 0, 0, targetCanvas.width, targetCanvas.height);
        shouldDisposeTarget = true;
    }

    const dataUrl = targetCanvas.toDataURL('image/jpeg', quality);

    if (shouldDisposeTarget) {
        targetCanvas.width = 0;
        targetCanvas.height = 0;
    }

    const commaIdx = dataUrl.indexOf(',');
    return commaIdx >= 0 ? dataUrl.slice(commaIdx + 1) : dataUrl;
}

function disposeCanvas(canvas) {
    if (canvas) {
        canvas.width = 0;
        canvas.height = 0;
    }
}

/**
 * Run Tesseract.js Web Worker on an array of canvas/image sources with determinate UI progress.
 */
async function recognizeWithTesseract(sources, onProgress) {
    const Tesseract = await loadTesseract();
    const total = sources.length;
    let activeIndex = 0;
    const worker = await Tesseract.createWorker('ind+eng', 1, {
        workerPath: TESSERACT_WORKER_URL,
        corePath: TESSERACT_CORE_URL,
        workerBlobURL: true,
        logger: (m) => {
            if (m && m.status === 'recognizing text' && typeof m.progress === 'number') {
                const overall = ((activeIndex + m.progress) / Math.max(total, 1));
                const percent = 30 + Math.round(overall * 48); // 30% .. 78%
                onProgress?.(
                    percent,
                    `Menjalankan OCR browser (Halaman ${activeIndex + 1}/${total} - ${Math.round(m.progress * 100)}%)...`,
                    'Tahap 2 dari 4: OCR Browser (Tesseract.js)'
                );
            } else if (m && m.status && typeof m.progress === 'number') {
                onProgress?.(
                    24 + Math.round(m.progress * 6),
                    `Menyiapkan mesin OCR (${m.status})...`,
                    'Tahap 2 dari 4: Memuat Tesseract.js'
                );
            }
        },
    });

    try {
        const texts = [];
        for (let i = 0; i < total; i++) {
            activeIndex = i;
            const result = await worker.recognize(sources[i]);
            const pageText = (result?.data?.text || '').trim();
            if (pageText !== '') {
                texts.push(pageText);
            }
        }
        return texts.join('\n').trim();
    } finally {
        await worker.terminate();
    }
}

/**
 * Process a PDF File client-side: try PDF.js digital text extraction first (pages 1-4),
 * always keep compressed Page-1 JPEG for server Vision handwriting fallback,
 * and invoke Tesseract.js only if digital text is missing/scanned.
 */
async function processPdfFile(file, onProgress) {
    onProgress?.(10, 'Memuat PDF.js di browser...', 'Tahap 1 dari 4: Membaca berkas PDF');
    const pdfjs = await loadPdfJs();

    const buffer = await file.arrayBuffer();
    const loadingTask = pdfjs.getDocument({
        data: buffer,
        cMapUrl: PDFJS_CMAP_URL,
        cMapPacked: true,
        standardFontDataUrl: PDFJS_FONT_URL,
    });

    const pdf = await loadingTask.promise;
    const pageLimit = Math.min(pdf.numPages || 1, MAX_PAGES);

    let digitalTextParts = [];
    let firstPageCanvas = null;

    try {
        onProgress?.(18, `Membaca teks digital (${pageLimit} halaman)...`, 'Tahap 1 dari 4: Ekstraksi PDF.js');

        for (let pageNum = 1; pageNum <= pageLimit; pageNum++) {
            const page = await pdf.getPage(pageNum);
            const textContent = await page.getTextContent();
            const pageText = extractPageTextFromContent(textContent);
            if (pageText !== '') {
                digitalTextParts.push(pageText);
            }

            if (pageNum === 1) {
                firstPageCanvas = await renderPdfPageToCanvas(page, OCR_MAX_WIDTH);
            }
        }

        const firstPageImageBase64 = firstPageCanvas
            ? encodeCanvasAsJpegBase64(firstPageCanvas, FIRST_PAGE_PREVIEW_MAX_WIDTH, 0.85)
            : null;

        const combinedDigitalText = digitalTextParts.join('\n').trim();
        const digitalQuality = evaluateTextQuality(combinedDigitalText);

        if (!digitalQuality.isStruggling) {
            onProgress?.(80, 'Teks PDF digital berhasil dibaca...', 'Tahap 3 dari 4: Mengirim ke AI');
            return {
                text: combinedDigitalText,
                source: 'pdfjs_digital',
                first_page_image_base64: firstPageImageBase64,
                first_page_mime_type: firstPageImageBase64 ? 'image/jpeg' : null,
            };
        }

        // Digital text insufficient -> render remaining pages (2..pageLimit) and run Tesseract.js
        const pageCanvases = [];
        if (firstPageCanvas) {
            pageCanvases.push(firstPageCanvas);
            firstPageCanvas = null; // ownership transferred to pageCanvases
        }

        try {
            for (let pageNum = 2; pageNum <= pageLimit; pageNum++) {
                onProgress?.(
                    22 + Math.round((pageNum / pageLimit) * 6),
                    `Merender halaman scan ${pageNum}/${pageLimit}...`,
                    'Tahap 2 dari 4: Menyiapkan Citra Scan'
                );
                const page = await pdf.getPage(pageNum);
                const canvas = await renderPdfPageToCanvas(page, OCR_MAX_WIDTH);
                pageCanvases.push(canvas);
            }

            const ocrText = await recognizeWithTesseract(pageCanvases, onProgress);

            return {
                text: ocrText,
                source: 'tesseract_js_scanned_pdf',
                first_page_image_base64: firstPageImageBase64,
                first_page_mime_type: firstPageImageBase64 ? 'image/jpeg' : null,
            };
        } finally {
            pageCanvases.forEach(disposeCanvas);
        }
    } finally {
        disposeCanvas(firstPageCanvas);
        if (typeof pdf.destroy === 'function') {
            await pdf.destroy();
        }
    }
}

/**
 * Process a direct image File (PNG/JPG/WEBP) client-side with Tesseract.js.
 */
async function processImageFile(file, onProgress) {
    onProgress?.(18, 'Memuat gambar untuk OCR browser...', 'Tahap 1 dari 4: Membaca Gambar');

    const objectUrl = URL.createObjectURL(file);
    const canvas = document.createElement('canvas');

    try {
        const img = await new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => reject(new Error('Gagal memuat berkas gambar'));
            image.src = objectUrl;
        });

        const scale = Math.min(1, FIRST_PAGE_PREVIEW_MAX_WIDTH / Math.max(img.naturalWidth || 1, 1));
        canvas.width = Math.max(1, Math.round((img.naturalWidth || 1) * scale));
        canvas.height = Math.max(1, Math.round((img.naturalHeight || 1) * scale));
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

        const firstPageImageBase64 = encodeCanvasAsJpegBase64(canvas, FIRST_PAGE_PREVIEW_MAX_WIDTH, 0.85);
        const ocrText = await recognizeWithTesseract([file], onProgress);

        return {
            text: ocrText,
            source: 'tesseract_js_direct_image',
            first_page_image_base64: firstPageImageBase64,
            first_page_mime_type: 'image/jpeg',
        };
    } finally {
        disposeCanvas(canvas);
        URL.revokeObjectURL(objectUrl);
    }
}

/**
 * Locate the local user-selected File object inside Filament's FilePond upload component.
 * Returns null if the field only holds a saved remote Google Drive path (e.g. Edit page).
 */
export function findLocalUploadFile(fieldRoot = null) {
    const searchScope = fieldRoot || document;
    const uploadContainers = Array.from(
        searchScope.querySelectorAll('[x-data*="fileUploadFormComponent"]')
    );

    const candidates = uploadContainers.length > 0
        ? uploadContainers
        : Array.from(document.querySelectorAll('[x-data*="fileUploadFormComponent"]'));

    for (const container of candidates) {
        try {
            const alpineData = window.Alpine?.$data?.(container);
            const pond = alpineData?.pond || window.FilePond?.find?.(container.querySelector('.filepond--root'));
            if (!pond || typeof pond.getFiles !== 'function') {
                continue;
            }

            const items = pond.getFiles();
            if (!items || items.length === 0) {
                continue;
            }

            const item = items[0];
            // origin === 1 (FileOrigin.INPUT) guarantees the file came from the local browser file input
            if (item && item.origin === 1 && item.file instanceof File) {
                return item.file;
            }
        } catch (err) {
            console.warn('SimkermaClientOcr: Gagal membaca FilePond container', err);
        }
    }

    return null;
}

/**
 * Run client-side PDF.js / Tesseract.js extraction and upload result to server Cache.
 * Never throws fatally — returns { usedClientOcr: boolean } so caller can safely proceed to server fallback.
 */
export async function processAndUpload(file, options = {}) {
    const { endpoint, csrfToken, onProgress } = options;

    if (!(file instanceof File) || !endpoint) {
        return { usedClientOcr: false, reason: 'no_local_file_or_endpoint' };
    }

    try {
        const lowerName = (file.name || '').toLowerCase();
        const isPdf = file.type === 'application/pdf' || lowerName.endsWith('.pdf');
        const isImage = file.type.startsWith('image/') || /\.(png|jpe?g|webp|bmp|tiff?)$/i.test(lowerName);

        if (!isPdf && !isImage) {
            return { usedClientOcr: false, reason: 'unsupported_type' };
        }

        const extracted = isPdf
            ? await processPdfFile(file, onProgress)
            : await processImageFile(file, onProgress);

        onProgress?.(82, 'Mengirim teks hasil OCR browser ke AI...', 'Tahap 3 dari 4: Pemetaan AI');

        const response = await fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken || '',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                filename: file.name,
                text: extracted.text || '',
                source: extracted.source,
                first_page_image_base64: extracted.first_page_image_base64 || null,
                first_page_mime_type: extracted.first_page_mime_type || null,
            }),
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status} saat menyimpan cache OCR`);
        }

        return { usedClientOcr: true, source: extracted.source };
    } catch (error) {
        console.warn('SimkermaClientOcr: Fallback ke server karena gagal OCR client-side:', error);
        onProgress?.(25, 'OCR browser dilewati, melanjutkan pemrosesan di server...', 'Tahap 2 dari 4: Fallback Server');
        return { usedClientOcr: false, error: error?.message || String(error) };
    }
}

window.SimkermaClientOcr = {
    findLocalUploadFile,
    processAndUpload,
};
