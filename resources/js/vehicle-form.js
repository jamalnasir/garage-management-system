// Make and model dropdowns, used on the vehicle form and the public
// booking page. Choosing a make loads its models; "Not listed" opens a
// box to type a name instead.
const OTHER = '__other';

document.querySelectorAll('[data-vehicle-picker]').forEach((picker) => {
    const make = picker.querySelector('[data-make]');
    const model = picker.querySelector('[data-model]');
    const makeOther = picker.querySelector('[data-make-other]');
    const modelOther = picker.querySelector('[data-model-other]');

    let models = [];

    const reveal = (box, show) => {
        box.hidden = !show;
        box.querySelector('input').required = show;

        if (!show) {
            box.querySelector('input').value = '';
        }
    };

    const option = (value, label = value) => Object.assign(document.createElement('option'), { value, textContent: label });

    const announce = () => picker.dispatchEvent(new CustomEvent('vehicle:model', {
        bubbles: true,
        detail: models.find((candidate) => candidate.name === model.value) ?? null,
    }));

    const showModels = (keep = '') => {
        const typing = make.value === OTHER;

        model.replaceChildren(
            option('', make.value === '' ? 'Choose a make first' : 'Choose a model'),
            ...models.map((candidate) => option(candidate.name)),
            option(OTHER, 'Not listed, type it in'),
        );

        // A make typed by hand has no models to pick from.
        model.value = typing ? OTHER : [...model.options].some((candidate) => candidate.value === keep) ? keep : '';
        model.disabled = make.value === '';

        reveal(modelOther, model.value === OTHER);
        announce();
    };

    const loadModels = async (keep = '') => {
        models = [];

        if (make.value !== '' && make.value !== OTHER) {
            model.disabled = true;

            const response = await fetch(`${picker.dataset.modelsUrl}?make=${encodeURIComponent(make.value)}`, {
                headers: { Accept: 'application/json' },
            }).catch(() => null);

            models = response?.ok ? await response.json() : [];
        }

        showModels(keep);
    };

    make.addEventListener('change', () => {
        reveal(makeOther, make.value === OTHER);
        loadModels();

        if (make.value === OTHER) {
            makeOther.querySelector('input').focus();
        }
    });

    model.addEventListener('change', () => {
        reveal(modelOther, model.value === OTHER);
        announce();

        if (model.value === OTHER) {
            modelOther.querySelector('input').focus();
        }
    });

    // Lets other code (the VIN lookup) choose a make and model by name,
    // falling back to the typing boxes when the name is not in the list.
    picker.choose = async (makeName, modelName) => {
        const find = (select, name) => [...select.options].find((candidate) => candidate.value.toLowerCase() === String(name ?? '').toLowerCase())?.value;

        if (makeName) {
            const listed = find(make, makeName);

            make.value = listed ?? OTHER;
            reveal(makeOther, !listed);

            if (!listed) {
                makeOther.querySelector('input').value = makeName;
            }

            await loadModels();
        }

        if (modelName) {
            const listed = make.value === OTHER ? undefined : find(model, modelName);

            model.value = listed ?? OTHER;
            reveal(modelOther, !listed);

            if (!listed) {
                modelOther.querySelector('input').value = modelName;
            }

            announce();
        }
    };

    picker.isEmpty = () => make.value === '' && model.value === '';

    // The page arrives with the right options already chosen; this only
    // hides the typing boxes that are not needed and fetches model details.
    reveal(makeOther, make.value === OTHER);
    reveal(modelOther, model.value === OTHER);
    model.disabled = make.value === '';

    if (make.value !== '' && make.value !== OTHER) {
        const typed = modelOther.querySelector('input').value;

        loadModels(model.value === OTHER ? OTHER : model.dataset.chosen).then(() => {
            if (model.value === OTHER) {
                modelOther.querySelector('input').value = typed;
            }
        });
    }
});

// The rest of the vehicle form: versions for the chosen model, and filling
// the form from a VIN lookup. Everything can still be entered by hand.
const form = document.querySelector('[data-vehicle-form]');

if (form) {
    const field = (name) => form.querySelector(`[data-${name}]`);
    const picker = form.querySelector('[data-vehicle-picker]');

    let chosen = null;

    form.addEventListener('vehicle:model', (event) => {
        chosen = event.detail;

        document.getElementById('version-options').replaceChildren(
            ...(chosen?.versions ?? []).map((version) => Object.assign(document.createElement('option'), { value: version.name })),
        );

        if (chosen?.type && field('vehicle-type').value === '') {
            field('vehicle-type').value = chosen.type;
        }
    });

    field('version').addEventListener('change', () => {
        const version = chosen?.versions?.find((candidate) => candidate.name === field('version').value);

        if (version?.fuel && field('fuel').value === '') {
            field('fuel').value = version.fuel;
        }
    });

    const result = form.querySelector('[data-vin-result]');
    const lookup = form.querySelector('[data-vin-lookup]');

    const say = (message) => {
        result.textContent = message;
        result.hidden = false;
    };

    lookup.addEventListener('click', async () => {
        const vin = field('vin').value.trim();

        if (vin === '') {
            say('Type the VIN first.');
            return;
        }

        lookup.disabled = true;
        say('Looking up…');

        const response = await fetch(form.dataset.vinUrl.replace('__VIN__', encodeURIComponent(vin)), {
            headers: { Accept: 'application/json' },
        }).catch(() => null);

        lookup.disabled = false;

        const details = await response?.json().catch(() => null);

        if (!response?.ok || !details) {
            say(details?.message ?? 'The lookup did not work. Fill the details in by hand.');
            return;
        }

        // Only empty fields are filled, so nothing entered by hand is lost.
        const filled = [];

        if (picker.isEmpty() && details.make) {
            await picker.choose(details.make, details.model);
            filled.push(details.model ? 'make and model' : 'make');
        }

        const set = (name, value, label) => {
            if (value !== null && value !== undefined && field(name).value === '') {
                field(name).value = value;
                filled.push(label);
            }
        };

        set('year', details.year, 'year');
        set('version', details.version, 'engine');
        set('vehicle-type', details.vehicle_type, 'type');
        set('fuel', details.fuel_type, 'fuel');
        set('transmission', details.transmission, 'gearbox');

        say(filled.length > 0
            ? `Filled in: ${filled.join(', ')}. Check them against the vehicle.`
            : `Found ${[details.year, details.make, details.model].filter(Boolean).join(' ')}. Nothing was changed because those fields were already filled.`);
    });
}
