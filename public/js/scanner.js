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

function extractCodigo(raw) {
    const trimmed = String(raw ?? '').trim();
    if (!trimmed) {
        return '';
    }

    if (trimmed.includes('codigo=')) {
        try {
            const parsed = trimmed.startsWith('http://') || trimmed.startsWith('https://')
                ? new URL(trimmed)
                : new URL(trimmed, window.location.origin);
            const fromQuery = parsed.searchParams.get('codigo');
            if (fromQuery) {
                return fromQuery.trim().toUpperCase();
            }
        } catch {
            const match = trimmed.match(/codigo=([^&]+)/i);
            if (match && match[1]) {
                return decodeURIComponent(match[1]).trim().toUpperCase();
            }
        }
    }

    return trimmed.toUpperCase();
}

function setAssetEstadoBadge(el, estado) {
    el.className = 'badge';
    switch (estado) {
        case 'operativo':
            el.classList.add('text-bg-success');
            el.textContent = 'Operativo';
            break;
        case 'en_mantenimiento':
            el.classList.add('text-bg-warning');
            el.textContent = 'En Mantenimiento';
            break;
        case 'fuera_de_servicio':
            el.classList.add('text-bg-danger');
            el.textContent = 'Fuera de Servicio';
            break;
        default:
            el.classList.add('text-bg-secondary');
            el.textContent = estado || '--';
    }
}

function getTicketEstadoClass(estado) {
    switch (estado) {
        case 'Abierto':
            return 'text-bg-secondary';
        case 'En Proceso':
            return 'text-bg-primary';
        case 'Resuelto':
            return 'text-bg-success';
        case 'Cerrado':
            return 'text-bg-dark';
        default:
            return 'text-bg-secondary';
    }
}

function getPrioridadClass(prioridad) {
    switch (prioridad) {
        case 'Critica':
            return 'text-bg-danger';
        case 'Alta':
            return 'text-bg-warning';
        case 'Media':
            return 'text-bg-info';
        case 'Baja':
            return 'text-bg-success';
        default:
            return 'text-bg-secondary';
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    const user = await requirePageAuth(['admin_tecnico', 'usuario_final']);
    if (!user) {
        return;
    }
    renderNavbar(user, 'scanner');

    const qrInput = document.getElementById('qrInput');
    const hidForm = document.getElementById('hidForm');
    const btnStartCamera = document.getElementById('btnStartCamera');
    const btnStopCamera = document.getElementById('btnStopCamera');
    const qrReader = document.getElementById('qrReader');
    const cameraStatus = document.getElementById('cameraStatus');
    const scannerAlert = document.getElementById('scannerAlert');
    const assetResultSection = document.getElementById('assetResultSection');
    const quickActionContainer = document.getElementById('quickActionContainer');
    const historialTicketsList = document.getElementById('historialTicketsList');
    const quickTicketForm = document.getElementById('quickTicketForm');
    const ticketAlert = document.getElementById('ticketAlert');
    const ticketCodigoActivo = document.getElementById('ticketCodigoActivo');
    const ticketTitulo = document.getElementById('ticketTitulo');
    const ticketPrioridad = document.getElementById('ticketPrioridad');
    const ticketDescripcion = document.getElementById('ticketDescripcion');
    const btnCrearTicket = document.getElementById('btnCrearTicket');

    let qrCodeScanner = null;
    let currentActivo = null;

    function showScannerError(message) {
        scannerAlert.textContent = message;
        scannerAlert.classList.remove('d-none');
    }

    function hideScannerError() {
        scannerAlert.classList.add('d-none');
        scannerAlert.textContent = '';
    }

    function showTicketAlert(message, isError = false) {
        ticketAlert.className = `alert py-2 small ${isError ? 'alert-danger' : 'alert-success'}`;
        ticketAlert.textContent = message;
    }

    async function stopCamera() {
        if (qrCodeScanner) {
            try {
                await qrCodeScanner.stop();
                await qrCodeScanner.clear();
            } catch {
                // Ignorar si ya estaba detenido
            }
            qrCodeScanner = null;
        }
        qrReader.classList.add('d-none');
        btnStartCamera.classList.remove('d-none');
        btnStopCamera.classList.add('d-none');
    }

    function renderAsset(activo, historial = []) {
        currentActivo = activo;
        assetResultSection.classList.remove('d-none');

        document.getElementById('assetCode').textContent = activo.codigo_activo ?? '--';
        setAssetEstadoBadge(document.getElementById('assetEstadoBadge'), activo.estado);
        document.getElementById('assetNombre').textContent = activo.nombre ?? '--';
        document.getElementById('assetTipo').textContent = activo.tipo ?? '--';
        document.getElementById('assetMarcaModelo').textContent = activo.marca_modelo ?? '--';
        document.getElementById('assetUbicacion').textContent = activo.ubicacion ?? '--';
        ticketCodigoActivo.value = activo.codigo_activo ?? '';

        const openTicket = historial.find((t) => t.estado === 'Abierto');
        if (user.rol === 'admin_tecnico' && openTicket && openTicket.id) {
            quickActionContainer.classList.remove('d-none');
            quickActionContainer.innerHTML = `
                <div class="alert alert-warning border-0 shadow-sm mb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small">
                        <strong>Ticket abierto:</strong> ${escapeHtml(openTicket.codigo_ticket || openTicket.titulo)}
                    </div>
                    <button type="button" id="btnPasarAProceso" class="btn btn-sm btn-primary fw-semibold">
                        <i class="bi bi-play-circle me-1"></i>Pasar a En Proceso
                    </button>
                </div>
            `;

            document.getElementById('btnPasarAProceso').addEventListener('click', async () => {
                hideScannerError();
                try {
                    await apiFetch(`/tickets/index.php?id=${encodeURIComponent(openTicket.id)}`, {
                        method: 'PATCH',
                        body: JSON.stringify({ id: openTicket.id, estado: 'En Proceso' }),
                    });
                    await lookupActivo(currentActivo.codigo_activo);
                } catch (error) {
                    showScannerError(error.payload?.message || error.message || 'No se pudo actualizar el ticket.');
                }
            });
        } else {
            quickActionContainer.classList.add('d-none');
            quickActionContainer.innerHTML = '';
        }

        if (!Array.isArray(historial) || historial.length === 0) {
            historialTicketsList.innerHTML = '<p class="text-muted small mb-0">Este activo no registra incidencias previas.</p>';
            return;
        }

        historialTicketsList.innerHTML = historial
            .map((ticket) => {
                const fecha = ticket.fecha_creacion ? new Date(ticket.fecha_creacion).toLocaleDateString('es-EC') : '';
                return `
                    <div class="border rounded p-2 mb-2 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-semibold small">${escapeHtml(ticket.codigo_ticket || 'Ticket')}</span>
                            <div class="d-flex gap-1">
                                <span class="badge ${getPrioridadClass(ticket.prioridad)}">${escapeHtml(ticket.prioridad)}</span>
                                <span class="badge ${getTicketEstadoClass(ticket.estado)}">${escapeHtml(ticket.estado)}</span>
                            </div>
                        </div>
                        <div class="small text-dark">${escapeHtml(ticket.titulo)}</div>
                        ${fecha ? `<div class="text-muted" style="font-size: 0.75rem;">${escapeHtml(fecha)}</div>` : ''}
                    </div>
                `;
            })
            .join('');
    }

    async function lookupActivo(rawCode) {
        const codigo = extractCodigo(rawCode);
        if (!codigo) {
            showScannerError('Ingresa o escanea un código de activo válido.');
            return;
        }

        hideScannerError();
        ticketAlert.classList.add('d-none');
        qrInput.value = codigo;

        try {
            const res = await apiFetch(`/activos/index.php?codigo=${encodeURIComponent(codigo)}`);
            const activo = res?.data?.activo;
            const historial = res?.data?.historial_tickets ?? [];
            if (!activo) {
                throw new Error('Activo no encontrado.');
            }
            renderAsset(activo, historial);
        } catch (error) {
            assetResultSection.classList.add('d-none');
            currentActivo = null;
            showScannerError(error.payload?.message || error.message || 'No se encontró el activo.');
        } finally {
            qrInput.focus();
            qrInput.select();
        }
    }

    hidForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        await lookupActivo(qrInput.value);
    });

    btnStartCamera.addEventListener('click', async () => {
        hideScannerError();
        if (typeof window.Html5Qrcode !== 'function') {
            showScannerError('No se pudo cargar la librería de cámara html5-qrcode.');
            return;
        }

        try {
            qrReader.classList.remove('d-none');
            btnStartCamera.classList.add('d-none');
            btnStopCamera.classList.remove('d-none');
            cameraStatus.textContent = 'Apunta la cámara al código QR del equipo...';

            qrCodeScanner = new window.Html5Qrcode('qrReader');
            await qrCodeScanner.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: { width: 240, height: 240 } },
                async (decodedText) => {
                    await stopCamera();
                    cameraStatus.textContent = `Código detectado: ${extractCodigo(decodedText)}`;
                    await lookupActivo(decodedText);
                },
                () => {
                    // Ignorar lecturas sin QR en cuadro
                }
            );
        } catch (error) {
            await stopCamera();
            cameraStatus.textContent = 'No se pudo acceder a la cámara (en móvil LAN requiere HTTPS o localhost).';
            showScannerError(`Error de cámara: ${error.message || error}`);
        }
    });

    btnStopCamera.addEventListener('click', async () => {
        await stopCamera();
        cameraStatus.textContent = 'Cámara detenida.';
    });

    quickTicketForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideScannerError();
        ticketAlert.classList.add('d-none');

        const payload = {
            codigo_activo: ticketCodigoActivo.value.trim(),
            titulo: ticketTitulo.value.trim(),
            descripcion: ticketDescripcion.value.trim(),
            prioridad: ticketPrioridad.value,
        };

        if (!payload.codigo_activo || !payload.titulo || !payload.descripcion) {
            showTicketAlert('Completa título y descripción de la incidencia.', true);
            return;
        }

        btnCrearTicket.disabled = true;
        try {
            await apiFetch('/tickets/index.php', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
            ticketTitulo.value = '';
            ticketDescripcion.value = '';
            await lookupActivo(payload.codigo_activo);
            showTicketAlert('Ticket creado correctamente.');
        } catch (error) {
            showTicketAlert(error.payload?.message || error.message || 'No se pudo crear el ticket.', true);
        } finally {
            btnCrearTicket.disabled = false;
        }
    });

    qrInput.focus();
    const initialCodigo = new URLSearchParams(window.location.search).get('codigo');
    if (initialCodigo) {
        await lookupActivo(initialCodigo);
    }
});
