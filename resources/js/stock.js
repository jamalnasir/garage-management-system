// Delivery form: fill in the last cost when a part is chosen, and let the
// user add rows without a round trip to the server.
const lines = document.querySelector('[data-purchase-lines]');

if (lines) {
    const body = lines.tBodies[0];

    lines.addEventListener('change', (event) => {
        const select = event.target.closest('[data-part]');

        if (!select) {
            return;
        }

        const cost = select.closest('[data-line]').querySelector('[data-cost]');

        if (cost.value === '') {
            cost.value = select.selectedOptions[0].dataset.cost ?? '';
        }
    });

    document.querySelector('[data-add-line]').addEventListener('click', () => {
        const index = body.rows.length;
        const row = body.rows[0].cloneNode(true);

        row.querySelectorAll('[name]').forEach((field) => {
            field.name = field.name.replace(/lines\[\d+]/, `lines[${index}]`);
            field.id = field.id.replace(/line-\d+-/, `line-${index}-`);
            field.value = '';
        });

        row.querySelectorAll('label').forEach((label) => {
            label.htmlFor = label.htmlFor.replace(/line-\d+-/, `line-${index}-`);
        });

        body.append(row);
        row.querySelector('select').focus();
    });
}

// Estimate form: choosing a stock part fills in the line.
const stockPart = document.querySelector('[data-stock-part]');

if (stockPart) {
    const form = stockPart.form;

    stockPart.addEventListener('change', () => {
        const option = stockPart.selectedOptions[0];

        if (!option.value) {
            return;
        }

        form.elements.kind.value = 'part';
        form.elements.description.value = option.dataset.name;
        form.elements.unit_price.value = option.dataset.price;
    });

    form.elements.kind.addEventListener('change', () => {
        if (form.elements.kind.value !== 'part') {
            stockPart.value = '';
        }
    });
}
