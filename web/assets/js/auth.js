import { apiRequest, setCsrfToken } from "./api.js";

const allowedRoles = new Set(["administrator", "manager", "staff", "customer"]);
let currentUser = null;

function normalizeUser(value) {
    if (!value || typeof value !== "object" ||
        !Number.isInteger(Number(value.id)) ||
        typeof value.fullName !== "string" ||
        typeof value.email !== "string" ||
        (value.role !== null && typeof value.role !== "string")) {
        throw new Error("The API returned an invalid user profile.");
    }
    return {
        id: Number(value.id),
        fullName: value.fullName,
        email: value.email,
        role: allowedRoles.has(value.role) ? value.role : null,
        customerId: Number.isInteger(value.customerId) ? value.customerId : null,
        passwordChangeRequired: value.passwordChangeRequired === true,
        csrfToken: typeof value.csrfToken === "string" ? value.csrfToken : null
    };
}

export async function restoreSession() {
    const response = await apiRequest("/me");
    currentUser = normalizeUser(response.data);
    setCsrfToken(currentUser.csrfToken);
    return currentUser;
}

export async function signIn(email, password) {
    const response = await apiRequest("/auth/session", {
        method: "POST",
        body: { email, password },
        csrf: false,
        authRequired: false
    });
    if (!response.data || typeof response.data !== "object" || !response.data.user) {
        throw new Error("The API returned an invalid sign-in response.");
    }
    const loginUser = response.data.user;
    currentUser = normalizeUser({
        id: loginUser.id,
        // fullName since Phase 2; full_name kept by the API for older clients.
        fullName: loginUser.fullName ?? loginUser.full_name,
        email: loginUser.email,
        role: loginUser.role,
        customerId: loginUser.customerId,
        passwordChangeRequired: loginUser.passwordChangeRequired,
        csrfToken: response.data.csrfToken
    });
    setCsrfToken(currentUser.csrfToken);
    return currentUser;
}

export async function signOut() {
    await apiRequest("/auth/session", { method: "DELETE", body: {} });
    currentUser = null;
    setCsrfToken(null);
}

export function clearAuthenticatedUser() {
    currentUser = null;
    setCsrfToken(null);
}

export function getCurrentUser() {
    return currentUser;
}
