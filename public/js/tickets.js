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

function formatDate(value) {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString('es-EC');
}

function stateBadge(state) {
    const classes = {
        'Abierto': 'text-bg-primary',
        'En Proceso': 'text-bg-warning',
        'Resuelto': 'text-bg-success',
        'Cerrado': 'text-bg-secondary',
    };
    return `<span class="badge ${classes[state] ?? 'text-bg-light'}">${escapeHtml(state)}</span>`;
}

function priorityLabel(priority, hours) {
    return `${escapeHtml(priority)} · ${escapeHtml(hours)} h`;
}

document.addEventListener('DOMContentLoaded', async () => {
    const user = await requirePageAuth();
    if (!user) return;
    renderNavbar(user, 'tickets');

    const body = document.getElementById('ticketsTableBody');
    const alertBox = document.getElementById('pageAlert');
    const ticketModalElement = document.getElementById('ticketModal');
    const modal = new bootstrap.Modal(ticketModalElement);
    let modalIsShown = false;
    ticketModalElement.addEventListener('shown.bs.modal', () => {
        modalIsShown = true;
    });
    ticketModalElement.addEventListener('hidden.bs.modal', () => {
        modalIsShown = false;
    });
    const form = document.getElementById('ticketForm');
    const formAlert = document.getElementById('formAlert');
    const createFields = document.getElementById('createFields');
    const adminTicketField = document.getElementById('adminTicketField');
    const ticketDetails = document.getElementById('ticketDetails');
    const saveButton = document.getElementById('btnSaveTicket');
    const ticketIdInput = document.getElementById('ticketId');
    const tickets = [];
    let activeTicket = null;

    function showPageError(message) {
        alertBox.textContent = message;
        alertBox.classList.remove('d-none');
    }

    function hideTicketModal() {
        if (modalIsShown) {
            modal.hide();
            return;
        }

        ticketModalElement.addEventListener('shown.bs.modal', () => modal.hide(), { once: true });
    }

    function renderTickets() {
        const search = document.getElementById('searchTickets').value.trim().toLocaleLowerCase();
        const state = document.getElementById('filterState').value;
        const filtered = tickets.filter((ticket) => {
            const text = [ticket.codigo_ticket, ticket.codigo_activo, ticket.titulo, ticket.reportado_por]
                .join(' ').toLocaleLowerCase();
            return (!search || text.includes(search)) && (!state || ticket.estado === state);
        });

        if (filtered.length === 0) {
            body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No hay tickets que coincidan con los filtros.</td></tr>';
            return;
        }

        body.innerHTML = filtered.map((ticket) => `
            <tr>
                <td><span class="fw-semibold">${escapeHtml(ticket.codigo_ticket)}</span><div class="small text-muted">${escapeHtml(ticket.codigo_activo)}</div></td>
                <td><div class="fw-medium">${escapeHtml(ticket.titulo)}</div><div class="small text-muted ticket-description" title="${escapeHtml(ticket.descripcion)}">${escapeHtml(ticket.descripcion)}</div></td>
                <td>${priorityLabel(ticket.prioridad, ticket.sla_horas)}</td>
                <td>${stateBadge(ticket.estado)}</td>
                <td class="text-nowrap small">${escapeHtml(formatDate(ticket.fecha_creacion))}</td>
                <td class="text-nowrap small">${escapeHtml(formatDate(ticket.fecha_limite_sla))}</td>
                <td class="text-end text-nowrap">
                    ${user.rol === 'admin_tecnico' && !['Resuelto', 'Cerrado'].includes(ticket.estado)
                        ? `<button class="btn btn-outline-success btn-sm me-1" data-action="resolve" data-id="${escapeHtml(ticket.id)}" title="Marcar resuelto"><i class="bi bi-check2-circle"></i></button>` : ''}
                    ${user.rol === 'admin_tecnico' ? `<button class="btn btn-outline-secondary btn-sm me-1" data-action="edit" data-id="${escapeHtml(ticket.id)}" title="Editar ticket"><i class="bi bi-pencil"></i></button>` : ''}
                    <button class="btn btn-outline-primary btn-sm" data-action="details" data-id="${escapeHtml(ticket.id)}" title="Ver detalles y comentarios"><i class="bi bi-chat-square-text"></i></button>
                    ${user.rol === 'admin_tecnico' ? `<button class="btn btn-outline-danger btn-sm ms-1" data-action="delete" data-id="${escapeHtml(ticket.id)}" title="Eliminar ticket"><i class="bi bi-trash"></i></button>` : ''}
                </td>
            </tr>
        `).join('');
    }

    async function loadTickets() {
        alertBox.classList.add('d-none');
        body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Cargando tickets...</td></tr>';
        try {
            const response = await apiFetch('/tickets/index.php');
            tickets.splice(0, tickets.length, ...(Array.isArray(response?.data?.tickets) ? response.data.tickets : []));
            renderTickets();
        } catch (error) {
            body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No se pudieron cargar los tickets.</td></tr>';
            showPageError(error.message || 'No se pudieron cargar los tickets.');
        }
    }

    function openNewTicket() {
        activeTicket = null;
        form.reset();
        formAlert.classList.add('d-none');
        createFields.classList.remove('d-none');
        adminTicketField.classList.add('d-none');
        ticketDetails.classList.add('d-none');
        saveButton.classList.remove('d-none');
        ticketIdInput.value = '';
        document.getElementById('codigoActivo').readOnly = false;
        document.getElementById('ticketState').value = 'Abierto';
        document.getElementById('ticketModalTitle').textContent = 'Nuevo ticket';
        saveButton.textContent = 'Crear ticket';
        modal.show();
    }

    function openEditTicket(ticket) {
        activeTicket = ticket;
        form.reset();
        formAlert.classList.add('d-none');
        createFields.classList.remove('d-none');
        adminTicketField.classList.remove('d-none');
        ticketDetails.classList.add('d-none');
        saveButton.classList.remove('d-none');
        ticketIdInput.value = ticket.id;
        document.getElementById('codigoActivo').value = ticket.codigo_activo ?? '';
        document.getElementById('codigoActivo').readOnly = true;
        document.getElementById('ticketPriority').value = ticket.prioridad ?? 'Media';
        document.getElementById('ticketTitle').value = ticket.titulo ?? '';
        document.getElementById('ticketDescription').value = ticket.descripcion ?? '';
        document.getElementById('ticketState').value = ticket.estado ?? 'Abierto';
        document.getElementById('ticketModalTitle').textContent = `Editar ${ticket.codigo_ticket}`;
        saveButton.textContent = 'Guardar cambios';
        modal.show();
    }

    function renderComments(comments) {
        const list = document.getElementById('commentsList');
        if (!Array.isArray(comments) || comments.length === 0) {
            list.innerHTML = '<p class="text-muted small">Aún no hay comentarios.</p>';
            return;
        }
        list.innerHTML = comments.map((comment) => `
            <article class="border rounded p-2 mb-2 bg-light">
                <div class="d-flex justify-content-between gap-2 small">
                    <strong>${escapeHtml(comment.autor)} · ${escapeHtml(comment.rol)}</strong>
                    <time class="text-muted">${escapeHtml(formatDate(comment.fecha))}</time>
                </div>
                <div class="small mt-1 text-break">${escapeHtml(comment.mensaje)}</div>
            </article>
        `).join('');
    }

    async function openDetails(ticket) {
        activeTicket = ticket;
        form.reset();
        formAlert.classList.add('d-none');
        createFields.classList.add('d-none');
        ticketDetails.classList.remove('d-none');
        saveButton.classList.add('d-none');
        document.getElementById('ticketModalTitle').textContent = ticket.codigo_ticket;
        document.getElementById('ticketSummary').innerHTML = `
            <dt class="col-sm-3">Activo</dt><dd class="col-sm-9">${escapeHtml(ticket.codigo_activo)}</dd>
            <dt class="col-sm-3">Título</dt><dd class="col-sm-9">${escapeHtml(ticket.titulo)}</dd>
            <dt class="col-sm-3">Estado</dt><dd class="col-sm-9">${stateBadge(ticket.estado)}</dd>
            <dt class="col-sm-3">Descripción</dt><dd class="col-sm-9 text-break">${escapeHtml(ticket.descripcion)}</dd>
        `;
        document.getElementById('btnTicketPdf').href = `../api/tickets/acta_pdf.php?id=${encodeURIComponent(ticket.id)}`;
        renderComments(ticket.comentarios);
        modal.show();
    }

    document.getElementById('btnNewTicket').addEventListener('click', openNewTicket);
    document.getElementById('btnReloadTickets').addEventListener('click', loadTickets);
    document.getElementById('searchTickets').addEventListener('input', renderTickets);
    document.getElementById('filterState').addEventListener('change', renderTickets);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        formAlert.classList.add('d-none');
        saveButton.disabled = true;
        const ticketId = ticketIdInput.value;
        const payload = {
            titulo: document.getElementById('ticketTitle').value.trim(),
            descripcion: document.getElementById('ticketDescription').value.trim(),
            prioridad: document.getElementById('ticketPriority').value,
        };
        if (ticketId) {
            payload.estado = document.getElementById('ticketState').value;
        } else {
            payload.codigo_activo = document.getElementById('codigoActivo').value.trim().toUpperCase();
        }
        try {
            await apiFetch(ticketId ? `/tickets/index.php?id=${encodeURIComponent(ticketId)}` : '/tickets/index.php', {
                method: ticketId ? 'PATCH' : 'POST',
                body: JSON.stringify(payload),
            });
            hideTicketModal();
            await loadTickets();
        } catch (error) {
            formAlert.textContent = error.message || 'No se pudo crear el ticket.';
            formAlert.classList.remove('d-none');
        } finally {
            saveButton.disabled = false;
        }
    });

    document.getElementById('btnAddComment').addEventListener('click', async () => {
        const message = document.getElementById('commentMessage').value.trim();
        if (!activeTicket || !message) {
            formAlert.textContent = 'Escribe un comentario antes de enviarlo.';
            formAlert.classList.remove('d-none');
            return;
        }
        try {
            await apiFetch(`/tickets/comentarios.php?id=${encodeURIComponent(activeTicket.id)}`, {
                method: 'POST',
                body: JSON.stringify({ mensaje: message }),
            });
            document.getElementById('commentMessage').value = '';
            await loadTickets();
            activeTicket = tickets.find((ticket) => ticket.id === activeTicket.id) ?? activeTicket;
            renderComments(activeTicket.comentarios);
        } catch (error) {
            formAlert.textContent = error.message || 'No se pudo agregar el comentario.';
            formAlert.classList.remove('d-none');
        }
    });

    body.addEventListener('click', async (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) return;
        const ticket = tickets.find((item) => item.id === button.dataset.id);
        if (!ticket) return;

        if (button.dataset.action === 'details') {
            await openDetails(ticket);
        } else if (button.dataset.action === 'edit') {
            openEditTicket(ticket);
        } else if (button.dataset.action === 'resolve') {
            try {
                await apiFetch(`/tickets/index.php?id=${encodeURIComponent(ticket.id)}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ estado: 'Resuelto' }),
                });
                await loadTickets();
            } catch (error) {
                showPageError(error.message || 'No se pudo actualizar el ticket.');
            }
        } else if (button.dataset.action === 'delete' && window.confirm(`¿Eliminar ${ticket.codigo_ticket}?`)) {
            try {
                await apiFetch(`/tickets/index.php?id=${encodeURIComponent(ticket.id)}`, { method: 'DELETE' });
                await loadTickets();
            } catch (error) {
                showPageError(error.message || 'No se pudo eliminar el ticket.');
            }
        }
    });

    await loadTickets();
});