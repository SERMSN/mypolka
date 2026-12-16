import { currencyFormatter, mountChart, readConfig } from '../helpers';

export default (el) => {
    const {
        categories,
        data,
        seriesName,
        locale,
        height = 220,
        fontFamily = 'Outfit, sans-serif',
        color = '#465FFF',
    } = readConfig(el);
    const currency = currencyFormatter(locale);

    mountChart(el, (dark) => ({
        series: [{ name: seriesName, data }],
        chart: {
            type: 'area',
            height,
            fontFamily,
            toolbar: { show: false },
            zoom: { enabled: false },
        },
        colors: [color],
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
        grid: {
            borderColor: dark ? '#1E2640' : '#F3F4F6',
            strokeDashArray: 4,
            padding: { top: 0, right: 0, bottom: -4, left: 0 },
            xaxis: { lines: { show: false } },
            yaxis: { lines: { show: true } },
        },
        xaxis: {
            categories,
            axisBorder: { show: false },
            axisTicks: { show: false },
            labels: {
                style: {
                    colors: dark ? '#94A3B8' : '#9CA3AF',
                    fontSize: '11px',
                    fontFamily,
                },
            },
        },
        yaxis: { labels: { show: false } },
        tooltip: {
            theme: dark ? 'dark' : 'light',
            y: { formatter: (value) => currency.format(Number(value)) },
        },
    }));
};
