'use strict';

const API_BASE = '/api';

/**
 * Ejecuta una solicitud JSON contra la API.
 *
 * @param {string} endpoint Ruta relativa a /api, por ejemplo "/auth/me.php".
 * @param {RequestInit} options Opciones compatibles con Fetch API.
 * @returns {Promise<unknown>} Payload JSON devuelto por la API.
 * @throws {Error & {status: number, payload: unknown}} Cuando la respuesta no es exitosa.
 */
export async function apiFetch(endpoint, options = {}) {
    const headers = new Headers(options.headers ?? {});
    const hasBody = options.body !== undefined && options.body !== null;

    if (hasBody && !headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(`${API_BASE}${endpoint}`, {
        ...options,
        headers,
        credentials: 'include',
    });

    let payload;

    try {
        payload = await response.json();
    } catch {
        payload = null;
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