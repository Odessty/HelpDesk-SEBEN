'use strict';

const API_BASE = window.location.pathname.includes('/public/') ? '../api' : '/api';
const TOKEN_KEY = 'helpdesk_token';

export function setAuthToken(token) {
    if (typeof token === 'string' && token.trim() !== '') {
        localStorage.setItem(TOKEN_KEY, token.trim());
    }
}

export function getAuthToken() {
    return localStorage.getItem(TOKEN_KEY);
}

export function clearAuthToken() {
    localStorage.removeItem(TOKEN_KEY);
}

/**
 * Ejecuta una solicitud JSON contra la API.
 *
 * @param {string} endpoint Ruta relativa a /api, por ejemplo "/auth/me.php".
 * @param {RequestInit & { skipAuthRedirect?: boolean }} options Opciones compatibles con Fetch API.
 * @returns {Promise<any>} Payload JSON devuelto por la API.
 */
export async function apiFetch(endpoint, options = {}) {
    const { skipAuthRedirect = false, ...fetchInit } = options;
    const headers = new Headers(fetchInit.headers ?? {});
    const hasBody = fetchInit.body !== undefined && fetchInit.body !== null;

    if (hasBody && !(fetchInit.body instanceof FormData) && !headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    const token = getAuthToken();
    if (token && !headers.has('Authorization')) {
        headers.set('Authorization', `Bearer ${token}`);
    }

    const normalizedEndpoint = endpoint.startsWith('/') ? endpoint : `/${endpoint}`;
    const response = await fetch(`${API_BASE}${normalizedEndpoint}`, {
        ...fetchInit,
        headers,
        credentials: 'include',
    });

    let payload = null;
    try {
        const contentType = response.headers.get('Content-Type') ?? '';
        if (contentType.includes('application/json')) {
            payload = await response.json();
        }
    } catch {
        payload = null;
    }

    if (response.status === 401) {
        clearAuthToken();
        const path = window.location.pathname;
        const onLoginPage = path.endsWith('/index.html') || path.endsWith('/public/') || path === '/';
        if (!skipAuthRedirect && !onLoginPage) {
            window.location.href = 'index.html';
        }
    }

    if (!response.ok) {
        const error = new Error(
            payload && typeof payload.message === 'string'
                ? payload.message
                : `Error HTTP ${response.status}`,
        );
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}
