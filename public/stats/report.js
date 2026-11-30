(() => {
    const dataElement = document.getElementById('stats-chart-data');
    if (!dataElement || typeof Chart === 'undefined') return;

    const data = JSON.parse(dataElement.textContent);
    const ink = getComputedStyle(document.querySelector('.stx-report')).color;
    const moduleColors = ['#ff7a18', '#fbbf24', '#84cc16', '#22c55e', '#14b8a6', '#0ea5e9', '#3b82f6', '#8b5cf6', '#ec4899', '#f43f5e', '#94a3b8', '#6366f1'];
    const percent = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    const pieLabels = {
        id: 'statsPieLabels',
        afterDatasetsDraw(chart) {
            const { ctx } = chart;
            const values = chart.data.datasets[0].data;
            const total = values.reduce((sum, value, index) => sum + (chart.getDataVisibility(index) ? value : 0), 0);
            if (!total) return;
            ctx.save();
            ctx.fillStyle = '#fff';
            ctx.font = '700 12px Inter, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            chart.getDatasetMeta(0).data.forEach((arc, index) => {
                const share = values[index] / total * 100;
                if (share < 4 || !chart.getDataVisibility(index)) return;
                const point = arc.getCenterPoint();
                ctx.fillText(percent.format(share) + '%', point.x, point.y);
            });
            ctx.restore();
        },
    };

    const moduleLabels = {
        id: 'statsModuleLabels',
        afterDatasetsDraw(chart, _args, options) {
            const { ctx, chartArea } = chart;
            const values = chart.data.datasets[0].data;
            ctx.save();
            ctx.fillStyle = ink;
            ctx.font = '700 11px Inter, sans-serif';
            ctx.textBaseline = 'middle';
            chart.getDatasetMeta(0).data.forEach((bar, index) => {
                const value = values[index];
                const label = value + ' (' + percent.format(options.shares[index]) + '%)';
                if (bar.x + ctx.measureText(label).width + 7 <= chartArea.right) {
                    ctx.fillText(label, bar.x + 7, bar.y);
                }
            });
            ctx.restore();
        },
    };

    const chart = (id, rows, type) => {
        const canvas = document.getElementById(id);
        if (!canvas || rows.length === 0) return;
        const pie = type === 'doughnut';
        const division = id === 'stats-divisions';
        const modules = id === 'stats-modules';
        canvas.setAttribute('width', '300');
        new Chart(canvas, {
            type,
            plugins: pie ? [pieLabels] : (modules ? [moduleLabels] : []),
            data: {
                labels: rows.map(row => row.label),
                datasets: [{
                    label: 'Headcount',
                    data: rows.map(row => row.value),
                    backgroundColor: rows.map((row, index) => row.color ?? moduleColors[index % moduleColors.length]),
                    borderWidth: 0,
                    ...(pie ? { hoverOffset: 6 } : { borderRadius: 6, maxBarThickness: 24 }),
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                ...(pie ? { cutout: '62%' } : {
                    indexAxis: 'y',
                    scales: {
                        x: { beginAtZero: true, grace: modules ? '15%' : 0, ticks: { precision: 0, color: ink } },
                        y: { ticks: { color: ink }, grid: { display: false } },
                    },
                }),
                plugins: {
                    ...(modules ? { statsModuleLabels: { shares: rows.map(row => row.percent) } } : {}),
                    legend: { display: division, position: 'bottom', labels: { color: ink, usePointStyle: true } },
                    tooltip: {
                        callbacks: {
                            label: ({ dataIndex }) => {
                                const row = rows[dataIndex];
                                const count = `${row.value} orang`;
                                return row.percent === undefined ? count : `${count} (${percent.format(row.percent)}%)`;
                            },
                        },
                    },
                },
            },
        });
    };

    chart('stats-divisions', data.divisions, 'doughnut');
    data.grades.forEach((rows, index) => chart('stats-grade-' + index, rows, 'doughnut'));
    chart('stats-modules', data.modules, 'bar');
    chart('stats-locations', data.locations, 'bar');
})();
