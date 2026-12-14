'use strict';

import { apiFetch } from './api.js';
import { requirePageAuth, renderNavbar } from './auth.js';

document.addEventListener('DOMContentLoaded', async () => {
    const user = await requirePageAuth(['admin_tecnico']);
    if (!user) return;
    renderNavbar(user, 'dashboard');

    const alertBox = document.getElementById('dashboardAlert');
    const charts = {};

    function drawChart(id, type, labels, values, colors, label) {
        if (charts[id]) charts[id].destroy();
        charts[id] = new Chart(document.getElementById(id), {
            type,
            data: { labels, datasets: [{ label, data: values, backgroundColor: colors, borderColor: colors, borderWidth: 1 }] },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: type === 'doughnut' || type === 'pie', position: 'bottom' } },
                scales: type === 'bar' || type === 'line' ? { y: { beginAtZero: true, ticks: { precision: 0 } } } : {},
            },
        });
    }

    async function loadMetrics() {
        alertBox.classList.add('d-none');
        try {
            const response = await apiFetch('/dashboard/metricas.php');
            const data = response?.data;
            if (!data?.resumen) throw new Error('La respuesta de métricas tiene un formato inesperado.');

            document.getElementById('totalTickets').textContent = data.resumen.tickets_total ?? 0;
            document.getElementById('openTickets').textContent = data.resumen.tickets_abiertos ?? 0;
            document.getElementById('totalAssets').textContent = data.resumen.activos_total ?? 0;
            document.getElementById('slaRate').textContent = data.resumen.cumplimiento_sla_porcentaje === null
                ? 'Sin datos'
                : `${data.resumen.cumplimiento_sla_porcentaje}%`;
            document.getElementById('slaSample').textContent = `${data.resumen.tickets_evaluados_sla ?? 0} tickets evaluados`;

            const state = data.tickets_por_estado ?? {};
            const stateColors = {
                'Abierto': '#0d6efd',
                'En Proceso': '#ffc107',
                'Resuelto': '#198754',
                'Cerrado': '#6c757d',
            };
            const stateLabels = Object.keys(state);
            drawChart('stateChart', 'doughnut', stateLabels, Object.values(state), stateLabels.map((label) => stateColors[label] ?? '#6c757d'), 'Tickets');

            const priorities = data.tickets_por_prioridad ?? {};
            const priorityColors = { 'Critica': '#dc3545', 'Alta': '#fd7e14', 'Media': '#0d6efd', 'Baja': '#20c997' };
            const priorityLabels = Object.keys(priorities);
            drawChart('priorityChart', 'bar', priorityLabels, Object.values(priorities), priorityLabels.map((label) => priorityColors[label] ?? '#6c757d'), 'Tickets');

            const months = Array.isArray(data.tickets_por_mes) ? data.tickets_por_mes : [];
            drawChart('monthlyChart', 'line', months.map((item) => item.mes), months.map((item) => item.total), '#0d6efd', 'Tickets');

            const assets = data.activos_por_estado ?? {};
            const assetColors = { 'operativo': '#198754', 'en_mantenimiento': '#ffc107', 'fuera_de_servicio': '#dc3545' };
            const assetLabels = Object.keys(assets);
            drawChart('assetsChart', 'pie', assetLabels, Object.values(assets), assetLabels.map((label) => assetColors[label] ?? '#6c757d'), 'Activos');
        } catch (error) {
            alertBox.textContent = error.message || 'No se pudieron cargar las métricas.';
            alertBox.classList.remove('d-none');
        }
    }

    document.getElementById('btnReloadMetrics').addEventListener('click', loadMetrics);
    await loadMetrics();
});