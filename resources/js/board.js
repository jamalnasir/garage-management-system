const board = document.querySelector('[data-board]');

if (board) {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    let dragged = null;

    const refreshCounts = () => {
        board.querySelectorAll('[data-status]').forEach((column) => {
            const count = column.querySelectorAll('[data-job]').length;

            column.querySelector('[data-count]').textContent = count;
            column.querySelector('[data-empty]').hidden = count > 0;
        });
    };

    board.addEventListener('dragstart', (event) => {
        dragged = event.target.closest('[data-job][draggable="true"]');

        if (dragged) {
            event.dataTransfer.effectAllowed = 'move';
            dragged.classList.add('is-dragging');
        }
    });

    board.addEventListener('dragend', () => {
        dragged?.classList.remove('is-dragging');
        dragged = null;

        board.querySelectorAll('.is-target').forEach((column) => column.classList.remove('is-target'));
    });

    board.querySelectorAll('[data-status]').forEach((column) => {
        column.addEventListener('dragover', (event) => {
            if (dragged) {
                event.preventDefault();
                column.classList.add('is-target');
            }
        });

        column.addEventListener('dragleave', (event) => {
            if (!column.contains(event.relatedTarget)) {
                column.classList.remove('is-target');
            }
        });

        column.addEventListener('drop', async (event) => {
            event.preventDefault();

            const tile = dragged;
            const origin = tile?.closest('[data-status]');

            if (!tile || origin === column) {
                return;
            }

            column.querySelector('[data-tiles]').append(tile);
            refreshCounts();

            const response = await fetch(tile.dataset.url, {
                method: 'PATCH',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify({ status: column.dataset.status }),
            }).catch(() => null);

            if (!response?.ok) {
                origin.querySelector('[data-tiles]').append(tile);
                refreshCounts();
                const reason = await response?.json().catch(() => null);

                window.alert(reason?.message ?? 'The job could not be moved. Reload the page and try again.');
            }
        });
    });
}
