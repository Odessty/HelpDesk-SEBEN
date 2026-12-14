'use strict';

import { apiFetch, setAuthToken, clearAuthToken } from './api.js';

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

export function getDefaultRouteForRole(rol) {
    return rol === 'admin_tecnico' ? 'dashboard.html' : 'tickets.html';
}

export async function getCurrentUser() {
    try {
        const res = await apiFetch('/auth/me.php', { skipAuthRedirect: true });
        return res?.data?.user ?? null;
    } catch {
        return null;
    }
}

export async function requirePageAuth(allowedRoles = []) {
    const res = await apiFetch('/auth/me.php');
    const user = res?.data?.user;

    if (!user) {
        window.location.href = 'index.html';
        return null;
    }

    if (allowedRoles.length > 0 && !allowedRoles.includes(user.rol)) {
        window.location.href = getDefaultRouteForRole(user.rol);
        return null;
    }

    return user;
}

export async function logout() {
    try {
        await apiFetch('/auth/logout.php', { method: 'POST', skipAuthRedirect: true });
    } finally {
        clearAuthToken();
        window.location.href = 'index.html';
    }
}

export function renderNavbar(user, activePage = '') {
    const navbarContainer = document.getElementById('navbarContainer');
    if (!navbarContainer || !user) {
        return;
    }

    const navByRole = {
        admin_tecnico: [
            { key: 'dashboard', label: 'Dashboard', href: 'dashboard.html', icon: 'bi-speedometer2' },
            { key: 'activos', label: 'Activos TI', href: 'activos.html', icon: 'bi-pc-display' },
            { key: 'tickets', label: 'Tickets', href: 'tickets.html', icon: 'bi-ticket-detailed' },
            { key: 'scanner', label: 'Scanner QR', href: 'scanner.html', icon: 'bi-qr-code-scan' },
        ],
        usuario_final: [
            { key: 'tickets', label: 'Mis Tickets', href: 'tickets.html', icon: 'bi-ticket-detailed' },
            { key: 'scanner', label: 'Scanner QR', href: 'scanner.html', icon: 'bi-qr-code-scan' },
        ],
    };

    const items = navByRole[user.rol] ?? navByRole.usuario_final;
    const roleLabel = user.rol === 'admin_tecnico' ? 'Admin / Técnico' : 'Usuario Final';

    navbarContainer.innerHTML = `
        <nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
            <div class="container-fluid">
                <a class="navbar-brand fw-semibold" href="${getDefaultRouteForRole(user.rol)}">
                    <i class="bi bi-headset me-2 text-info"></i>HelpDesk ESPEU
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarHelpdesk" aria-controls="navbarHelpdesk" aria-expanded="false" aria-label="Mostrar navegacion">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarHelpdesk">
                    <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                        ${items
                            .map((item) => {
                                const isActive = activePage === item.key || activePage === item.href;
                                return `
                                    <li class="nav-item">
                                        <a class="nav-link ${isActive ? 'active fw-semibold' : ''}" href="${item.href}">
                                            <i class="bi ${item.icon} me-1"></i>${item.label}
                                        </a>
                                    </li>
                                `;
                            })
                            .join('')}
                    </ul>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge text-bg-secondary py-2 px-3">
                            <i class="bi bi-person-circle me-1"></i>${escapeHtml(user.nombre)} · ${escapeHtml(roleLabel)}
                        </span>
                        <button type="button" id="btnLogout" class="btn btn-outline-light btn-sm">
                            <i class="bi bi-box-arrow-right me-1"></i>Cerrar sesión
                        </button>
                    </div>
                </div>
            </div>
        </nav>
    `;

    const btnLogout = document.getElementById('btnLogout');
    if (btnLogout) {
        btnLogout.addEventListener('click', logout);
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    const loginForm = document.getElementById('loginForm');
    if (!loginForm) {
        return;
    }

    const activeUser = await getCurrentUser();
    if (activeUser) {
        window.location.href = getDefaultRouteForRole(activeUser.rol);
        return;
    }

    const togglePasswordBtn = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    if (togglePasswordBtn && passwordInput) {
        togglePasswordBtn.addEventListener('click', () => {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            const icon = togglePasswordBtn.querySelector('i');
            if (icon) {
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    }

    loginForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const email = document.getElementById('email')?.value.trim() ?? '';
        const password = passwordInput?.value ?? '';
        const btnLogin = document.getElementById('btnLogin');
        const loginSpinner = document.getElementById('loginSpinner');
        const loginAlert = document.getElementById('loginAlert');

        if (loginAlert) {
            loginAlert.classList.add('d-none');
            loginAlert.textContent = '';
        }

        if (btnLogin) {
            btnLogin.disabled = true;
        }
        if (loginSpinner) {
            loginSpinner.classList.remove('d-none');
        }

        try {
            const res = await apiFetch('/auth/login.php', {
                method: 'POST',
                skipAuthRedirect: true,
                body: JSON.stringify({ email, password }),
            });

            if (res?.data?.token) {
                setAuthToken(res.data.token);
            }

            window.location.href = getDefaultRouteForRole(res?.data?.user?.rol);
        } catch (error) {
            if (loginAlert) {
                loginAlert.textContent = error.payload?.message || error.message || 'Error al iniciar sesión.';
                loginAlert.classList.remove('d-none');
            }
        } finally {
            if (btnLogin) {
                btnLogin.disabled = false;
            }
            if (loginSpinner) {
                loginSpinner.classList.add('d-none');
            }
        }
    });
});
