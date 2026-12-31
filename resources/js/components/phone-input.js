const fallbackCountries = [
    { code: "RU", dial: "7", digits: 10, groups: [3, 3, 2, 2] },
];

export default ({ value = "", country = "RU", allowEmail = false, countries = [] } = {}) => ({
    countries: countries.length > 0 ? countries : fallbackCountries,
    country,
    raw: value ?? "",
    allowEmail: Boolean(allowEmail),
    emailMode: Boolean(allowEmail) && (/@/.test(String(value)) || /[A-Za-zА-Яа-яЁё]/.test(String(value))),

    get current() {
        return this.countries.find((item) => item.code === this.country) ?? this.countries[0];
    },

    init() {
        if (!this.emailMode && this.raw !== "") {
            this.country = this.detectCountry(String(this.raw)) ?? this.country;
            this.raw = this.formatPhone(this.raw);
        }

        this.$nextTick(() => this.syncInput());
    },

    syncInput() {
        if (this.$refs.input) {
            this.$refs.input.value = this.raw;
        }
    },

    detectCountry(value) {
        const digits = String(value).replace(/\D+/g, "");

        if (digits === "") {
            return null;
        }

        return [...this.countries]
            .sort((a, b) => b.dial.length - a.dial.length)
            .find((item) => digits.startsWith(item.dial))?.code ?? null;
    },

    nationalDigits(value) {
        const current = this.current;
        let digits = String(value).replace(/\D+/g, "");

        if (current && digits.startsWith(current.dial)) {
            digits = digits.slice(current.dial.length);
        }

        if (current?.code === "RU") {
            if (digits.length === 11 && digits.startsWith("8")) {
                digits = digits.slice(1);
            } else if (digits.length === 11 && digits.startsWith("7")) {
                digits = digits.slice(1);
            }
        }

        return digits.slice(0, current?.digits ?? digits.length);
    },

    formatNational(digits) {
        const groups = this.current?.groups ?? [3, 3, 2, 2];
        const separators = groups.length >= 4 ? [" ", "-", "-"] : [" ", "-"];
        const parts = [];
        let offset = 0;

        for (const size of groups) {
            if (offset >= digits.length) {
                break;
            }

            parts.push(digits.slice(offset, offset + size));
            offset += size;
        }

        return parts
            .map((part, index) => (index === 0 ? part : (separators[index - 1] ?? " ") + part))
            .join("");
    },

    formatPhone(value) {
        const national = this.nationalDigits(value);

        if (national === "") {
            return "";
        }

        return `+${this.current.dial} ${this.formatNational(national)}`;
    },

    onInput(event) {
        const value = event.target.value;

        if (this.allowEmail && (/@/.test(value) || /[A-Za-zА-Яа-яЁё]/.test(value))) {
            this.emailMode = true;
            this.raw = value;
            return;
        }

        this.emailMode = false;
        this.raw = this.formatPhone(value);
        event.target.value = this.raw;
    },

    onCountryChange() {
        this.raw = this.formatPhone(this.raw);
        this.syncInput();
    },
});
