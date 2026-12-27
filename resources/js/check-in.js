const form = document.querySelector('[data-check-in]');

if (form) {
    damageDiagram(form);
    signaturePad(form);
}

// Damage marks: tap the diagram to add one, tap a mark to take it off.
function damageDiagram(form) {
    const diagram = form.querySelector('[data-damage-diagram]');
    const layer = diagram.querySelector('[data-marks]');
    const input = form.querySelector('[data-marks-input]');

    let marks = JSON.parse(input.value || '[]');

    const draw = () => {
        layer.replaceChildren(...marks.map((mark, index) => {
            const dot = document.createElement('button');

            dot.type = 'button';
            dot.textContent = index + 1;
            dot.title = 'Remove this mark';
            dot.className = 'absolute flex size-6 -translate-x-1/2 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full bg-rust text-xs font-semibold text-white';
            dot.style.left = `${mark.x}%`;
            dot.style.top = `${mark.y}%`;
            dot.addEventListener('click', (event) => {
                event.stopPropagation();
                marks.splice(index, 1);
                draw();
            });

            return dot;
        }));

        input.value = JSON.stringify(marks);
    };

    diagram.addEventListener('click', (event) => {
        const box = diagram.getBoundingClientRect();

        marks.push({
            x: Math.round(((event.clientX - box.left) / box.width) * 1000) / 10,
            y: Math.round(((event.clientY - box.top) / box.height) * 1000) / 10,
        });

        draw();
    });

    draw();
}

// Signature: drawn with a finger, stylus or mouse and sent as a PNG.
function signaturePad(form) {
    const canvas = form.querySelector('[data-signature-pad]');
    const input = form.querySelector('[data-signature-input]');
    const context = canvas.getContext('2d');

    let drawing = false;
    let signed = false;

    const resize = () => {
        const ratio = window.devicePixelRatio || 1;

        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        context.scale(ratio, ratio);
        context.lineWidth = 2;
        context.lineCap = 'round';
        context.strokeStyle = '#17212b';
        signed = false;
    };

    const point = (event) => {
        const box = canvas.getBoundingClientRect();

        return [event.clientX - box.left, event.clientY - box.top];
    };

    canvas.addEventListener('pointerdown', (event) => {
        drawing = true;
        signed = true;
        canvas.setPointerCapture(event.pointerId);
        context.beginPath();
        context.moveTo(...point(event));
    });

    canvas.addEventListener('pointermove', (event) => {
        if (drawing) {
            context.lineTo(...point(event));
            context.stroke();
        }
    });

    canvas.addEventListener('pointerup', () => {
        drawing = false;
    });

    form.querySelector('[data-signature-clear]').addEventListener('click', resize);

    form.addEventListener('submit', () => {
        input.value = signed ? canvas.toDataURL('image/png') : '';
    });

    resize();
}
