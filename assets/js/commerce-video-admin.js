/* global wp */
(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-arnsmesu-video-picker]');
        if (!button || !window.wp || !wp.media) {
            return;
        }
        const input = document.getElementById('arnsmesu_commerce_video');
        const frame = wp.media({ title: button.textContent, library: { type: 'video' }, multiple: false });
        frame.on('open', function () {
            const id = Number(input.value);
            if (id > 0) frame.state().get('selection').add(wp.media.attachment(id));
        });
        frame.on('select', function () {
            input.value = String(frame.state().get('selection').first().id);
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        frame.open();
    });
}());
