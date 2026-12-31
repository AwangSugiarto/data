/**
 * Global Chart.js Value Labels Plugin
 * Otomatis menampilkan angka (format Indonesia) pada semua grafik:
 * Bar (vertikal & horizontal), Line, Pie, dan Doughnut.
 */
(function () {
    if (typeof window === 'undefined' || typeof window.Chart === 'undefined') {
        return;
    }

    const fmt = (v) => {
        const n = Number(v);
        if (!Number.isFinite(n)) return '';
        return n.toLocaleString('id-ID');
    };

    const globalValueLabelsPlugin = {
        id: 'globalValueLabels',

        afterDatasetsDraw(chart) {
            try {
            // Skip jika chart sudah punya plugin label titik khusus (mis. inlinePointLabels di Tren Tahunan)
            const hasCustomPointLabels = (chart.config?.plugins || []).some((p) => p && p.id === 'inlinePointLabels');
            const type = chart.config?.type;
            if (type === 'line' && hasCustomPointLabels) {
                return;
            }

            const { ctx, chartArea } = chart;
            if (!chartArea) return;

            const isHorizontal = chart.options?.indexAxis === 'y';
            const isDark = document.documentElement.classList.contains('dark');
            const textColor = isDark ? '#e2e8f0' : '#04244A';

            ctx.save();
            ctx.font = "700 11px 'Outfit', sans-serif";

            chart.data.datasets.forEach((dataset, dsIndex) => {
                const meta = chart.getDatasetMeta(dsIndex);
                if (!meta || meta.hidden) return;

                const data = dataset.data || [];

                meta.data.forEach((element, idx) => {
                    const rawVal = data[idx];
                    const num = Number(rawVal);
                    if (!Number.isFinite(num) || num <= 0) return;
                    const label = fmt(num);

                    if (type === 'pie' || type === 'doughnut') {
                        const angle = Math.abs((element.endAngle || 0) - (element.startAngle || 0));
                        if (angle < 0.22) return; // Slice terlalu sempit — angka sudah ada di legend
                        const pos = element.tooltipPosition();
                        ctx.save();
                        ctx.font = "800 11px 'Outfit', sans-serif";
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'middle';
                        ctx.fillStyle = '#ffffff';
                        ctx.shadowColor = 'rgba(4, 36, 74, 0.75)';
                        ctx.shadowBlur = 4;
                        ctx.fillText(label, pos.x, pos.y);
                        ctx.restore();
                    } else if (type === 'bar' && isHorizontal) {
                        const pos = element.tooltipPosition();
                        const textWidth = ctx.measureText(label).width;
                        const fitsOutside = pos.x + textWidth + 10 <= chartArea.right + 16;

                        ctx.save();
                        ctx.textBaseline = 'middle';
                        if (fitsOutside) {
                            ctx.textAlign = 'left';
                            ctx.fillStyle = textColor;
                            ctx.fillText(label, pos.x + 6, pos.y);
                        } else {
                            ctx.textAlign = 'right';
                            ctx.fillStyle = '#ffffff';
                            ctx.shadowColor = 'rgba(4, 36, 74, 0.65)';
                            ctx.shadowBlur = 3;
                            ctx.fillText(label, pos.x - 6, pos.y);
                        }
                        ctx.restore();
                    } else if (type === 'bar') {
                        const pos = element.tooltipPosition();
                        const y = Math.max(chartArea.top + 10, pos.y - 6);
                        ctx.save();
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'bottom';
                        ctx.fillStyle = textColor;
                        ctx.fillText(label, pos.x, y);
                        ctx.restore();
                    } else if (type === 'line') {
                        const pos = element.tooltipPosition();
                        const y = Math.max(chartArea.top + 12, pos.y - 8);
                        ctx.save();
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'bottom';
                        ctx.fillStyle = dataset.borderColor || textColor;
                        ctx.fillText(label, pos.x, y);
                        ctx.restore();
                    }
                });
            });

            ctx.restore();
            } catch (e) {
                // Jangan sampai error label memblokir render chart
            }
        },
    };

    window.Chart.register(globalValueLabelsPlugin);
})();
