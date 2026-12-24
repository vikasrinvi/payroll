/*
 * Dashboard charts (ApexCharts) from the JSON the server embeds in the page.
 * Re-runs after AJAX page loads; old charts are destroyed first.
 */
(() => {
    'use strict';

    let charts = [];
    const BRAND = '#d93d2f';
    const PALETTE = [BRAND, '#7367f0', '#28c76f', '#ff9f43', '#00bad1', '#ea5455', '#a8aaae', '#5a8dee'];

    const isDark = () => document.documentElement.classList.contains('dark-style');

    // Indian short form for axes: 2.5 L, 1.2 Cr, 45K.
    const short = (value) => {
        const abs = Math.abs(value);
        if (abs >= 10000000) {
            return `${(value / 10000000).toFixed(abs >= 100000000 ? 0 : 1)} Cr`;
        }
        if (abs >= 100000) {
            return `${(value / 100000).toFixed(abs >= 1000000 ? 0 : 1)} L`;
        }
        if (abs >= 1000) {
            return `${(value / 1000).toFixed(0)}K`;
        }
        return String(Math.round(value));
    };

    const full = (value) => Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    const whole = (value) => Math.round(value);

    const base = (type, height = 300) => {
        const dark = isDark();
        return {
            chart: {
                type,
                height,
                toolbar: { show: false },
                fontFamily: 'inherit',
                foreColor: dark ? '#b6bee3' : '#6f6b7d',
                parentHeightOffset: 0,
                animations: { speed: 400 },
            },
            colors: PALETTE,
            grid: { borderColor: dark ? '#44485e' : '#ebe9f1', strokeDashArray: 4 },
            dataLabels: { enabled: false },
            legend: { position: 'top', horizontalAlign: 'left', fontSize: '12px' },
            tooltip: { theme: dark ? 'dark' : 'light' },
            noData: { text: 'No data yet' },
        };
    };

    const render = (el, options) => {
        const chart = new ApexCharts(el, options);
        chart.render();
        charts.push(chart);
    };

    // Skip empty months at the start (before payroll began), but keep at least six months.
    const trimTrend = (trend) => {
        const first = trend.findIndex((month) => month.records > 0);
        return first < 0 ? trend.slice(-6) : trend.slice(Math.min(first, Math.max(0, trend.length - 6)));
    };

    const money = (options) => ({
        ...options,
        yaxis: { labels: { formatter: short } },
        tooltip: { ...options.tooltip, y: { formatter: full } },
    });

    const builders = {
        trend: (data) => {
            const trend = trimTrend(data.trend);
            const o = money(base('line', 320));
            o.series = [
                { name: 'Net pay', type: 'column', data: trend.map((m) => m.net_pay) },
                { name: 'Deductions', type: 'column', data: trend.map((m) => m.total_deductions) },
                { name: 'Cost to company', type: 'line', data: trend.map((m) => m.ctc) },
            ];
            o.chart.stacked = false;
            o.stroke = { width: [0, 0, 3], curve: 'straight' };
            o.plotOptions = { bar: { columnWidth: '45%', borderRadius: 4 } };
            o.colors = [BRAND, '#ff9f43', '#7367f0'];
            o.markers = { size: 3 };
            o.xaxis = { categories: trend.map((m) => m.label) };
            return o;
        },
        status: (data) => {
            const o = base('donut', 300);
            o.series = Object.values(data.status);
            o.labels = Object.keys(data.status);
            o.colors = ['#28c76f', '#ff9f43', '#a8aaae', '#ea5455'];
            o.legend.position = 'bottom';
            o.plotOptions = { pie: { donut: { size: '68%', labels: { show: true, total: { show: true, label: 'Employees' } } } } };
            return o;
        },
        departments: (data) => {
            const o = money(base('bar', Math.max(260, data.departments.length * 46)));
            o.series = [
                { name: 'Net pay', data: data.departments.map((d) => d.net_pay) },
                { name: 'Deductions', data: data.departments.map((d) => d.deductions) },
            ];
            o.chart.stacked = true;
            o.plotOptions = { bar: { horizontal: true, barHeight: '60%', borderRadius: 4 } };
            o.colors = [BRAND, '#ff9f43'];
            o.xaxis = { categories: data.departments.map((d) => `${d.department} (${d.people})`), labels: { formatter: short } };
            o.yaxis = {};
            return o;
        },
        headcount: (data) => {
            const o = base('pie', 300);
            o.series = Object.values(data.headcount);
            o.labels = Object.keys(data.headcount);
            o.legend.position = 'bottom';
            o.dataLabels = { enabled: true, formatter: (value, opts) => opts.w.config.series[opts.seriesIndex] };
            return o;
        },
        statutory: (data) => {
            const trend = trimTrend(data.trend);
            const o = money(base('bar', 300));
            o.series = [
                { name: 'PF (employee + employer)', data: trend.map((m) => m.employee_pf + m.employer_pf) },
                { name: 'ESIC (employee + employer)', data: trend.map((m) => m.employee_esic + m.employer_esic) },
                { name: 'TDS', data: trend.map((m) => m.tds) },
            ];
            o.chart.stacked = true;
            o.plotOptions = { bar: { columnWidth: '50%', borderRadius: 3 } };
            o.colors = ['#7367f0', '#00bad1', '#ea5455'];
            o.xaxis = { categories: trend.map((m) => m.label) };
            return o;
        },
        attendance: (data) => {
            const o = base('donut', 280);
            o.series = Object.values(data.attendance);
            o.labels = Object.keys(data.attendance);
            o.colors = ['#28c76f', '#00bad1', '#ea5455', '#a8aaae'];
            o.legend.position = 'bottom';
            o.plotOptions = { pie: { donut: { size: '65%', labels: { show: true, total: { show: true, label: 'Days' } } } } };
            return o;
        },
        bands: (data) => {
            const o = base('bar', 280);
            o.series = [{ name: 'Employees', data: Object.values(data.bands) }];
            o.plotOptions = { bar: { distributed: true, borderRadius: 4, columnWidth: '60%' } };
            o.legend = { show: false };
            o.dataLabels = { enabled: true };
            o.xaxis = { categories: Object.keys(data.bands), labels: { rotate: -45, trim: true, style: { fontSize: '10px' } } };
            o.yaxis = { labels: { formatter: whole }, forceNiceScale: true };
            return o;
        },
        leave: (data) => {
            const o = base('bar', 280);
            o.series = [
                { name: 'Used', data: data.leave.map((l) => l.used) },
                { name: 'Balance', data: data.leave.map((l) => l.balance) },
            ];
            o.chart.stacked = true;
            o.plotOptions = { bar: { horizontal: true, barHeight: '55%', borderRadius: 4 } };
            o.colors = [BRAND, '#28c76f'];
            o.xaxis = { categories: data.leave.map((l) => l.type) };
            o.tooltip.y = { formatter: (value) => `${full(value)} days` };
            return o;
        },
        joiners: (data) => {
            const o = base('area', 280);
            o.series = [{ name: 'Joined', data: data.joiners.map((j) => j.count) }];
            o.stroke = { curve: 'smooth', width: 3 };
            o.fill = { type: 'gradient', gradient: { opacityFrom: 0.4, opacityTo: 0.05 } };
            o.colors = ['#28c76f'];
            o.xaxis = { categories: data.joiners.map((j) => j.label) };
            o.yaxis = { labels: { formatter: whole }, forceNiceScale: true, min: 0 };
            return o;
        },
    };

    window.initDashboard = () => {
        charts.forEach((chart) => chart.destroy());
        charts = [];

        const root = document.querySelector('[data-dashboard]');
        if (!root || typeof ApexCharts === 'undefined') {
            return;
        }
        const data = JSON.parse(root.querySelector('#dashboardData').textContent);

        root.querySelectorAll('[data-chart]').forEach((el) => {
            const builder = builders[el.getAttribute('data-chart')];
            if (builder) {
                el.innerHTML = '';
                render(el, builder(data));
            }
        });
    };

    document.addEventListener('DOMContentLoaded', window.initDashboard);
})();
