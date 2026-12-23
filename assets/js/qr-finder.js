(function () {
    'use strict';

    let cameraScanner = null;
    let cameraRunning = false;
    let html5QrPromise = null;

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function ensureHtml5Qrcode(src) {
        if (typeof window.Html5Qrcode !== 'undefined') {
            return Promise.resolve();
        }
        if (html5QrPromise) {
            return html5QrPromise;
        }
        html5QrPromise = new Promise(function (resolve, reject) {
            const s = document.createElement('script');
            s.src = src;
            s.async = true;
            s.onload = resolve;
            s.onerror = function () {
                html5QrPromise = null;
                reject(new Error('Failed to load camera scanner library.'));
            };
            document.head.appendChild(s);
        });
        return html5QrPromise;
    }

    function stopCamera() {
        const wrap = document.getElementById('qrFinderCameraWrap');
        const btn = document.getElementById('qrFinderCamBtn');
        if (cameraScanner && cameraRunning) {
            cameraScanner.stop().catch(function () {}).finally(function () {
                try { cameraScanner.clear(); } catch (e) {}
                cameraRunning = false;
                if (wrap) wrap.classList.add('d-none');
                if (btn) btn.innerHTML = '<i class="bi bi-camera me-1"></i> Scan with Camera';
            });
            return;
        }
        cameraRunning = false;
        if (wrap) wrap.classList.add('d-none');
        if (btn) btn.innerHTML = '<i class="bi bi-camera me-1"></i> Scan with Camera';
    }

    function renderIdle() {
        const body = document.getElementById('qrFinderResultBody');
        const link = document.getElementById('qrFinderOpenLink');
        if (link) link.classList.add('d-none');
        if (!body) return;
        body.innerHTML = `
            <div class="text-center py-5 bg-white border rounded-3">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width:52px;height:52px;background:var(--primary-light);color:var(--primary);">
                    <i class="bi bi-compass fs-3"></i>
                </div>
                <h6 class="fw-bold text-dark mb-1">Ready to Find Item Status</h6>
                <p class="text-muted small mx-auto mb-0" style="max-width:420px;">
                    Scan any sticker with a barcode reader or type the identifier above to reveal which concern owns it, product details, and its historical journey.
                </p>
            </div>
        `;
    }

    function renderResult(data) {
        const body = document.getElementById('qrFinderResultBody');
        const link = document.getElementById('qrFinderOpenLink');
        if (!body) return;

        if (!data || !data.found) {
            if (link) link.classList.add('d-none');
            body.innerHTML = `
                <div class="alert alert-warning d-flex align-items-center gap-2 mb-0 rounded-3">
                    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    <div>
                        <div class="fw-semibold">Item Not Found</div>
                        <div class="small">${esc(data && data.message ? data.message : 'No matching record found.')}</div>
                    </div>
                </div>
            `;
            return;
        }

        const toneMap = {
            success: 'bg-success-subtle text-success border-success-subtle',
            danger: 'bg-danger-subtle text-danger border-danger-subtle',
            warning: 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
            info: 'bg-info-subtle text-info-emphasis border-info-subtle',
            primary: 'bg-primary-subtle text-primary border-primary-subtle',
            secondary: 'bg-secondary-subtle text-secondary border-secondary-subtle'
        };
        const statusCls = toneMap[data.status_tone] || toneMap.secondary;
        const labelVariantId = Number.parseInt(data.variant_id, 10);
        const labelConcernId = Number.parseInt(data.concern && data.concern.id, 10);
        const canPrintProductLabel = window.qrFinderCanPrintLabel === true
            && labelVariantId > 0
            && labelConcernId > 0
            && ['VARIANT', 'QC_PIECE'].includes(data.entity_type);
        const productLabelAction = canPrintProductLabel
            ? `<form action="${esc(window.qrFinderGenerateLabelUrl || '')}" method="post" target="_blank" rel="noopener" class="d-flex align-items-end gap-2">
                   <input type="hidden" name="csrf_token" value="${esc(window.qrFinderCsrfToken || '')}">
                   <input type="hidden" name="label_type" value="variant">
                   <input type="hidden" name="label_layout" value="product_adding">
                   <input type="hidden" name="item_id" value="0">
                   <input type="hidden" name="variant_id" value="${labelVariantId}">
                   <input type="hidden" name="concern_id" value="${labelConcernId}">
                   <div>
                       <label for="qrFinderLabelCopies" class="form-label small fw-semibold mb-1">Copies</label>
                       <input type="number" class="form-control form-control-sm" name="qty" id="qrFinderLabelCopies" min="1" max="5000" value="1" required style="width:82px;">
                   </div>
                   <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap">
                       <i class="bi bi-printer-fill me-1"></i>Preview &amp; Print Label
                   </button>
               </form>`
            : '';

        const detailsEntries = Object.entries(data.details || {});
        const detailRows = [];
        for (let i = 0; i < detailsEntries.length; i += 2) {
            const left = detailsEntries[i];
            const right = detailsEntries[i + 1];
            detailRows.push(`
                <tr>
                    <th class="bg-light text-muted text-uppercase fw-semibold" style="width:18%;font-size:0.7rem;letter-spacing:0.03em;">${esc(left[0])}</th>
                    <td class="fw-semibold text-dark text-break" style="width:32%;font-size:0.84rem;">${esc(left[1])}</td>
                    ${right
                        ? `<th class="bg-light text-muted text-uppercase fw-semibold" style="width:18%;font-size:0.7rem;letter-spacing:0.03em;">${esc(right[0])}</th>
                           <td class="fw-semibold text-dark text-break" style="width:32%;font-size:0.84rem;">${esc(right[1])}</td>`
                        : `<th class="bg-light" style="width:18%;"></th><td style="width:32%;"></td>`}
                </tr>
            `);
        }
        const detailsTableHtml = detailRows.length
            ? `<div class="table-responsive mb-3">
                   <table class="table table-sm table-bordered align-middle mb-0">
                       <tbody>${detailRows.join('')}</tbody>
                   </table>
               </div>`
            : '';

        const locs = Array.isArray(data.locations) ? data.locations : [];
        const locHtml = locs.length
            ? `<div class="table-responsive mb-3">
                   <table class="table table-sm table-bordered align-middle mb-0">
                       <thead class="table-light">
                           <tr>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Stock Location</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;width:130px;">Quantity</th>
                           </tr>
                       </thead>
                       <tbody>
                           ${locs.map(function (l) {
                               return `<tr>
                                   <td class="fw-medium text-dark small"><i class="bi bi-geo-alt-fill me-1.5" style="color:var(--primary);"></i>${esc(l.location)}</td>
                                   <td class="text-end fw-bold text-dark small">${esc(l.qty)}</td>
                               </tr>`;
                           }).join('')}
                       </tbody>
                   </table>
               </div>`
            : '<div class="text-muted small mb-3">No active stock locations recorded.</div>';

        const journey = Array.isArray(data.journey) ? data.journey : [];
        const journeyHtml = journey.length
            ? `<div class="table-responsive" style="max-height:210px;overflow-y:auto;">
                   <table class="table table-sm table-hover table-bordered align-middle mb-0">
                       <thead class="table-light sticky-top">
                           <tr>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;width:145px;">Date &amp; Time</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Module</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Location &amp; Notes</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;width:80px;">Qty</th>
                           </tr>
                       </thead>
                       <tbody>
                           ${journey.map(function (j) {
                               const isPos = String(j.qty_change || '').startsWith('+');
                               const qCls = isPos ? 'text-success' : 'text-danger';
                               return `<tr>
                                   <td class="text-muted text-nowrap" style="font-size:0.76rem;">${esc(j.date)}</td>
                                   <td class="fw-semibold text-dark" style="font-size:0.8rem;">${esc(j.title)}</td>
                                   <td class="text-muted" style="font-size:0.78rem;">${esc(j.detail)}</td>
                                   <td class="text-end fw-bold ${qCls}" style="font-size:0.8rem;">${esc(j.qty_change)}</td>
                               </tr>`;
                           }).join('')}
                       </tbody>
                   </table>
               </div>`
            : '<div class="text-muted small py-2">No stock ledger movement recorded yet.</div>';

        const pipeline = Array.isArray(data.pipeline) ? data.pipeline : [];
        const hasRollStage = pipeline.some(function (p) {
            const st = String((p && p.stage) || '').toLowerCase();
            return st.includes('roll') || st.includes('cutting') || st.includes('stitching') || st.includes('qc');
        });
        const originFlowTitle = hasRollStage ? 'Roll-to-Stock / Origin Flow' : 'Purchase & Stock Origin Flow';
        const pipelineHtml = pipeline.length
            ? `<div class="text-uppercase text-muted fw-bold mb-1.5" style="font-size:0.7rem;letter-spacing:0.04em;">${originFlowTitle}</div>
               <div class="table-responsive mb-3">
                   <table class="table table-sm table-bordered align-middle mb-0">
                       <thead class="table-light">
                           <tr>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Stage</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Ref No</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Details</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Qty</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Status</th>
                           </tr>
                       </thead>
                       <tbody>
                           ${pipeline.map(function (p) {
                               return `<tr>
                                   <td class="fw-semibold text-dark small">${esc(p.stage)}</td>
                                   <td class="font-monospace small">${esc(p.ref_no)}</td>
                                   <td class="text-muted small">${esc(p.details)}</td>
                                   <td class="text-end fw-semibold small">${esc(p.qty)}</td>
                                   <td><span class="badge bg-light text-dark border">${esc(p.status)}</span></td>
                               </tr>`;
                           }).join('')}
                       </tbody>
                   </table>
               </div>`
            : '';

        const prodVars = Array.isArray(data.produced_variants) ? data.produced_variants : [];
        const prodVarsHtml = prodVars.length
            ? `<div class="text-uppercase text-muted fw-bold mb-1.5" style="font-size:0.7rem;letter-spacing:0.04em;">Produced Finished Stock</div>
               <div class="table-responsive mb-3">
                   <table class="table table-sm table-bordered align-middle mb-0">
                       <thead class="table-light">
                           <tr>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Code</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Product</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Size / Color</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Selling / MRP</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Live Stock</th>
                           </tr>
                       </thead>
                       <tbody>
                           ${prodVars.map(function (v) {
                               return `<tr>
                                   <td class="font-monospace small">${esc(v.code)}</td>
                                   <td class="fw-semibold text-dark small">${esc(v.name)}</td>
                                   <td class="small">${esc(v.size)} / ${esc(v.color)}</td>
                                   <td class="text-end small">${esc(v.price)} <span class="text-muted">(${esc(v.mrp)})</span></td>
                                   <td class="text-end fw-bold text-primary small">${esc(v.live_stock)}</td>
                               </tr>`;
                           }).join('')}
                       </tbody>
                   </table>
               </div>`
            : '';

        const billingRows = Array.isArray(data.billing_rows) ? data.billing_rows : [];
        const billingHtml = billingRows.length
            ? `<div class="text-uppercase text-muted fw-bold mb-1.5" style="font-size:0.7rem;letter-spacing:0.04em;">POS Billing &amp; Discounts</div>
               <div class="table-responsive mb-3">
                   <table class="table table-sm table-bordered align-middle mb-0">
                       <thead class="table-light">
                           <tr>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Invoice</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Date</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Qty</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Price</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Discount</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Total</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Status</th>
                           </tr>
                       </thead>
                       <tbody>
                           ${billingRows.map(function (b) {
                               return `<tr>
                                   <td class="font-monospace fw-semibold small">${esc(b.invoice_no)}</td>
                                   <td class="text-muted small">${esc(b.date)}</td>
                                   <td class="text-end small">${esc(b.qty)}</td>
                                   <td class="text-end small">${esc(b.price)}</td>
                                   <td class="text-end text-success small">${esc(b.discount)}</td>
                                   <td class="text-end fw-bold small">${esc(b.total)}</td>
                                   <td><span class="badge bg-light text-dark border">${esc(b.status)}</span></td>
                               </tr>`;
                           }).join('')}
                       </tbody>
                   </table>
               </div>`
            : '';

        const damageRows = Array.isArray(data.damage_rows) ? data.damage_rows : [];
        const damageHtml = damageRows.length
            ? `<div class="text-uppercase text-muted fw-bold mb-1.5" style="font-size:0.7rem;letter-spacing:0.04em;">Damages &amp; Quarantine</div>
               <div class="table-responsive mb-3">
                   <table class="table table-sm table-bordered align-middle mb-0">
                       <thead class="table-light">
                           <tr>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Damage No</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Date</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Qty</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Reason / Action</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Status</th>
                           </tr>
                       </thead>
                       <tbody>
                           ${damageRows.map(function (d) {
                               return `<tr>
                                   <td class="font-monospace fw-semibold small">${esc(d.damage_no)}</td>
                                   <td class="text-muted small">${esc(d.date)}</td>
                                   <td class="text-end text-danger fw-semibold small">${esc(d.qty)}</td>
                                   <td class="small">${esc(d.reason)} (${esc(d.action)})</td>
                                   <td><span class="badge bg-light text-dark border">${esc(d.status)}</span></td>
                               </tr>`;
                           }).join('')}
                       </tbody>
                   </table>
               </div>`
            : '';

        const exchangeRows = Array.isArray(data.exchange_rows) ? data.exchange_rows : [];
        const exchangeHtml = exchangeRows.length
            ? `<div class="text-uppercase text-muted fw-bold mb-1.5" style="font-size:0.7rem;letter-spacing:0.04em;">Returns &amp; Exchanges</div>
               <div class="table-responsive mb-3">
                   <table class="table table-sm table-bordered align-middle mb-0">
                       <thead class="table-light">
                           <tr>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Ref No</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Type</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Date</th>
                               <th class="text-uppercase text-muted text-end" style="font-size:0.7rem;">Qty</th>
                               <th class="text-uppercase text-muted" style="font-size:0.7rem;">Details</th>
                           </tr>
                       </thead>
                       <tbody>
                           ${exchangeRows.map(function (ex) {
                               return `<tr>
                                   <td class="font-monospace fw-semibold small">${esc(ex.ref_no)}</td>
                                   <td class="small">${esc(ex.type)}</td>
                                   <td class="text-muted small">${esc(ex.date)}</td>
                                   <td class="text-end fw-semibold small">${esc(ex.qty)}</td>
                                   <td class="text-muted small">${esc(ex.detail)}</td>
                               </tr>`;
                           }).join('')}
                       </tbody>
                   </table>
               </div>`
            : '';

        const concernName = (data.concern && data.concern.name) ? data.concern.name : 'Unknown Concern';
        const concernCode = (data.concern && data.concern.code) ? ` (${data.concern.code})` : '';

        body.innerHTML = `
            <div class="card border shadow-sm rounded-3 overflow-hidden">
                <div class="card-body p-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-2.5 mb-3 border-bottom">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <span class="badge bg-primary text-white"><i class="bi bi-building me-1"></i>${esc(concernName)}${esc(concernCode)}</span>
                                <span class="badge bg-secondary-subtle text-dark border">${esc(data.badge_label)}</span>
                                <span class="badge border ${statusCls}">${esc(data.status)}</span>
                            </div>
                            <h5 class="fw-bold text-dark mb-0">${esc(data.title)}</h5>
                            <div class="text-muted small">${esc(data.subtitle)} &bull; <span class="font-monospace">${esc(data.code)}</span></div>
                        </div>
                        ${productLabelAction}
                    </div>

                    <div class="text-uppercase text-muted fw-bold mb-1.5" style="font-size:0.7rem;letter-spacing:0.04em;">Product &amp; Item Details</div>
                    ${detailsTableHtml}

                    ${pipelineHtml}
                    ${prodVarsHtml}

                    <div class="text-uppercase text-muted fw-bold mb-1.5" style="font-size:0.7rem;letter-spacing:0.04em;">Current Stock Locations</div>
                    ${locHtml}

                    ${billingHtml}
                    ${damageHtml}
                    ${exchangeHtml}

                    <div class="text-uppercase text-muted fw-bold mb-1.5" style="font-size:0.7rem;letter-spacing:0.04em;">Lifecycle Journey</div>
                    ${journeyHtml}
                </div>
            </div>
        `;

        if (link && data.quick_link && window.qrFinderBaseUrl !== undefined) {
            link.href = window.qrFinderBaseUrl + data.quick_link;
            link.classList.remove('d-none');
        }
    }

    function traceCode(rawCode) {
        const code = String(rawCode || '').trim();
        const body = document.getElementById('qrFinderResultBody');
        if (!code) {
            renderIdle();
            return;
        }
        if (body) {
            body.innerHTML = '<div class="text-center py-5 bg-white border rounded-3 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Tracing QR status across concerns...</div>';
        }
        fetch(window.qrFinderEndpoint + '?code=' + encodeURIComponent(code), {
            headers: { 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(renderResult)
            .catch(function () {
                renderResult({ found: false, message: 'Network error while tracing QR code.' });
            });
    }

    function initQrFinder() {
        const modalEl = document.getElementById('modalUniversalQrFinder');
        const input = document.getElementById('qrFinderInput');
        const traceBtn = document.getElementById('qrFinderTraceBtn');
        const refreshBtn = document.getElementById('qrFinderRefreshBtn');
        const clearBtn = document.getElementById('qrFinderClearBtn');
        const camBtn = document.getElementById('qrFinderCamBtn');

        if (!modalEl || !input) return;

        function resetFinderToEmpty() {
            stopCamera();
            input.value = '';
            renderIdle();
            input.focus();
        }

        modalEl.addEventListener('shown.bs.modal', function () {
            input.focus();
            input.select();
        });
        modalEl.addEventListener('hidden.bs.modal', function () {
            stopCamera();
        });

        if (traceBtn) {
            traceBtn.addEventListener('click', function () {
                traceCode(input.value);
            });
        }
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                traceCode(input.value);
            }
        });
        if (refreshBtn) {
            refreshBtn.addEventListener('click', resetFinderToEmpty);
        }
        if (clearBtn) {
            clearBtn.addEventListener('click', resetFinderToEmpty);
        }
        if (camBtn) {
            camBtn.addEventListener('click', function () {
                if (cameraRunning) {
                    stopCamera();
                    return;
                }
                const wrap = document.getElementById('qrFinderCameraWrap');
                camBtn.disabled = true;
                camBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Starting camera...';
                ensureHtml5Qrcode(window.qrFinderScannerScript)
                    .then(function () {
                        if (wrap) wrap.classList.remove('d-none');
                        cameraScanner = new window.Html5Qrcode('qrFinderReader');
                        return cameraScanner.start(
                            { facingMode: 'environment' },
                            { fps: 10, qrbox: { width: 220, height: 220 } },
                            function (decodedText) {
                                input.value = decodedText;
                                stopCamera();
                                traceCode(decodedText);
                            },
                            function () {}
                        );
                    })
                    .then(function () {
                        cameraRunning = true;
                        camBtn.disabled = false;
                        camBtn.innerHTML = '<i class="bi bi-stop-circle me-1"></i> Stop Camera';
                    })
                    .catch(function (err) {
                        camBtn.disabled = false;
                        stopCamera();
                        renderResult({ found: false, message: err && err.message ? err.message : 'Unable to access camera.' });
                    });
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initQrFinder);
    } else {
        initQrFinder();
    }
})();
