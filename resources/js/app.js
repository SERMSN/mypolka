import { createPopper } from "@popperjs/core";
import Alpine from "alpinejs";
import "./bootstrap";
import advertisingDetailDialog from "./components/advertising-detail-dialog";
import alertResolveDialog from "./components/alert-resolve-dialog";
import cabinetInsights from "./components/cabinet-insights";
import cabinetOverview from "./components/cabinet-overview";
import cabinetSummary from "./components/cabinet-summary";
import cabinetTable from "./components/cabinet-table";
import initCharts from "./components/chart";
import initLanding from "./landing";
import initAccentPickers from "./accent";
import ordersTable from "./components/orders-table";
import phoneInput from "./components/phone-input";
import priceHistoryDialog from "./components/price-history-dialog";
import productCardDetailDialog from "./components/product-card-detail-dialog";
import productCosts from "./components/product-costs";
import reviewReplyDialog from "./components/review-reply-dialog";
import stockHistoryDialog from "./components/stock-history-dialog";
import unitEconomicsDetailDialog from "./components/unit-economics-detail-dialog";
import registerUi from "./ui";

window.Alpine = Alpine;
window.createPopper = createPopper;

const needsFlatpickr = Boolean(document.querySelector(
    '#calendar, .dashboard-datepicker, [x-data*="window.flatpickr"], [x-data*="flatpickr("], [x-init*="window.flatpickr"]',
));

if (needsFlatpickr) {
    const [flatpickrModule] = await Promise.all([
        import("flatpickr"),
        import("flatpickr/dist/flatpickr.min.css"),
    ]);

    window.flatpickr = flatpickrModule.default;
}

// Register Alpine.js components before initializing
Alpine.data("dropdown", () => ({
    open: false,
    toggle() {
        this.open = !this.open;
        if (this.open) this.position();
    },
    position() {
        this.$nextTick(() => {
            const button = this.$el;
            const dropdown = this.$refs.dropdown;
            const rect = button.getBoundingClientRect();

            // Apply initial styles to ensure measurement is possible
            dropdown.style.position = "fixed";
            dropdown.style.zIndex = "999";

            const isRtl = document.documentElement.getAttribute("dir") === "rtl";
            if (isRtl) {
                dropdown.style.left = `${rect.left}px`;
                dropdown.style.right = "auto";
            } else {
                dropdown.style.right = `${window.innerWidth - rect.right - 13}px`;
                dropdown.style.left = "auto";
            }

            const dropdownHeight = Math.max(dropdown.offsetHeight, 0);
            const spaceBelow = window.innerHeight - rect.bottom;
            const spaceAbove = rect.top;

            if (spaceBelow < dropdownHeight && spaceAbove > spaceBelow) {
                dropdown.style.top = `${rect.top - dropdownHeight}px`;
            } else {
                dropdown.style.top = `${rect.bottom}px`;
            }
        });
    },
    init() {
        this.$watch("open", (value) => {
            if (value) this.position();
        });
    },
}));

registerUi(Alpine);
Alpine.data("ordersTable", ordersTable);
Alpine.data("phoneInput", phoneInput);
Alpine.data("cabinetInsights", cabinetInsights);
Alpine.data("cabinetOverview", cabinetOverview);
Alpine.data("cabinetTable", cabinetTable);
Alpine.data("cabinetSummary", cabinetSummary);
Alpine.data("advertisingDetailDialog", advertisingDetailDialog);
Alpine.data("priceHistoryDialog", priceHistoryDialog);
Alpine.data("productCardDetailDialog", productCardDetailDialog);
Alpine.data("productCosts", productCosts);
Alpine.data("reviewReplyDialog", reviewReplyDialog);
Alpine.data("stockHistoryDialog", stockHistoryDialog);
Alpine.data("alertResolveDialog", alertResolveDialog);
Alpine.data("unitEconomicsDetailDialog", unitEconomicsDetailDialog);

Alpine.start();


// Initialize components on DOM ready
document.addEventListener("DOMContentLoaded", () => {
    initAccentPickers();
    initLanding();

    // Map imports
    if (document.querySelector("#mapOne")) {
        import("./components/maps/world-map").then((module) => module.initMap());
    }
    // Chart imports
    initCharts();

    // Calendar init
    if (document.querySelector("#calendar")) {
        import("./components/calendar/init").then((module) => module.calendarInit());
    }

    // copy button
    const copyInput = document.getElementById("copy-input");
    if (copyInput) {
        // Select the copy button and input field
        const copyButton = document.getElementById("copy-button");
        const copyText = document.getElementById("copy-text");
        const websiteInput = document.getElementById("website-input");

        // Event listener for the copy button
        copyButton.addEventListener("click", () => {
            // Copy the input value to the clipboard
            navigator.clipboard.writeText(websiteInput.value).then(() => {
                // Change the text to "Copied"
                copyText.textContent = "Copied";

                // Reset the text back to "Copy" after 2 seconds
                setTimeout(() => {
                    copyText.textContent = "Copy";
                }, 2000);
            });
        });
    }
});
