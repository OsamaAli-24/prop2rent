const currency = new Intl.NumberFormat('en-PK', { maximumFractionDigits: 0 });
const money = (value) => 'Rs. ' + currency.format(value);

function amount(value) {
    if (value === null || value === '' || value === undefined) return null;
    const number = Number(value);
    return Number.isInteger(number) && number >= 0 && number <= 100_000_000 ? number : null;
}

export default function billingWorkspace(initial) {
    return {
        ...initial,
        confirming: false,
        money,

        get lift() {
            return amount(this.liftTotal);
        },

        liftShare(index) {
            if (this.lift === null || this.invoices.length === 0) return 0;
            return Math.floor(this.lift / this.invoices.length) + Number(index < this.lift % this.invoices.length);
        },

        missing(invoice) {
            return Object.values(this.invoiceAmounts(invoice)).filter((value) => amount(value) === null).length;
        },

        hasReading(invoice, source = 'readings') {
            return Object.values(invoice[source] ?? {}).some(value => value !== '' && value !== null);
        },

        readingCharge(invoice, source = 'readings') {
            if (!this.hasReading(invoice, source)) return null;
            const { opening, closing, rate } = invoice[source];
            if ([opening, closing, rate].some(value => value === '' || value === null)) return null;
            const difference = Math.round(Number(closing) * 1000) - Math.round(Number(opening) * 1000);
            const scaledRate = Math.round(Number(rate) * 100);
            if (difference < 0 || scaledRate < 0) return null;
            return amount(Math.floor((difference * scaledRate + 50000) / 100000));
        },

        invoiceAmounts(invoice) {
            return {
                ...invoice.amounts,
                electricity: this.hasReading(invoice) ? this.readingCharge(invoice) : invoice.amounts.electricity,
                solar: this.hasReading(invoice, 'solarReadings') ? this.readingCharge(invoice, 'solarReadings') : 0,
            };
        },

        get incompleteCount() {
            return this.invoices.filter((invoice) => this.missing(invoice) > 0).length;
        },

        get ready() {
            return this.invoices.length > 0 && this.lift !== null && this.incompleteCount === 0;
        },

        total(invoice, index) {
            return Object.values(this.invoiceAmounts(invoice)).reduce((sum, value) => sum + (amount(value) ?? 0), this.liftShare(index));
        },

        get cycleTotal() {
            return this.invoices.reduce((sum, invoice, index) => sum + this.total(invoice, index), 0);
        },

        electricityChange(invoice) {
            const value = amount(this.invoiceAmounts(invoice).electricity);
            const previous = amount(invoice.previousElectricity);
            if (value === null || previous === null || value - previous < 500) return null;
            if (previous && value < previous * 1.3) return null;
            return previous ? Math.round((value - previous) / previous * 100) + '% above last month' : 'up from zero last month';
        },

        get spikeCount() {
            return this.invoices.filter((invoice) => this.electricityChange(invoice)).length;
        },

        review(event) {
            if (event.submitter?.formNoValidate || this.confirming) return;
            event.preventDefault();
            if (this.ready) this.$refs.review.showModal();
        },

        publish() {
            this.confirming = true;
            this.$refs.review.close();
            this.$refs.publishButton.form.requestSubmit(this.$refs.publishButton);
            this.confirming = false;
        },
    };
}
