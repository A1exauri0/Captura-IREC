/**
 * Driver de navegador para lectores ZKTeco ZK9500 vía servicio local ZKBIOOnline (FPOnline v5.x).
 * Port directo de biometrics/zkbioonline_driver.py para operar desde Captura-IREC web sin .exe local.
 */
(function (global) {
    'use strict';

    const STORAGE_KEY_URL = 'zkbioonline_base_url';
    const DEFAULT_URLS = [
        'http://127.0.0.1:22001/ZKBIOOnline',
        'https://127.0.0.1:24008/ZKBIOOnline',
    ];
    const CONSISTENCY_MIN_SCORE = 45;

    function sleep(ms, signal) {
        return new Promise((resolve, reject) => {
            if (signal && signal.aborted) {
                return reject(new DOMException('Captura cancelada', 'AbortError'));
            }
            const t = setTimeout(() => {
                if (signal) signal.removeEventListener('abort', onAbort);
                resolve();
            }, ms);
            function onAbort() {
                clearTimeout(t);
                reject(new DOMException('Captura cancelada', 'AbortError'));
            }
            if (signal) signal.addEventListener('abort', onAbort, { once: true });
        });
    }

    function isTransientNetworkError(err) {
        if (!err) return false;
        if (err.isTransient) return true;
        if (err.code === 'REQUEST_TIMEOUT' || err.code === 'FETCH_ERROR' || err.code === 'INVALID_JSON') return true;
        if (err.name === 'TypeError') return true;
        const msg = String(err.message || '').toLowerCase();
        return msg.includes('failed to fetch') || msg.includes('networkerror') || msg.includes('load failed') || msg.includes('fetch');
    }

    async function fetchJsonWithTimeout(url, options = {}, timeoutMs = 5000) {
        const ctrl = new AbortController();
        let timedOut = false;
        const timer = setTimeout(() => {
            timedOut = true;
            ctrl.abort();
        }, timeoutMs);
        const externalSignal = options.signal;

        const onExtAbort = () => ctrl.abort();
        if (externalSignal) {
            if (externalSignal.aborted) {
                clearTimeout(timer);
                throw new DOMException('Captura cancelada', 'AbortError');
            }
            externalSignal.addEventListener('abort', onExtAbort, { once: true });
        }

        try {
            const resp = await fetch(url, {
                ...options,
                signal: ctrl.signal,
                mode: 'cors',
                cache: 'no-store',
            });
            if (!resp.ok) {
                const httpErr = new Error(`HTTP ${resp.status}`);
                httpErr.status = resp.status;
                httpErr.isTransient = resp.status >= 500 || resp.status === 408 || resp.status === 429;
                throw httpErr;
            }
            const raw = await resp.text();
            try {
                return raw ? JSON.parse(raw) : {};
            } catch (_) {
                const parseErr = new Error('Respuesta JSON incompleta de ZKBIOOnline');
                parseErr.code = 'INVALID_JSON';
                parseErr.isTransient = true;
                throw parseErr;
            }
        } catch (err) {
            if (externalSignal && externalSignal.aborted) {
                throw new DOMException('Captura cancelada', 'AbortError');
            }
            if (timedOut) {
                const toErr = new Error('Tiempo de espera agotado al consultar ZKBIOOnline local.');
                toErr.code = 'REQUEST_TIMEOUT';
                toErr.isTransient = true;
                throw toErr;
            }
            if (err && err.name === 'TypeError') {
                const netErr = new Error(err.message || 'Failed to fetch');
                netErr.code = 'FETCH_ERROR';
                netErr.isTransient = true;
                throw netErr;
            }
            throw err;
        } finally {
            clearTimeout(timer);
            if (externalSignal) externalSignal.removeEventListener('abort', onExtAbort);
        }
    }

    class ZKBioOnlineDriver {
        constructor(configuredUrl = null) {
            const saved = (typeof localStorage !== 'undefined' && localStorage.getItem(STORAGE_KEY_URL)) || '';
            this.configuredUrl = (configuredUrl || saved || DEFAULT_URLS[0]).trim().replace(/\/+$/, '');
            this.activeUrl = this.configuredUrl;
            this.connected = false;
            this.serverVersion = '5.x';
            this.engVersion = '10.0';
            this.templateFormat = 'zkfp10';
        }

        get deviceModel() {
            return `ZKTeco ZK9500 (ZKBioOnline v${this.serverVersion})`;
        }

        setConfiguredUrl(url) {
            const clean = String(url || '').trim().replace(/\/+$/, '');
            if (clean) {
                this.configuredUrl = clean;
                this.activeUrl = clean;
                try { localStorage.setItem(STORAGE_KEY_URL, clean); } catch (_) {}
            }
        }

        async _get(path, params = null, timeoutMs = 4500, signal = null) {
            const qs = params ? ('?' + new URLSearchParams(params).toString()) : '';
            const url = `${this.activeUrl}/${path.replace(/^\/+/, '')}${qs}`;
            return await fetchJsonWithTimeout(url, { method: 'GET', signal }, timeoutMs);
        }

        async _getWithRetry(path, params = null, timeoutMs = 4500, signal = null, maxRetries = 2) {
            let lastErr = null;
            for (let attempt = 0; attempt <= maxRetries; attempt++) {
                try {
                    return await this._get(path, params, timeoutMs, signal);
                } catch (err) {
                    if (err && err.name === 'AbortError') throw err;
                    lastErr = err;
                    if (!isTransientNetworkError(err) || attempt === maxRetries) {
                        break;
                    }
                    await sleep(180 * (attempt + 1), signal);
                    if (attempt === maxRetries - 1) {
                        try {
                            await this.connect();
                        } catch (_) {}
                    }
                }
            }
            if (isTransientNetworkError(lastErr)) {
                this.connected = false;
                const wrapped = new Error(
                    'Se perdió la comunicación con ZKBIOOnline local (error de fetch). ' +
                    'Verifica que el servicio ZKBIOOnline esté activo y el lector ZK9500 conectado.'
                );
                wrapped.code = 'FETCH_ERROR';
                wrapped.isTransient = true;
                wrapped.cause = lastErr;
                throw wrapped;
            }
            throw lastErr;
        }

        async connect() {
            const candidates = [];
            if (this.configuredUrl) candidates.push(this.configuredUrl);
            for (const u of DEFAULT_URLS) {
                if (!candidates.includes(u)) candidates.push(u);
            }

            let lastError = null;
            for (const candidate of candidates) {
                this.activeUrl = candidate;
                try {
                    const info = await this._get('/info', null, 3500);
                    if (Number(info && info.ret) === 0) {
                        const data = info.data || {};
                        this.serverVersion = String(data.server_version || '5.x');
                        const biometrics = Array.isArray(data.biometric) ? data.biometric : [];
                        for (const bio of biometrics) {
                            if (bio && bio.type === 'fingerprint') {
                                this.engVersion = String(bio.engversion || '10.0');
                            }
                        }
                        this.connected = true;
                        try { localStorage.setItem(STORAGE_KEY_URL, candidate); } catch (_) {}
                        return {
                            ok: true,
                            url: this.activeUrl,
                            serverVersion: this.serverVersion,
                            engVersion: this.engVersion,
                            deviceModel: this.deviceModel,
                        };
                    }
                } catch (err) {
                    lastError = err;
                }
            }

            this.connected = false;
            throw new Error(
                'No se pudo conectar al servicio local ZKBIOOnline Service en 127.0.0.1 (puertos 22001 / 24008). ' +
                'Verifica que el servicio ZKBIOOnline esté iniciado en esta PC y el lector ZK9500 esté conectado por USB.' +
                (lastError ? ` [${lastError.message}]` : '')
            );
        }

        async cancelCapture() {
            if (!this.activeUrl) return;
            try {
                await this._get('/fingerprint/cancelCapture', null, 1500);
            } catch (_) {
                // Ignorar errores al cancelar
            }
        }

        async captureSample({ timeoutMs = 15000, signal = null, onQuality = null, onImage = null } = {}) {
            if (!this.connected) {
                await this.connect();
            }

            // type=2 = captura única (1 toque)
            let begin = await this._getWithRetry('/fingerprint/beginCapture', { type: 2, FakeFunOn: 0 }, 4500, signal, 2);
            if (Number(begin && begin.ret) !== 0) {
                // Si quedó una captura colgada (Busy), cancelar y reintentar una vez
                await this.cancelCapture();
                await sleep(180, signal);
                begin = await this._getWithRetry('/fingerprint/beginCapture', { type: 2, FakeFunOn: 0 }, 4500, signal, 2);
                if (Number(begin && begin.ret) !== 0) {
                    const errTxt = (begin && begin.error) ? begin.error : `código ${begin ? begin.ret : -1}`;
                    throw new Error(`ZKBIOOnline no pudo abrir el lector ZK9500 (${errTxt}). Verifica la conexión USB.`);
                }
            }

            const deadline = Date.now() + timeoutMs;
            let lastQuality = 85;
            let consecutiveErrors = 0;

            try {
                while (Date.now() < deadline) {
                    if (signal && signal.aborted) {
                        await this.cancelCapture();
                        throw new DOMException('Captura cancelada', 'AbortError');
                    }

                    // Consultar calidad / imagen si hay dedo colocado
                    try {
                        const imgResp = await this._get('/fingerprint/getImage', null, 2500, signal);
                        consecutiveErrors = 0;
                        if (Number(imgResp && imgResp.ret) === 0 && imgResp.data) {
                            const q = Number(imgResp.data.quality || 0);
                            if (q > 0) {
                                lastQuality = Math.max(1, Math.min(100, Math.round(q)));
                                if (typeof onQuality === 'function') onQuality(lastQuality);
                            }
                            const imgB64 = imgResp.data.jpg_base64 || imgResp.data.image || null;
                            if (imgB64 && typeof onImage === 'function') {
                                onImage(imgB64);
                            }
                        }
                    } catch (e) {
                        if (e && e.name === 'AbortError') throw e;
                        // Ignorar errores transitorios en getImage (se validan en getTemplate)
                    }

                    // Consultar plantilla biométrica extraída (tolerando micro-cortes de ZKBIOOnline local)
                    try {
                        const tplResp = await this._get('/fingerprint/getTemplate', null, 3000, signal);
                        consecutiveErrors = 0;
                        if (Number(tplResp && tplResp.ret) === 0 && tplResp.data) {
                            const templateB64 = String(tplResp.data.template || '').trim();
                            if (templateB64.length > 0) {
                                return {
                                    data_b64: templateB64,
                                    quality: lastQuality,
                                    formato: this.templateFormat,
                                    device_model: this.deviceModel,
                                };
                            }
                        }
                    } catch (e) {
                        if (e && e.name === 'AbortError') throw e;
                        if (!isTransientNetworkError(e)) throw e;
                        consecutiveErrors++;
                        if (consecutiveErrors >= 5) {
                            this.connected = false;
                            const connErr = new Error(
                                'Se perdió la comunicación con ZKBIOOnline local durante la lectura (error de fetch). ' +
                                'Verifica que el servicio esté activo y el lector ZK9500 conectado.'
                            );
                            connErr.code = 'FETCH_ERROR';
                            connErr.isTransient = true;
                            throw connErr;
                        }
                        await sleep(220, signal);
                        continue;
                    }

                    await sleep(150, signal);
                }

                await this.cancelCapture();
                const timeoutErr = new Error('Tiempo de espera agotado: coloca el dedo firmemente sobre el lector ZK9500.');
                timeoutErr.code = 'TIMEOUT';
                throw timeoutErr;
            } catch (err) {
                if (err && err.name === 'AbortError') {
                    await this.cancelCapture();
                }
                throw err;
            }
        }

        async verify(regTemplate, verTemplate, { throwOnNetworkError = false } = {}) {
            const url = `${this.activeUrl}/fingerprint/verify`;
            const jsonBody = JSON.stringify({ reg: regTemplate, ver: verTemplate });
            let lastNetErr = null;
            let gotValidResponse = false;

            // 1. JSON con Content-Type: text/plain (petición CORS simple sin preflight OPTIONS,
            //    ya que ZKBIOOnline v5.x no devuelve Access-Control-Allow-Headers: Content-Type).
            //    Hasta 2 intentos ante micro-cortes de socket del servicio local.
            for (let attempt = 0; attempt < 2; attempt++) {
                try {
                    const data = await fetchJsonWithTimeout(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'text/plain;charset=UTF-8' },
                        body: jsonBody,
                    }, 4500);
                    gotValidResponse = true;
                    if (Number(data && data.ret) === 0) {
                        const payload = (data.data && typeof data.data === 'object') ? data.data : {};
                        return Number(payload.score ?? data.score ?? 0) || 0;
                    }
                    // Si respondió pero con ret !== 0, probar fallback application/json abajo
                    break;
                } catch (err) {
                    lastNetErr = err;
                    if (attempt === 0 && isTransientNetworkError(err)) {
                        await sleep(140);
                        continue;
                    }
                    break;
                }
            }

            // 2. Fallback JSON estándar (solo si text/plain no dio ret=0)
            try {
                const data = await fetchJsonWithTimeout(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: jsonBody,
                }, 4500);
                gotValidResponse = true;
                if (Number(data && data.ret) === 0) {
                    const payload = (data.data && typeof data.data === 'object') ? data.data : {};
                    return Number(payload.score ?? data.score ?? 0) || 0;
                }
            } catch (err) {
                lastNetErr = lastNetErr || err;
            }

            if (!gotValidResponse && throwOnNetworkError && lastNetErr) {
                this.connected = false;
                const netErr = new Error(
                    'No se pudo verificar las muestras contra ZKBIOOnline local (error de fetch). ' +
                    'Intenta de nuevo o verifica que el servicio local siga activo.'
                );
                netErr.code = 'FETCH_ERROR';
                netErr.isTransient = true;
                throw netErr;
            }

            return 0;
        }

        async mergeThreeSamples(s1, s2, s3) {
            if (!this.connected) {
                await this.connect();
            }

            // Ejecutar verificaciones de forma secuencial para no saturar el servidor HTTP embebido de ZKBIOOnline
            const score12 = await this.verify(s1.data_b64, s2.data_b64, { throwOnNetworkError: true });
            const score13 = await this.verify(s1.data_b64, s3.data_b64, { throwOnNetworkError: true });
            const score23 = await this.verify(s2.data_b64, s3.data_b64, { throwOnNetworkError: true });

            if (Math.min(score12, score13, score23) < CONSISTENCY_MIN_SCORE) {
                throw new Error(
                    `Las 3 lecturas no coinciden como el mismo dedo (similitud: ${score12}/${score13}/${score23}). ` +
                    'Coloca el mismo dedo 3 veces limpiamente.'
                );
            }

            const best = [s1, s2, s3].reduce((a, b) => (b.quality > a.quality ? b : a), s1);
            const avgQuality = Math.round((s1.quality + s2.quality + s3.quality) / 3);

            return {
                template_b64: best.data_b64,
                muestra_1_b64: s1.data_b64,
                muestra_2_b64: s2.data_b64,
                muestra_3_b64: s3.data_b64,
                avg_quality: avgQuality,
                scores: [score12, score13, score23],
                formato: this.templateFormat,
                device_model: this.deviceModel,
            };
        }

        async identify1ToN(probe, gallery, threshold = 60, onProgress = null) {
            if (!this.connected) {
                await this.connect();
            }

            let bestScore = 0;
            let bestItem = null;
            const total = gallery.length;

            for (let i = 0; i < total; i++) {
                const item = gallery[i];
                if (!item || (item.formato && item.formato !== this.templateFormat)) {
                    continue;
                }
                const score = await this.verify(item.template, probe.data_b64);
                if (score > bestScore) {
                    bestScore = score;
                    bestItem = item;
                }
                if (typeof onProgress === 'function' && (i % 10 === 0 || i === total - 1)) {
                    onProgress(i + 1, total);
                }
                // Cortocircuito para respuesta instantánea cuando hay coincidencia muy alta
                if (bestScore >= 90) {
                    break;
                }
            }

            if (bestItem && bestScore >= threshold) {
                return {
                    matched: true,
                    score: bestScore,
                    huella_id: bestItem.id,
                    user_id: bestItem.user_id,
                    user_name: bestItem.user_name,
                    dedo_nombre: bestItem.dedo_nombre,
                };
            }

            return { matched: false, score: bestScore };
        }
    }

    global.ZKBioOnlineDriver = ZKBioOnlineDriver;
})(window);
