import { compactCurrencyFormatter, currencyFormatter, mountChart, readConfig } from '../helpers';

export default (el) => {
    const { categories, data, seriesName, locale } = readConfig(el);
    const currency = currencyFormatter(locale);
    const compactCurrency = compactCurrencyFormatter(locale);

    mountChart(el, (dark) => ({
        series: [{ name: seriesName, data }],
        chart: {
            type: 'area',
            height: 310,
            fontFamily: 'Outfit, sans-serif',
            toolbar: { show: false },
            zoom: { enabled: false },
        },
        colors: ['#465FFF'],
        dataLabels: { enabled: false },
        stroke: { curve: 'smooth', width: 2.5 },
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.35,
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
            x: { show: true },
            y: { formatter: (value) => currency.format(Number(value)) },
        },
    }));
};
