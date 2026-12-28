function currentPosition() {
    if (!window.isSecureContext || !navigator.geolocation) {
        return Promise.reject(new Error('Location access requires a supported browser and a secure connection.'));
    }

    return new Promise((resolve, reject) => {
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => resolve(coords),
            ({ code }) => reject(new Error({
                1: 'Location permission is blocked. Allow it in your browser settings and try again.',
                2: 'Your device could not find its location. Check your device location settings and try again.',
                3: 'The location check timed out. Try again from an area with a better signal.',
            }[code] ?? 'Your location could not be read. Try again.')),
            { enableHighAccuracy: true, maximumAge: 0, timeout: 12000 },
        );
    });
}

function selectedAttendanceRadius(form) {
    const select = form.elements.namedItem('work_branch_id');
    return select
        ? select.selectedOptions[0]?.dataset.attendanceRadius
        : form.dataset.attendanceLocation;
}

export async function attachAttendanceLocation(form, body) {
    if (!form.hasAttribute('data-attendance-location')) return;
    if (!selectedAttendanceRadius(form) && !form.dataset.personalLocationRequired) return;

    const status = form.querySelector('[data-attendance-location-status]');
    status.hidden = false;
    status.textContent = 'Checking your location…';
    try {
        const { latitude, longitude, accuracy } = await currentPosition();
        body.set('location_latitude', latitude.toString());
        body.set('location_longitude', longitude.toString());
        body.set('location_accuracy_m', accuracy.toString());
    } finally {
        status.textContent = '';
        status.hidden = true;
    }
}

document.addEventListener('change', (event) => {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement) || select.name !== 'work_branch_id'
        || !select.form?.hasAttribute('data-attendance-location')) return;

    const hint = select.form.querySelector('[data-attendance-branch-hint]');
    if (!hint) return;

    const radius = selectedAttendanceRadius(select.form);
    hint.textContent = radius
        ? `Location required within ${radius} km of the selected branch.`
        : 'This branch does not require a location check.';
});

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-use-location-centre]');
    if (!button || button.disabled) return;

    const form = button.form;
    const status = form.querySelector('[data-location-centre-status]');
    button.disabled = true;
    status.textContent = 'Reading your location…';
    try {
        const { latitude, longitude, accuracy } = await currentPosition();
        form.elements.namedItem('latitude').value = latitude.toFixed(6);
        form.elements.namedItem('longitude').value = longitude.toFixed(6);
        form.dispatchEvent(new Event('attendance-map-centre'));
        status.textContent = 'Pin placed (reported accuracy ' + Math.ceil(accuracy) + ' m). Check the position on the map.';
    } catch (error) {
        status.textContent = error.message;
    } finally {
        button.disabled = false;
    }
});
