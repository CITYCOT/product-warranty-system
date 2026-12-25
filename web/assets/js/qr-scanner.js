/*
 * Camera QR scanning with pluggable decoders.
 *
 * Decoder adapters share one interface. The browser's BarcodeDetector is
 * tried first; the locally bundled jsQR library (Apache-2.0, see
 * assets/vendor/README.md) is the fallback and is loaded only when needed:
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

let jsQrLoading = null;

function loadJsQr() {
    if (typeof window.jsQR === "function") return Promise.resolve(window.jsQR);
    if (!jsQrLoading) {
        jsQrLoading = new Promise((resolve, reject) => {
            const script = document.createElement("script");
            script.src = new URL("../vendor/jsqr/jsQR.js", import.meta.url).href;
            script.async = true;
            script.addEventListener("load", () => (typeof window.jsQR === "function" ? resolve(window.jsQR) : reject(new Error("jsQR unavailable"))));
            script.addEventListener("error", () => {
                jsQrLoading = null;
                reject(new Error("jsQR could not be loaded"));
            });
            document.head.append(script);
        });
    }
    return jsQrLoading;
}

/** Bundled jsQR decoder: reads a frame from a <video> or an ImageBitmap through a canvas. */
const jsQrAdapter = {
    name: "jsQR",
    isSupported() {
        return typeof document !== "undefined" && typeof document.createElement("canvas").getContext === "function";
    },
    async create() {
        const decode = await loadJsQr();
        const canvas = document.createElement("canvas");
        const context = canvas.getContext("2d", { willReadFrequently: true });
        return {
            async detect(source) {
                const width = source.videoWidth || source.width || 0;
                const height = source.videoHeight || source.height || 0;
                if (!width || !height) return null;
                // Large photos are scaled down; QR codes stay readable and decoding stays fast.
                const scale = Math.min(1, 1280 / Math.max(width, height));
                canvas.width = Math.round(width * scale);
                canvas.height = Math.round(height * scale);
                context.drawImage(source, 0, 0, canvas.width, canvas.height);
                const image = context.getImageData(0, 0, canvas.width, canvas.height);
                const result = decode(image.data, image.width, image.height, { inversionAttempts: "attemptBoth" });
                return result && typeof result.data === "string" && result.data !== "" ? result.data : null;
            }
        };
    }
};

const decoderAdapters = [barcodeDetectorAdapter, jsQrAdapter];

/** Registers an additional decoder adapter (tried after the built-in ones). */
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

/**
 * Cameras available to the page. Browsers reveal camera names only after the
 * person has allowed camera access, so call this once scanning has started.
 */
export async function listCameras() {
    try {
        const devices = await navigator.mediaDevices?.enumerateDevices?.();
        return (devices ?? []).filter((device) => device.kind === "videoinput").map((device, index) => ({
            id: device.deviceId,
            label: device.label || `Camera ${index + 1}`
        }));
    } catch {
        return [];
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
 * onStatus(status) receives: preparing, requesting, scanning, timeout, denied, not-found,
 * busy, insecure, unsupported, error, stopped, paused.
 * onDetected(rawValue) returns true to stop scanning.
 */
export function createQrScanner({ video, onStatus, onDetected, timeoutMs = 30000, intervalMs = 400 }) {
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

    const requestStream = async (deviceId) => {
        try {
            return await navigator.mediaDevices.getUserMedia({
                video: deviceId ? { deviceId: { exact: deviceId } } : { facingMode: { ideal: "environment" } },
                audio: false
            });
        } catch (error) {
            if (error?.name === "OverconstrainedError") {
                return navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            }
            throw error;
        }
    };

    const start = async (deviceId = "") => {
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
        // The bundled decoder may have to load first (Phase 5D: shown as its own step).
        report("preparing");
        decoder = await createDecoder();
        if (currentAttempt !== attempt) return;
        if (!decoder) {
            running = false;
            report("unsupported");
            return;
        }
        report("requesting");
        startTimeout = window.setTimeout(() => {
            if (currentAttempt === attempt && !stream) stop("timeout");
        }, timeoutMs);
        try {
            const mediaStream = await requestStream(deviceId);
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
        /** Device id of the camera currently in use ("" when unknown or stopped). */
        currentDeviceId: () => stream?.getVideoTracks?.()[0]?.getSettings?.().deviceId ?? "",
        isRunning: () => running,
        dispose() {
            window.removeEventListener("pagehide", onPageHide);
            document.removeEventListener("visibilitychange", onVisibility);
            stop();
        }
    };
}

/**
 * Decodes a QR code from an uploaded image. Returns { raw, token }: raw is the
 * decoded text ("" when no QR code was found) and token the verification code
 * it carries ("" when it is not a Dammaanad code). Each decoder is tried in
 * turn, because BarcodeDetector may exist without reading every image.
 */
export async function decodeImageFile(file) {
    if (!(file instanceof Blob) || typeof createImageBitmap !== "function") return { raw: "", token: "" };
    const bitmap = await createImageBitmap(file);
    try {
        for (const adapter of decoderAdapters) {
            if (!adapter.isSupported()) continue;
            try {
                const decoder = await adapter.create();
                const raw = await decoder.detect(bitmap);
                if (raw) return { raw, token: extractVerificationToken(raw) };
            } catch {
                // Try the next decoder.
            }
        }
        return { raw: "", token: "" };
    } finally {
        bitmap.close?.();
    }
}
