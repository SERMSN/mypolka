import { currencyFormatter, mountChart, readConfig } from '../helpers';

export default (el) => {
    const {
        labels,
        series,
        colors = ['#CB11AB', '#005BFF', '#FFCC00'],
        locale,
        showLegend = true,
        height = 300,
    } = readConfig(el);
    const currency = currencyFormatter(locale);

    mountChart(el, (dark) => ({
        series,
        labels,
        colors,
        chart: {
            type: 'donut',
            height,
            fontFamily: 'Outfit, sans-serif',
        },
        stroke: {
            colors: [dark ? '#111827' : '#FFFFFF'],
            width: 2,
        },
        dataLabels: { enabled: false },
        legend: showLegend
            ? {
                  show: true,
                  position: 'bottom',
                  horizontalAlign: 'center',
                  fontSize: '12px',
                  fontFamily: 'Outfit, sans-serif',
                  labels: { colors: dark ? '#94A3B8' : '#4B5563' },
                  markers: { size: 5, shape: 'circle', strokeWidth: 0 },
                  itemMargin: { horizontal: 8, vertical: 4 },
              }
            : { show: false },
        plotOptions: {
            pie: {
                donut: { size: '68%' },
            },
        },
        tooltip: {
            theme: dark ? 'dark' : 'light',
            y: { formatter: (value) => currency.format(Number(value)) },
        },
    }));
};
