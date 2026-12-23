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

export async function apiRequest(path, options = {}) {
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

    if (options.body !== undefined) {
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
        throw error;
    }

    if (!payload || typeof payload !== "object" || !Object.hasOwn(payload, "data")) {
        throw new ApiError(response.status, "INVALID_RESPONSE", "The API returned an unexpected response.");
    }
    return payload;
}

export function errorMessage(error, translate) {
    if (!(error instanceof ApiError)) {
        return translate("common.statusOther");
    }

    if (error.status === 0) {
        return error.code === "NETWORK_ERROR"
            ? translate("common.networkError")
            : translate("common.statusOther");
    }
    if (error.status === 401) return translate("common.status401");
    if (error.status === 403) return translate("common.status403");
    if (error.status === 404) return translate("common.status404");
    if (error.status === 409) return error.message || translate("common.status409");
    if (error.status === 422) {
        const fieldMessages = error.details
            .map((detail) => detail && typeof detail.message === "string" ? detail.message : "")
            .filter(Boolean);
        return fieldMessages.length > 0
            ? fieldMessages.join(" ")
            : error.message || translate("common.status422");
    }
    if (error.status >= 500) return translate("common.status500");
    return error.message || translate("common.statusOther");
}
