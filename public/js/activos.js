'use strict';

import { apiFetch } from './api.js';
import { requirePageAuth, renderNavbar } from './auth.js';

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getEstadoBadge(estado) {
    switch (estado) {
        case 'operativo':
            return '<span class="badge text-bg-success">Operativo</span>';
        case 'en_mantenimiento':
            return '<span class="badge text-bg-warning">En Mantenimiento</span>';
        case 'fuera_de_servicio':
            return '<span class="badge text-bg-danger">Fuera de Servicio</span>';
        default:
            return `<span class="badge text-bg-secondary">${escapeHtml(estado)}</span>`;
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    const user = await requirePageAuth(['admin_tecnico']);
    if (!user) {
        return;
    }
    renderNavbar(user, 'activos');

    const searchInput = document.getElementById('searchInput');
    const filterTipo = document.getElementById('filterTipo');
    const filterEstado = document.getElementById('filterEstado');
    const btnClearFilters = document.getElementById('btnClearFilters');
    const activosTableBody = document.getElementById('activosTableBody');
    const totalActivosBadge = document.getElementById('totalActivosBadge');
    const btnNuevoActivo = document.getElementById('btnNuevoActivo');
    const pageAlert = document.getElementById('pageAlert');

    const activoModalEl = document.getElementById('activoModal');
    const activoModal = new bootstrap.Modal(activoModalEl);
    const activoModalTitle = document.getElementById('activoModalTitle');
    const activoForm = document.getElementById('activoForm');
    const activoId = document.getElementById('activoId');
    const inputCodigo = document.getElementById('codigo_activo');
    const inputNombre = document.getElementById('nombre');
    const inputTipo = document.getElementById('tipo');
    const inputMarcaModelo = document.getElementById('marca_modelo');
    const inputUbicacion = document.getElementById('ubicacion');
    const inputEstado = document.getElementById('estado');
    const modalAlert = document.getElementById('modalAlert');
    const btnSaveActivo = document.getElementById('btnSaveActivo');

    const qrModal = new bootstrap.Modal(document.getElementById('qrModal'));
    const qrImage = document.getElementById('qrImage');
    const qrCodigoText = document.getElementById('qrCodigoText');
    const qrNombreText = document.getElementById('qrNombreText');
    const qrUbicacionText = document.getElementById('qrUbicacionText');
    const qrPayloadText = document.getElementById('qrPayloadText');
    const qrModeUrl = document.getElementById('qrModeUrl');
    const btnDownloadQr = document.getElementById('btnDownloadQr');
    const btnPrintQr = document.getElementById('btnPrintQr');

    let activosList = [];
    let currentQrActivo = null;
    let searchTimer = null;

    function showPageError(message) {
        pageAlert.textContent = message;
        pageAlert.classList.remove('d-none');
    }

    function hidePageError() {
        pageAlert.classList.add('d-none');
        pageAlert.textContent = '';
    }

    function renderTable() {
        if (activosList.length === 0) {
            activosTableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">No se encontraron activos registrados.</td>
                </tr>
            `;
            return;
        }

        activosTableBody.innerHTML = activosList
            .map((activo) => `
                <tr>
                    <td class="fw-semibold">${escapeHtml(activo.codigo_activo)}</td>
                    <td>${escapeHtml(activo.nombre)}</td>
                    <td class="text-capitalize">${escapeHtml(activo.tipo)}</td>
                    <td>${escapeHtml(activo.marca_modelo)}</td>
                    <td>${escapeHtml(activo.ubicacion)}</td>
                    <td>${getEstadoBadge(activo.estado)}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-outline-primary btn-sm btnVerQr me-1" data-id="${escapeHtml(activo.id)}" title="Ver etiqueta QR">
                            <i class="bi bi-qr-code"></i> QR
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm btnEditar me-1" data-id="${escapeHtml(activo.id)}" title="Editar activo">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-sm btnEliminar" data-id="${escapeHtml(activo.id)}" title="Eliminar activo">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                </tr>
            `)
            .join('');
    }

    async function loadActivos() {
        hidePageError();
        const params = new URLSearchParams();
        if (searchInput.value.trim()) {
            params.append('q', searchInput.value.trim());
        }
        if (filterTipo.value) {
            params.append('tipo', filterTipo.value);
        }
        if (filterEstado.value) {
            params.append('estado', filterEstado.value);
        }

        const qs = params.toString();
        try {
            const res = await apiFetch(`/activos/index.php${qs ? `?${qs}` : ''}`);
            activosList = Array.isArray(res?.data?.activos) ? res.data.activos : [];
            totalActivosBadge.textContent = String(res?.data?.total ?? activosList.length);
            renderTable();
        } catch (error) {
            showPageError(error.message || 'No se pudieron cargar los activos.');
        }
    }

    async function loadQrPreview(activo) {
        if (!activo) {
            return;
        }
        const mode = qrModeUrl.checked ? 'url' : 'codigo';
        const scannerBaseUrl = window.location.href.split('?')[0].replace(/activos\.html$/i, 'scanner.html');
        const params = new URLSearchParams({
            codigo: activo.codigo_activo,
            format: 'json',
            mode,
            base_url: scannerBaseUrl,
        });

        try {
            const res = await apiFetch(`/activos/qr.php?${params.toString()}`);
            const data = res?.data;
            qrImage.src = data?.qr_base64 ?? '';
            qrCodigoText.textContent = data?.codigo_activo ?? activo.codigo_activo;
            qrNombreText.textContent = activo.nombre ?? '';
            qrUbicacionText.textContent = activo.ubicacion ?? '';
            qrPayloadText.textContent = data?.qr_payload ?? '';
            btnDownloadQr.href = data?.qr_base64 ?? '#';
            btnDownloadQr.download = `QR_${activo.codigo_activo}.png`;
        } catch (error) {
            showPageError(error.message || 'No se pudo generar el codigo QR.');
        }
    }

    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadActivos, 250);
    });
    filterTipo.addEventListener('change', loadActivos);
    filterEstado.addEventListener('change', loadActivos);

    btnClearFilters.addEventListener('click', () => {
        searchInput.value = '';
        filterTipo.value = '';
        filterEstado.value = '';
        loadActivos();
    });

    btnNuevoActivo.addEventListener('click', () => {
        activoModalTitle.textContent = 'Nuevo Activo';
        activoForm.reset();
        activoId.value = '';
        modalAlert.classList.add('d-none');
        activoModal.show();
    });

    activoForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        modalAlert.classList.add('d-none');
        btnSaveActivo.disabled = true;

        const payload = {
            codigo_activo: inputCodigo.value.trim().toUpperCase(),
            nombre: inputNombre.value.trim(),
            tipo: inputTipo.value,
            marca_modelo: inputMarcaModelo.value.trim(),
            ubicacion: inputUbicacion.value.trim(),
            estado: inputEstado.value,
        };

        const isEdit = Boolean(activoId.value);
        const endpoint = isEdit
            ? `/activos/index.php?id=${encodeURIComponent(activoId.value)}`
            : '/activos/index.php';

        try {
            await apiFetch(endpoint, {
                method: isEdit ? 'PUT' : 'POST',
                body: JSON.stringify(payload),
            });
            activoModal.hide();
            await loadActivos();
        } catch (error) {
            modalAlert.textContent = error.payload?.message || error.message || 'Error al guardar el activo.';
            modalAlert.classList.remove('d-none');
        } finally {
            btnSaveActivo.disabled = false;
        }
    });

    activosTableBody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button');
        if (!btn) {
            return;
        }

        const id = btn.getAttribute('data-id');
        const activo = activosList.find((item) => item.id === id);
        if (!activo) {
            return;
        }

        if (btn.classList.contains('btnEditar')) {
            activoModalTitle.textContent = `Editar ${activo.codigo_activo}`;
            activoId.value = activo.id;
            inputCodigo.value = activo.codigo_activo ?? '';
            inputNombre.value = activo.nombre ?? '';
            inputTipo.value = activo.tipo ?? 'otro';
            inputMarcaModelo.value = activo.marca_modelo ?? '';
            inputUbicacion.value = activo.ubicacion ?? '';
            inputEstado.value = activo.estado ?? 'operativo';
            modalAlert.classList.add('d-none');
            activoModal.show();
        } else if (btn.classList.contains('btnEliminar')) {
            if (!window.confirm(`¿Eliminar el activo ${activo.codigo_activo}?`)) {
                return;
            }
            try {
                await apiFetch(`/activos/index.php?id=${encodeURIComponent(id)}`, { method: 'DELETE' });
                await loadActivos();
            } catch (error) {
                showPageError(error.message || 'No se pudo eliminar el activo.');
            }
        } else if (btn.classList.contains('btnVerQr')) {
            currentQrActivo = activo;
            await loadQrPreview(activo);
            qrModal.show();
        }
    });

    qrModeUrl.addEventListener('change', () => {
        if (currentQrActivo) {
            loadQrPreview(currentQrActivo);
        }
    });

    btnPrintQr.addEventListener('click', () => {
        window.print();
    });

    await loadActivos();
});
