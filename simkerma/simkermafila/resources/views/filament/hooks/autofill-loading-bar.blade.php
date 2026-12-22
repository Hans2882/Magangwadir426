<div id="ai-autofill-loading-container" style="display: none;">
    <div class="ai-loading-backdrop">
        <div class="ai-loading-card" role="status" aria-live="polite">
            <div class="ai-loading-header">
                <div class="ai-loading-title-group">
                    <svg class="ai-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="ai-spinner-track" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5"></circle>
                        <path class="ai-spinner-head" fill="currentColor" d="M12 3a9 9 0 0 1 9 9h-2.5A6.5 6.5 0 0 0 12 5.5V3z"></path>
                    </svg>
                    <span class="ai-loading-title">Membaca Dokumen</span>
                </div>
                <span id="ai-progress-percentage" class="ai-progress-percentage">0%</span>
            </div>

            <div class="ai-progress-track">
                <div id="ai-progress-bar-fill" class="ai-progress-bar-fill" style="width: 0%;"></div>
            </div>

            <p id="ai-progress-status" class="ai-loading-subtitle">Mempersiapkan berkas...</p>
        </div>
    </div>
</div>

<style>
    .ai-loading-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
        z-index: 999999;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1rem;
    }

    .ai-loading-card {
        background: #ffffff;
        color: #09090b;
        border-radius: 0.75rem;
        box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.16), 0 4px 10px -6px rgba(15, 23, 42, 0.1);
        max-width: 380px;
        width: 100%;
        padding: 1.15rem 1.25rem;
        border: 1px solid #e4e4e7;
    }

    .dark .ai-loading-card {
        background: #18181b;
        color: #fafafa;
        border-color: #27272a;
        box-shadow: 0 14px 30px -8px rgba(0, 0, 0, 0.55);
    }

    .ai-loading-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        margin-bottom: 0.75rem;
    }

    .ai-loading-title-group {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        min-width: 0;
    }

    .ai-spinner {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
        color: #113261;
        animation: ai-spin 0.8s linear infinite;
    }

    .dark .ai-spinner {
        color: #818cf8;
    }

    .ai-spinner-track {
        opacity: 0.2;
    }

    .ai-spinner-head {
        opacity: 0.9;
    }

    @keyframes ai-spin {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }

    .ai-loading-title {
        font-size: 0.92rem;
        font-weight: 600;
        line-height: 1.3;
        color: inherit;
    }

    .ai-progress-percentage {
        font-size: 0.8rem;
        font-weight: 600;
        color: #71717a;
        font-variant-numeric: tabular-nums;
        flex-shrink: 0;
    }

    .dark .ai-progress-percentage {
        color: #a1a1aa;
    }

    .ai-progress-track {
        width: 100%;
        height: 5px;
        background: #e4e4e7;
        border-radius: 9999px;
        overflow: hidden;
        margin-bottom: 0.65rem;
    }

    .dark .ai-progress-track {
        background: #27272a;
    }

    .ai-progress-bar-fill {
        height: 100%;
        border-radius: 9999px;
        background: #113261;
        transition: width 0.2s ease-out;
    }

    .dark .ai-progress-bar-fill {
        background: #6366f1;
    }

    .ai-progress-bar-fill.success {
        background: #16a34a !important;
    }

    .ai-loading-subtitle {
        font-size: 0.8rem;
        color: #71717a;
        margin: 0;
        line-height: 1.4;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .dark .ai-loading-subtitle {
        color: #a1a1aa;
    }
</style>

<script type="module" src="{{ asset('js/client-ocr.js') }}"></script>
<script>
    document.addEventListener('livewire:init', () => {
        let isAutofillProcessing = false;
        let progressInterval = null;
        let currentPercent = 0;
        let autofillTriggered = false;
        let bypassClientIntercept = false;
        let isClientRunning = false;
        let lastAutofillFieldRoot = null;

        const clientOcrEndpoint = @json(route('autofill.client-ocr'));
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @json(csrf_token());

        const container = document.getElementById('ai-autofill-loading-container');
        const barFill = document.getElementById('ai-progress-bar-fill');
        const percentText = document.getElementById('ai-progress-percentage');
        const statusText = document.getElementById('ai-progress-status');

        function isAutofillConfirmAction(btn, modal) {
            const btnText = (btn?.innerText || btn?.textContent || '').trim();
            if (
                btnText.includes('Mulai Baca Berkas') ||
                btnText.includes('Mulai Proses') ||
                btnText.includes('Mulai Ekstrak') ||
                btnText.includes('Ambil Data')
            ) {
                return true;
            }

            if (modal) {
                const modalText = modal.innerText || modal.textContent || '';
                return modalText.includes('Baca Dokumen Otomatis') || modalText.includes('Ekstrak Data Otomatis');
            }

            return false;
        }

        function startTimerSimulation(startPercent = 5) {
            let elapsedMs = 0;
            const intervalStep = 150;
            clearInterval(progressInterval);

            progressInterval = setInterval(() => {
                if (!isAutofillProcessing) {
                    clearInterval(progressInterval);
                    return;
                }

                elapsedMs += intervalStep;

                if (startPercent >= 80) {
                    if (currentPercent < 96) {
                        currentPercent += 0.25;
                        updateProgressUI(
                            currentPercent,
                            'Memetakan data ke kolom formulir...'
                        );
                    }
                    return;
                }

                if (elapsedMs < 1200) {
                    currentPercent += 2.5;
                    updateProgressUI(currentPercent, 'Membaca berkas dokumen...');
                } else if (elapsedMs < 3500) {
                    currentPercent += 1.8;
                    updateProgressUI(currentPercent, 'Mengekstrak teks dokumen...');
                } else if (elapsedMs < 8000) {
                    currentPercent += 0.8;
                    updateProgressUI(currentPercent, 'Memproses isi dokumen...');
                } else if (currentPercent < 94) {
                    currentPercent += 0.25;
                    updateProgressUI(currentPercent, 'Memetakan data ke kolom formulir...');
                }
            }, intervalStep);
        }

        function updateProgressUI(percent, statusMsg) {
            currentPercent = Math.min(100, Math.max(0, percent));
            const rounded = Math.round(currentPercent);

            if (barFill) barFill.style.width = rounded + '%';
            if (percentText) percentText.textContent = rounded + '%';
            if (statusText && statusMsg) statusText.textContent = statusMsg;
        }

        function startAutofillProgress({ manual = false, initialPercent = 5 } = {}) {
            if (!isAutofillProcessing) {
                isAutofillProcessing = true;

                if (container) {
                    container.style.display = 'block';
                    document.body.style.overflow = 'hidden';
                }

                if (barFill) barFill.classList.remove('success');

                currentPercent = initialPercent;
                updateProgressUI(initialPercent, 'Membaca berkas dokumen...');
            }

            if (manual) {
                clearInterval(progressInterval);
            } else {
                startTimerSimulation(initialPercent);
            }
        }

        function finishAutofillProgress(isSuccess = true) {
            clearInterval(progressInterval);
            autofillTriggered = false;

            if (!isAutofillProcessing) return;

            if (isSuccess) {
                updateProgressUI(100, 'Selesai, mengisi formulir...');
                if (barFill) barFill.classList.add('success');

                setTimeout(() => {
                    isAutofillProcessing = false;
                    if (container) container.style.display = 'none';
                    document.body.style.overflow = '';
                }, 400);
            } else {
                updateProgressUI(currentPercent, 'Gagal memproses dokumen.');
                setTimeout(() => {
                    isAutofillProcessing = false;
                    if (container) container.style.display = 'none';
                    document.body.style.overflow = '';
                }, 550);
            }
        }

        async function runClientOcrBeforeSubmit(retriggerCallback) {
            if (isClientRunning) return;
            isClientRunning = true;

            try {
                startAutofillProgress({ manual: true, initialPercent: 5 });

                const localFile = window.SimkermaClientOcr?.findLocalUploadFile?.(lastAutofillFieldRoot);
                let result = { usedClientOcr: false };

                if (localFile && window.SimkermaClientOcr?.processAndUpload) {
                    result = await window.SimkermaClientOcr.processAndUpload(localFile, {
                        endpoint: clientOcrEndpoint,
                        csrfToken,
                        onProgress: (percent, msg) => {
                            updateProgressUI(percent, msg);
                        },
                    });
                }

                const resumePercent = result?.usedClientOcr ? 84 : Math.max(currentPercent, 25);
                startTimerSimulation(resumePercent);
                autofillTriggered = true;
                bypassClientIntercept = true;
                try {
                    retriggerCallback();
                } finally {
                    bypassClientIntercept = false;
                }
            } finally {
                isClientRunning = false;
            }
        }

        document.addEventListener('click', (e) => {
            const btn = e.target.closest('button');
            if (!btn) return;

            const text = (btn.innerText || btn.textContent || '').trim();
            if (text.includes('Isi Otomatis')) {
                lastAutofillFieldRoot = btn.closest('.fi-fo-field-wrp, .fi-fo-field, [data-field-wrapper]') || document;
                return;
            }

            if (bypassClientIntercept) {
                return;
            }

            const modal = btn.closest('.fi-modal');
            const isDocAutofill = isAutofillConfirmAction(btn, modal);
            const isPressRelease =
                text.includes('Mulai Ekstrak') ||
                text.includes('Ambil Data') ||
                (modal && ((modal.innerText || '').includes('Auto-Fill Press Release') || (modal.innerText || '').includes('Ambil Data dari Tautan Berita')));

            if (isDocAutofill && !isPressRelease) {
                const localFile = window.SimkermaClientOcr?.findLocalUploadFile?.(lastAutofillFieldRoot);
                if (localFile) {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    runClientOcrBeforeSubmit(() => btn.click());
                    return;
                }
                autofillTriggered = true;
            } else if (isPressRelease) {
                autofillTriggered = true;
            }
        }, true);

        document.addEventListener('submit', (e) => {
            if (bypassClientIntercept) {
                return;
            }

            const modal = e.target.closest('.fi-modal');
            if (!modal) return;

            const modalText = modal.innerText || modal.textContent || '';
            const isDocAutofill = modalText.includes('Baca Dokumen Otomatis') || modalText.includes('Ekstrak Data Otomatis') || modalText.includes('Mulai Baca Berkas');
            const isPressRelease =
                modalText.includes('Auto-Fill Press Release') ||
                modalText.includes('Ambil Data dari Tautan Berita') ||
                modalText.includes('Mulai Ekstrak') ||
                modalText.includes('Ambil Data');

            if (isDocAutofill && !isPressRelease) {
                const localFile = window.SimkermaClientOcr?.findLocalUploadFile?.(lastAutofillFieldRoot);
                if (localFile) {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    runClientOcrBeforeSubmit(() => {
                        if (typeof e.target.requestSubmit === 'function') {
                            e.target.requestSubmit();
                        } else {
                            e.target.submit();
                        }
                    });
                    return;
                }
                autofillTriggered = true;
            } else if (isPressRelease) {
                autofillTriggered = true;
            }
        }, true);

        Livewire.hook('request', ({ payload, respond, succeed, fail }) => {
            const rawPayload = JSON.stringify(payload || {});

            const isOpeningModal = rawPayload.includes('mountFormComponentAction') || rawPayload.includes('mountAction');
            const isExecutingAction = rawPayload.includes('callMountedFormComponentAction') || rawPayload.includes('callMountedAction');
            const containsAutofill = rawPayload.includes('autofill') || rawPayload.includes('autofill_press_release');

            if (isOpeningModal && !isExecutingAction && !autofillTriggered) {
                return;
            }

            if (autofillTriggered || (isExecutingAction && containsAutofill)) {
                autofillTriggered = false;
                if (!isAutofillProcessing) {
                    startAutofillProgress({ manual: false, initialPercent: 5 });
                }

                if (typeof respond === 'function') {
                    respond(() => {});
                }
                if (typeof succeed === 'function') {
                    succeed(() => {
                        finishAutofillProgress(true);
                    });
                }
                if (typeof fail === 'function') {
                    fail(() => {
                        finishAutofillProgress(false);
                    });
                }
            }
        });

        Livewire.hook('commit', ({ succeed }) => {
            if (typeof succeed === 'function') {
                succeed(() => {
                    if (isAutofillProcessing && !isClientRunning) {
                        finishAutofillProgress(true);
                    }
                });
            }
        });
    });
</script>
