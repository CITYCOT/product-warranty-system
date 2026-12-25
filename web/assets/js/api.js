const apiBaseUrl = String(window.DAMMAANAD_CONFIG?.apiBaseUrl ?? "").replace(/\/+$/, "");
let csrfToken = null;

export class ApiError extends Error {
    constructor(status, code, message, details = []) {
        super(message);
        this.name = "ApiError";
        this.status = status;
        this.code = code;
        this.details = Array.isArray(details) ? details : [];
    }
}

export function setCsrfToken(token) {
    csrfToken = typeof token === "string" && token !== "" ? token : null;
}

export function getCsrfToken() {
    return csrfToken;
}

/*
 * Requests in flight, published as <html data-pending-requests="n"> (Phase 5B)
 * so automated browser tests can wait until a screen has really finished
 * loading instead of guessing with timers. Holds a number only, never data.
 */
let pendingRequests = 0;
function publishPending(change) {
    pendingRequests = Math.max(0, pendingRequests + change);
    document.documentElement.dataset.pendingRequests = String(pendingRequests);
}

export async function apiRequest(path, options = {}) {
    publishPending(1);
    try {
        return await sendRequest(path, options);
    } finally {
        publishPending(-1);
    }
}

async function sendRequest(path, options) {
    if (!apiBaseUrl) {
        throw new ApiError(0, "API_CONFIGURATION", "The API base URL is not configured.");
    }
    if (typeof path !== "string" || !path.startsWith("/") || path.includes("..")) {
        throw new ApiError(0, "INVALID_PATH", "The API request path is invalid.");
    }

    const method = String(options.method ?? "GET").toUpperCase();
    const headers = new Headers({ Accept: "application/json" });
    const requestOptions = {
        method,
        credentials: "include",
        cache: "no-store",
        headers
    };

    if (options.body instanceof FormData) {
        // Phase 6B image uploads: the browser sets the multipart boundary itself.
        requestOptions.body = options.body;
    } else if (options.body !== undefined) {
        headers.set("Content-Type", "application/json");
        requestOptions.body = JSON.stringify(options.body);
    }

    if (["POST", "PUT", "PATCH", "DELETE"].includes(method) && options.csrf !== false) {
        if (!csrfToken) {
            throw new ApiError(403, "CSRF_TOKEN_REQUIRED", "A valid CSRF token is required. Sign in again.");
        }
        headers.set("X-CSRF-Token", csrfToken);
    }

    if (options.signal) {
        requestOptions.signal = options.signal;
    }

    let response;
    try {
        response = await fetch(`${apiBaseUrl}${path}`, requestOptions);
    } catch (error) {
        if (error instanceof DOMException && error.name === "AbortError") {
            throw error;
        }
        throw new ApiError(0, "NETWORK_ERROR", "Could not connect to the API.");
    }

    if (response.status === 204) {
        return null;
    }

    let payload = null;
    try {
        const responseText = await response.text();
        payload = responseText === "" ? null : JSON.parse(responseText);
    } catch {
        payload = null;
    }

    if (!response.ok) {
        const apiError = payload && typeof payload === "object" && payload.error
            ? payload.error
            : {};
        const error = new ApiError(
            response.status,
            typeof apiError.code === "string" ? apiError.code : "HTTP_ERROR",
            typeof apiError.message === "string" ? apiError.message : "",
            apiError.details
        );
        if (response.status === 401 && options.authRequired !== false) {
            window.dispatchEvent(new CustomEvent("dammaanad:session-expired"));
        }
        if (response.status === 403 && error.code === "PASSWORD_CHANGE_REQUIRED") {
            // The API refuses everything except the password change until it is done.
            window.dispatchEvent(new CustomEvent("dammaanad:password-change-required"));
        }
        throw error;
    }

    if (!payload || typeof payload !== "object" || !Object.hasOwn(payload, "data")) {
        throw new ApiError(response.status, "INVALID_RESPONSE", "The API returned an unexpected response.");
    }
    return payload;
}

/**
 * Downloads a file from the API (Phase 5D: CSV exports). Errors are reported
 * like apiRequest (ApiError with the server's code). The body is read as a
 * stream so progress can be shown: onProgress({ bytes, rows }) where rows is
 * the server's X-Export-Row-Count. Returns { blob, filename, rows }.
 * `incompleteMarker` is text the server writes at the end of a file it could
 * not finish; a file ending with it is refused with EXPORT_INCOMPLETE.
 */
export async function apiDownload(path, { signal, onProgress, incompleteMarker = "" } = {}) {
    if (!apiBaseUrl || typeof path !== "string" || !path.startsWith("/") || path.includes("..")) {
        throw new ApiError(0, "INVALID_PATH", "The API request path is invalid.");
    }
    publishPending(1);
    try {
        let response;
        try {
            response = await fetch(`${apiBaseUrl}${path}`, { credentials: "include", cache: "no-store", headers: { Accept: "text/csv, application/json" }, signal });
        } catch (error) {
            if (error instanceof DOMException && error.name === "AbortError") throw error;
            throw new ApiError(0, "NETWORK_ERROR", "Could not connect to the API.");
        }
        if (!response.ok) {
            let payload = null;
            try { payload = await response.json(); } catch { payload = null; }
            const apiError = payload?.error ?? {};
            if (response.status === 401) window.dispatchEvent(new CustomEvent("dammaanad:session-expired"));
            throw new ApiError(response.status, typeof apiError.code === "string" ? apiError.code : "HTTP_ERROR", "", apiError.details);
        }
        const rows = Number(response.headers.get("X-Export-Row-Count") ?? NaN);
        const disposition = response.headers.get("Content-Disposition") ?? "";
        const filename = /filename="([^"]+)"/.exec(disposition)?.[1] ?? "dammaanad-export.csv";
        const parts = [];
        let bytes = 0;
        try {
            const reader = response.body.getReader();
            for (;;) {
                const { done, value } = await reader.read();
                if (done) break;
                parts.push(value);
                bytes += value.byteLength;
                onProgress?.({ bytes, rows });
            }
        } catch (error) {
            if (error instanceof DOMException && error.name === "AbortError") throw error;
            // The connection dropped part-way: never offer a partial file.
            throw new ApiError(0, "EXPORT_INCOMPLETE", "The download stopped before the end.");
        }
        const blob = new Blob(parts, { type: response.headers.get("Content-Type") ?? "application/octet-stream" });
        if (incompleteMarker) {
            // The marker starts the server's last line, which carries a short
            // explanation after it: read enough of the end to include it whole.
            const tail = await blob.slice(Math.max(0, blob.size - 256)).text();
            if (tail.includes(incompleteMarker)) {
                throw new ApiError(0, "EXPORT_INCOMPLETE", "The server could not finish the file.");
            }
        }
        return { blob, filename, rows: Number.isFinite(rows) ? rows : null };
    } finally {
        publishPending(-1);
    }
}

function translated(translate, key) {
    const value = translate(key);
    return typeof value === "string" && value !== key ? value : "";
}

/** Translated message for one 422 field detail, or "" when none is known. */
export function validationMessage(detail, translate) {
    if (!detail || typeof detail !== "object") return "";
    const code = typeof detail.code === "string" ? detail.code : "";
    const field = typeof detail.field === "string" ? detail.field : "";
    return translated(translate, `validation.code.${code}`)
        || translated(translate, `validation.field.${field}`);
}

/**
 * Converts an API or network failure into a short, translated message for
 * people. Raw server text is never shown; unknown cases fall back to a
 * general message for the HTTP status.
 */
export function errorMessage(error, translate) {
    if (!(error instanceof ApiError)) {
        return translate("common.statusOther");
    }

    if (error.status === 0) {
        if (error.code === "NETWORK_ERROR") return translate("common.networkError");
        return translated(translate, `error.${error.code}`) || translate("common.statusOther");
    }

    const byCode = translated(translate, `error.${error.code}`);
    if (byCode) return byCode;

    if (error.status === 401) return translate("common.status401");
    if (error.status === 403) return translate("common.status403");
    if (error.status === 404) return translate("common.status404");
    if (error.status === 409) return translate("common.status409");
    if (error.status === 422) {
        const messages = [...new Set(error.details.map((detail) => validationMessage(detail, translate)).filter(Boolean))];
        return messages.length > 0 ? messages.join(" ") : translate("common.status422");
    }
    if (error.status >= 500) return translate("common.status500");
    return translate("common.statusOther");
}
