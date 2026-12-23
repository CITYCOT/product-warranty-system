/*
 * Camera QR scanning with pluggable decoders.
 *
 * Decoder adapters share one interface so a locally bundled cross-browser
 * decoder (planned for Phase 3) can be registered without touching the UI:
 *   { name, isSupported(): boolean, create(): Promise<{ detect(source): Promise<string|null> }> }
 * `source` may be a playing <video> element or an ImageBitmap (image upload).
 */

const TOKEN_PATTERN = /^[a-f0-9]{64}$/;

const barcodeDetectorAdapter = {
    name: "BarcodeDetector",
    isSupported() {
        return typeof window !== "undefined" && "BarcodeDetector" in window;
    },
    async create() {
        if (typeof window.BarcodeDetector.getSupportedFormats === "function") {
            const formats = await window.BarcodeDetector.getSupportedFormats();
            if (Array.isArray(formats) && !formats.includes("qr_code")) {
                throw new Error("QR format unsupported");
            }
        }
        const detector = new window.BarcodeDetector({ formats: ["qr_code"] });
        return {
            async detect(source) {
                const codes = await detector.detect(source);
                const value = codes[0]?.rawValue;
                return typeof value === "string" && value !== "" ? value : null;
            }
        };
    }
};

const decoderAdapters = [barcodeDetectorAdapter];

/** Phase 3: register a bundled decoder (e.g. a local jsQR adapter) as a fallback. */
export function registerQrDecoder(adapter) {
    if (adapter && typeof adapter.isSupported === "function" && typeof adapter.create === "function") {
        decoderAdapters.push(adapter);
    }
}

async function createDecoder() {
    for (const adapter of decoderAdapters) {
        if (!adapter.isSupported()) continue;
        try {
            return await adapter.create();
        } catch {
            // Try the next adapter.
        }
    }
    return null;
}

/**
 * Extracts a verification token from scanned or typed text. Accepts the bare
 * 64-character code (spaces ignored) or a verification link carrying it as
 * `token=` in the query string or fragment.
 */
export function extractVerificationToken(rawValue) {
    const text = String(rawValue ?? "").trim();
    const compact = text.replace(/\s+/g, "").toLowerCase();
    if (TOKEN_PATTERN.test(compact)) return compact;
    try {
        const url = new URL(text, window.location.href);
        const fromQuery = url.searchParams.get("token");
        const fromHash = new URLSearchParams(url.hash.replace(/^#/, "")).get("token");
        const candidate = String(fromQuery ?? fromHash ?? "").trim().toLowerCase();
        return TOKEN_PATTERN.test(candidate) ? candidate : "";
    } catch {
        return "";
    }
}

export function scannerSupport() {
    return {
        secureContext: window.isSecureContext === true,
        camera: Boolean(navigator.mediaDevices?.getUserMedia),
        decoder: decoderAdapters.some((adapter) => adapter.isSupported())
    };
}

function cameraErrorStatus(error) {
    const name = error?.name ?? "";
    if (name === "NotAllowedError" || name === "SecurityError" || name === "PermissionDeniedError") return "denied";
    if (name === "NotFoundError" || name === "OverconstrainedError" || name === "DevicesNotFoundError") return "not-found";
    if (name === "NotReadableError" || name === "TrackStartError" || name === "AbortError") return "busy";
    return "error";
}

/**
 * Creates a scanner bound to a <video> element.
 * onStatus(status) receives: requesting, scanning, timeout, denied, not-found,
 * busy, insecure, unsupported, error, stopped, paused.
 * onDetected(rawValue) returns true to stop scanning.
 */
export function createQrScanner({ video, onStatus, onDetected, timeoutMs = 15000, intervalMs = 400 }) {
    let stream = null;
    let decoder = null;
    let timer = null;
    let startTimeout = null;
    let detecting = false;
    let attempt = 0;
    let running = false;

    const report = (status) => {
        try {
            onStatus?.(status);
        } catch {
            // Status reporting must never break the camera lifecycle.
        }
    };

    const releaseStream = (mediaStream) => {
        for (const track of mediaStream?.getTracks?.() ?? []) track.stop();
    };

    const stop = (status = "stopped") => {
        attempt += 1;
        if (timer !== null) window.clearInterval(timer);
        if (startTimeout !== null) window.clearTimeout(startTimeout);
        timer = null;
        startTimeout = null;
        releaseStream(stream);
        stream = null;
        video.pause?.();
        video.srcObject = null;
        video.hidden = true;
        const wasRunning = running;
        running = false;
        if (wasRunning || status !== "stopped") report(status);
    };

    const scanFrame = async () => {
        if (!decoder || detecting || !video.videoWidth) return;
        detecting = true;
        try {
            const value = await decoder.detect(video);
            if (value && onDetected?.(value) === true) stop();
        } catch {
            // A single unreadable frame is expected; keep scanning.
        } finally {
            detecting = false;
        }
    };

    const requestStream = async () => {
        try {
            return await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: "environment" } },
                audio: false
            });
        } catch (error) {
            if (error?.name === "OverconstrainedError") {
                return navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            }
            throw error;
        }
    };

    const start = async () => {
        stop();
        const support = scannerSupport();
        if (!support.secureContext) {
            report("insecure");
            return;
        }
        if (!support.camera || !support.decoder) {
            report("unsupported");
            return;
        }
        const currentAttempt = ++attempt;
        running = true;
        report("requesting");
        decoder = await createDecoder();
        if (!decoder) {
            running = false;
            report("unsupported");
            return;
        }
        startTimeout = window.setTimeout(() => {
            if (currentAttempt === attempt && !stream) stop("timeout");
        }, timeoutMs);
        try {
            const mediaStream = await requestStream();
            if (currentAttempt !== attempt) {
                // The request finished after a stop, timeout or page exit.
                releaseStream(mediaStream);
                return;
            }
            window.clearTimeout(startTimeout);
            startTimeout = null;
            stream = mediaStream;
            for (const track of stream.getVideoTracks()) {
                track.addEventListener("ended", () => {
                    if (currentAttempt === attempt) stop("busy");
                });
            }
            video.srcObject = stream;
            video.hidden = false;
            await video.play().catch(() => undefined);
            report("scanning");
            timer = window.setInterval(() => void scanFrame(), intervalMs);
        } catch (error) {
            if (currentAttempt !== attempt) return;
            stop(cameraErrorStatus(error));
        }
    };

    const onPageHide = () => stop();
    const onVisibility = () => {
        if (document.visibilityState === "hidden" && running) stop("paused");
    };
    window.addEventListener("pagehide", onPageHide);
    document.addEventListener("visibilitychange", onVisibility);

    return {
        start,
        stop: () => stop(),
        isRunning: () => running,
        dispose() {
            window.removeEventListener("pagehide", onPageHide);
            document.removeEventListener("visibilitychange", onVisibility);
            stop();
        }
    };
}

/** Phase 3 hook: decode a QR code from an uploaded image file. */
export async function decodeImageFile(file) {
    if (!(file instanceof Blob) || typeof createImageBitmap !== "function") return "";
    const decoder = await createDecoder();
    if (!decoder) return "";
    const bitmap = await createImageBitmap(file);
    try {
        return extractVerificationToken(await decoder.detect(bitmap));
    } finally {
        bitmap.close?.();
    }
}
