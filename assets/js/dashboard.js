document.addEventListener('DOMContentLoaded', () => {
    // 1. Animated Circular Progress (Detail Produk)
    const progressWrap = document.getElementById('activeProductProgress');
    if (progressWrap) {
        const targetPercent = Number(progressWrap.dataset.percent || 71);
        const circle = progressWrap.querySelector('.circle-progress');
        const textEl = document.getElementById('circularPercentText');
        const radius = 50;
        const circumference = 2 * Math.PI * radius;

        setTimeout(() => {
            const offset = circumference - (targetPercent / 100) * circumference;
            if (circle) circle.style.strokeDashoffset = offset;

            let current = 0;
            const step = Math.max(1, Math.ceil(targetPercent / 30));
            const timer = setInterval(() => {
                current += step;
                if (current >= targetPercent) {
                    current = targetPercent;
                    clearInterval(timer);
                }
                if (textEl) textEl.textContent = `${current}%`;
            }, 28);
        }, 280);
    }

    // 2. Dashboard Export Mock
    document.getElementById('exportDashboardBtn')?.addEventListener('click', () => {
        InventaApp.showToast('Ringkasan dasbor berhasil diekspor (inventapro-dasbor.csv).', 'success');
    });

    // 3. Purchase Order Mini Chart + Period Toggle (live from Supabase snapshot)
    const poCanvas = document.getElementById('poMiniChart');
    if (poCanvas && window.Chart) {
        const D = window.__DASHBOARD_DATA__ || {};
        const toJt = v => Math.round((Number(v) / 1e6) * 10) / 10;
        const poDatasets = {
            month: {
                labels: (D.poWeekly && D.poWeekly.labels) || ['Mg 1', 'Mg 2', 'Mg 3', 'Mg 4'],
                data: ((D.poWeekly && D.poWeekly.data) || [0, 0, 0, 0]).map(toJt)
            },
            quarter: {
                labels: (D.poMonthly && D.poMonthly.labels) || [],
                data: ((D.poMonthly && D.poMonthly.data) || []).map(toJt)
            }
        };

        const poChart = new Chart(poCanvas, {
            type: 'bar',
            data: {
                labels: poDatasets.month.labels,
                datasets: [{
                    label: 'Nilai PO (Jt)',
                    data: poDatasets.month.data,
                    backgroundColor: '#36415A',
                    borderRadius: 8,
                    barThickness: 28
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, grid: { color: '#E5E9F0' } }
                }
            }
        });

        document.querySelectorAll('#poPeriodToggle .period-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('#poPeriodToggle .period-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                const p = poDatasets[btn.dataset.period] || poDatasets.month;
                poChart.data.labels = p.labels;
                poChart.data.datasets[0].data = p.data;
                poChart.update();
            });
        });
    }

    // 4. Halaman Laporan — Grafik Penjualan Bulanan & Stok (live dari Supabase)
    const R = window.__REPORT_DATA__ || {};
    const salesChartEl = document.getElementById('monthlySalesChart');
    if (salesChartEl && window.Chart) {
        const full = R.monthly || { labels: [], income: [], expense: [] };
        const sliceLast = (n) => ({
            labels: full.labels.slice(-n),
            income: full.income.slice(-n),
            expense: full.expense.slice(-n)
        });
        const ranges = { '6m': sliceLast(6), '12m': sliceLast(12) };

        const monthlyChart = new Chart(salesChartEl, {
            type: 'line',
            data: {
                labels: ranges['6m'].labels,
                datasets: [
                    {
                        label: 'Pemasukan (Jt)',
                        data: ranges['6m'].income,
                        borderColor: '#202734',
                        backgroundColor: 'rgba(32, 39, 52, 0.08)',
                        fill: true,
                        tension: 0.35,
                        borderWidth: 2.5
                    },
                    {
                        label: 'Pengeluaran (Jt)',
                        data: ranges['6m'].expense,
                        borderColor: '#F59E0B',
                        backgroundColor: 'transparent',
                        tension: 0.35,
                        borderWidth: 2,
                        borderDash: [5, 4]
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, grid: { color: '#E5E9F0' } }
                }
            }
        });

        document.querySelectorAll('#reportPeriodToggle .period-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('#reportPeriodToggle .period-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                const set = ranges[btn.dataset.range] || ranges['6m'];
                monthlyChart.data.labels = set.labels;
                monthlyChart.data.datasets[0].data = set.income;
                monthlyChart.data.datasets[1].data = set.expense;
                monthlyChart.update();
            });
        });
    }

    const stockChartEl = document.getElementById('stockDistributionChart');
    if (stockChartEl && window.Chart) {
        const sd = R.stockDistribution || { labels: [], values: [] };
        new Chart(stockChartEl, {
            type: 'doughnut',
            data: {
                labels: sd.labels,
                datasets: [{
                    data: sd.values,
                    backgroundColor: ['#202734', '#36415A', '#3B82F6', '#8B5CF6', '#F59E0B', '#0F766E', '#B45309', '#475569', '#1E293B'],
                    borderWidth: 2,
                    borderColor: '#FFFFFF'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }
});