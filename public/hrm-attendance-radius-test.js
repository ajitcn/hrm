import { googlePin } from './hrm-attendance-google-pin.js?v=2';

export function connectAttendanceRadiusTest(editor, runTest, signal) {
    const form = editor.closest('form');
    const position = editor.querySelector('[data-radius-test-position]');
    const accuracy = editor.querySelector('[data-radius-test-accuracy]');
    const run = editor.querySelector('[data-radius-test-run]');
    const output = editor.querySelector('[data-radius-test-result]');
    const messages = {
        inside: 'Passes this radius check.',
        boundary: 'Too close to the boundary for this accuracy.',
        outside: 'Outside this radius.',
    };
    const centreLatitude = form.elements.namedItem('latitude');
    const centreLongitude = form.elements.namedItem('longitude');
    const radius = form.elements.namedItem('radius_km');
    let revision = 0;

    function show(message) {
        output.textContent = message;
        output.hidden = !message;
    }

    function clear() {
        revision++;
        show('');
    }

    for (const field of [position, accuracy, centreLatitude, centreLongitude, radius]) {
        field.addEventListener('input', clear, { signal });
        field.addEventListener('change', clear, { signal });
    }
    form.addEventListener('attendance-map-centre', clear, { signal });
    run.addEventListener('click', async () => {
        const version = ++revision;
        run.disabled = true;
        try {
            const [latitude, longitude] = googlePin(position.value);
            show('Testing location…');
            const result = await runTest(editor.dataset.attendanceRadiusTest, {
                latitude: centreLatitude.value,
                longitude: centreLongitude.value,
                radius_km: radius.value,
                test_latitude: latitude,
                test_longitude: longitude,
                test_accuracy: accuracy.value,
            }, signal);
            if (!signal.aborted && revision === version) {
                show(`${messages[result.status]} Distance ${result.distance_m} m, accuracy ${result.accuracy_m} m, radius ${result.radius_m} m.`);
            }
        } catch (error) {
            if (!signal.aborted && revision === version) show(error.message);
        } finally {
            run.disabled = false;
        }
    }, { signal });

    for (const field of [position, accuracy]) {
        field.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' || event.isComposing) return;
            event.preventDefault();
            run.click();
        }, { signal });
    }
}
