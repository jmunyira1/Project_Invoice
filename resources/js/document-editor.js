// The page to write an invoice, quote or delivery note on (documents/editor.php).
// The sums are only shown while typing: the server works them out again.

const cents = (amount) => Math.round((amount + Number.EPSILON * Math.sign(amount)) * 100) / 100;
const number = (text) => Number.parseFloat(text) || 0;
const format = new Intl.NumberFormat('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
let lastKey = 0;

export default (state) => ({
    ...state,
    costs: state.lines.some((line) => line.unit_cost !== ''),

    init() {
        this.lines = this.lines.map((line) => this.line(line));
        if (this.lines.length === 0) this.add();
    },

    line(values = {}) {
        return {
            key: ++lastKey, name: '', description: '', quantity: '1', unit_price: '',
            unit_cost: '', tax_rate: '', item_id: '', subscription_id: '', ...values,
        };
    },

    add(focus = false) {
        this.lines.push(this.line());
        if (focus) this.$nextTick(() => [...this.$root.querySelectorAll('input[list]')].at(-1).focus());
    },

    remove(index) {
        this.lines.splice(index, 1);
        if (this.lines.length === 0) this.add();
    },

    // The name of a product or service was chosen: take over its price.
    fill(line) {
        const item = this.items.find((one) => one.name.toLowerCase() === line.name.trim().toLowerCase());
        if (!item) {
            line.item_id = '';
            return;
        }
        if (line.item_id === item.id) return;
        Object.assign(line, {
            item_id: item.id, name: item.name, description: item.description,
            unit_price: item.unit_price, unit_cost: item.unit_cost, tax_rate: item.tax_rate,
        });
        if (item.unit_cost !== '') this.costs = true;
    },

    projectsOfClient() {
        return this.projects.filter((project) => project.client === this.client);
    },

    total(line) {
        return cents(number(line.quantity) * number(line.unit_price));
    },

    sums() {
        const byRate = {};
        let net = 0;
        let cost = 0;
        for (const line of this.lines) {
            const rate = this.vat ? (line.tax_rate === '' ? number(this.rate) : number(line.tax_rate)) : 0;
            const total = this.total(line);
            net += total;
            cost += number(line.quantity) * number(line.unit_cost);
            byRate[rate] ??= { net: 0, tax: 0 };
            byRate[rate].net += total;
            byRate[rate].tax += cents((total * rate) / 100);
        }

        // The discount is spread over the VAT rates.
        const discount = this.discountType === 'percent' ? cents((net * number(this.discount)) / 100) : number(this.discount);
        const taxable = Object.entries(byRate).filter(([, sum]) => sum.net > 0);
        const whole = taxable.reduce((sum, [, one]) => sum + one.net, 0);
        let tax = Object.values(byRate).reduce((sum, one) => sum + one.tax, 0);
        let left = discount;
        taxable.forEach(([rate, sum], i) => {
            const part = i === taxable.length - 1 ? cents(left) : cents((discount * sum.net) / whole);
            left -= part;
            tax -= cents((part * Number(rate)) / 100);
        });

        net = cents(net - discount);
        tax = cents(tax);
        return { net, tax, total: cents(net + tax), cost: this.costs ? cents(cost) : 0 };
    },

    show(amount) {
        return format.format(amount);
    },

    grow(textarea) {
        textarea.style.height = 'auto';
        textarea.style.height = `${textarea.scrollHeight + 2}px`;
    },
});
