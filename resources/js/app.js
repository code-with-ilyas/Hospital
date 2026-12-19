import './bootstrap';

import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Alpine = Alpine;
window.Chart = Chart;

Alpine.start();

// Dashboard charts: elements carry JSON in data-chart-config
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('canvas[data-chart-config]').forEach((el) => {
        try {
            const config = JSON.parse(el.dataset.chartConfig);
            const dark = document.documentElement.classList.contains('dark');
            Chart.defaults.color = dark ? '#94a3b8' : '#64748b';
            Chart.defaults.borderColor = dark ? 'rgba(148,163,184,0.15)' : 'rgba(100,116,139,0.15)';
            new Chart(el, config);
        } catch (e) {
            console.warn('Chart init failed', e);
        }
    });
});
