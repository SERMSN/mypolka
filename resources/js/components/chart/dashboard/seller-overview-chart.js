import { compactCurrencyFormatter, cssColor, currencyFormatter, mountChart, readConfig } from '../helpers';

export default (el) => {
    const {
        categories,
        current,
        previous = [],
        currentName,
        previousName,
        locale,
        currentColor = 'accent',
    } = readConfig(el);
    const currency = currencyFormatter(locale);
    const compactCurrency = compactCurrencyFormatter(locale);
    const hasPrevious = Array.isArray(previous) && previous.length > 0;
    const labelStep = Math.max(1, Math.ceil(categories.length / (window.innerWidth < 640 ? 4 : 8)));
    const labelIndexes = new Map(categories.map((label, index) => [label, index]));

    const series = [{ name: currentName, type: 'area', data: current }];

    if (hasPrevious) {
        series.push({ name: previousName, type: 'line', data: previous });
    }

    mountChart(el, (dark) => {
        const previousLineColor = dark ? '#64748B' : '#94A3B8';
        const accentColor = currentColor === 'accent' || ! currentColor
            ? cssColor(dark ? '--color-brand-400' : '--color-brand-500', dark ? '#7592FF' : '#465FFF')
            : currentColor;

        return {
            series,
            chart: {
            id: 'sellerOverviewChart',
            type: 'line',
            height: 330,
            fontFamily: 'Outfit, sans-serif',
            toolbar: { show: false },
            zoom: { enabled: false },
        },
        colors: hasPrevious ? [accentColor, previousLineColor] : [accentColor],
        dataLabels: { enabled: false },
        stroke: {
            curve: 'smooth',
            width: hasPrevious ? [2.5, 1.25] : 2.5,
            dashArray: hasPrevious ? [0, 5] : [0],
        },
        fill: {
            // A chart-level fill type is applied to stroke colors too. Keep the
            // current area gradient, but make the previous-period line solid so
            // its dashed stroke is not rendered with 2% gradient opacity.
            type: hasPrevious ? ['gradient', 'solid'] : 'gradient',
            opacity: hasPrevious ? [1, 1] : 1,
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.32,
                opacityTo: 0.02,
                stops: [0, 95, 100],
            },
        },
        markers: {
            size: 0,
            strokeColors: dark ? '#111827' : '#FFFFFF',
            strokeWidth: 2,
            hover: { size: 5 },
        },
        grid: {
            borderColor: dark ? '#1E2640' : '#F3F4F6',
            strokeDashArray: 0,
            xaxis: { lines: { show: false } },
            yaxis: { lines: { show: true } },
        },
        xaxis: {
            type: 'category',
            categories,
            axisBorder: { show: false },
            axisTicks: { show: false },
            labels: {
                hideOverlappingLabels: true,
                formatter: (value) => {
                    const index = labelIndexes.get(value);

                    if (index === undefined) {
                        return value;
                    }

                    return index === 0 || index === categories.length - 1 || index % labelStep === 0
                        ? value
                        : '';
                },
                style: {
                    colors: dark ? '#94A3B8' : '#6B7280',
                    fontSize: '12px',
                    fontFamily: 'Outfit, sans-serif',
                },
            },
        },
        yaxis: {
            labels: {
                formatter: (value) => compactCurrency.format(Number(value)),
                style: {
                    colors: dark ? '#94A3B8' : '#6B7280',
                    fontSize: '12px',
                    fontFamily: 'Outfit, sans-serif',
                },
            },
        },
        tooltip: {
            theme: dark ? 'dark' : 'light',
            shared: true,
            intersect: false,
            x: { show: true },
            y: { formatter: (value) => currency.format(Number(value)) },
        },
        };
    });
};
