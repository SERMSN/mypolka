import { currencyFormatter, mountChart, readConfig } from '../helpers';

export default (el) => {
    const {
        labels,
        series,
        colors = ['#CB11AB', '#005BFF', '#FFCC00'],
        locale,
        showLegend = true,
        height = 300,
        fontFamily = 'Outfit, sans-serif',
        strokeLight = null,
        strokeDark = null,
        donutSize = '68%',
    } = readConfig(el);
    const currency = currencyFormatter(locale);

    mountChart(el, (dark) => ({
        series,
        labels,
        colors,
        chart: {
            type: 'donut',
            height,
            fontFamily,
        },
        stroke: {
            colors: [dark ? (strokeDark ?? '#111827') : (strokeLight ?? '#FFFFFF')],
            width: 2,
        },
        dataLabels: { enabled: false },
        legend: showLegend
            ? {
                  show: true,
                  position: 'bottom',
                  horizontalAlign: 'center',
                  fontSize: '12px',
                  fontFamily,
                  labels: { colors: dark ? '#94A3B8' : '#4B5563' },
                  markers: { size: 5, shape: 'circle', strokeWidth: 0 },
                  itemMargin: { horizontal: 8, vertical: 4 },
              }
            : { show: false },
        plotOptions: {
            pie: {
                donut: { size: donutSize },
            },
        },
        tooltip: {
            theme: dark ? 'dark' : 'light',
            y: { formatter: (value) => currency.format(Number(value)) },
        },
    }));
};
