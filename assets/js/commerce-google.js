/** A consent-first Google rating badge, without Pro review rendering. */
(function () {
    'use strict';

    let sdk = null;
    let serial = 0;
    const bound = new WeakSet();

    function library(config) {
        if (window.google && window.google.maps && window.google.maps.importLibrary) {
            return window.google.maps.importLibrary('places');
        }
        if (!sdk) {
            sdk = new Promise(function (resolve, reject) {
                const script = document.createElement('script');
                const callback = 'arnsmesuCommerceGoogleReady' + (++serial);
                const timer = window.setTimeout(function () {
                    delete window[callback];
                    script.remove();
                    reject(new Error('Google SDK timeout'));
                }, 20000);
                window[callback] = function () {
                    window.clearTimeout(timer);
                    delete window[callback];
                    resolve();
                };
                script.onerror = function () {
                    window.clearTimeout(timer);
                    delete window[callback];
                    script.remove();
                    reject(new Error('Google SDK unavailable'));
                };
                const url = new URL('https://maps.googleapis.com/maps/api/js');
                url.searchParams.set('key', config.key);
                url.searchParams.set('libraries', 'places');
                url.searchParams.set('loading', 'async');
                url.searchParams.set('v', 'weekly');
                url.searchParams.set('language', config.locale);
                url.searchParams.set('callback', callback);
                script.src = url.href;
                script.async = true;
                const nonce = document.querySelector('script[nonce]');
                if (nonce) script.nonce = nonce.nonce;
                document.head.appendChild(script);
            }).catch(function (error) {
                sdk = null;
                throw error;
            });
        }
        return sdk.then(() => window.google.maps.importLibrary('places'));
    }

    function text(tag, value) {
        const element = document.createElement(tag);
        element.textContent = typeof value === 'string' ? value : String(value || '');
        return element;
    }

    function link(label, value) {
        let url;
        try {
            url = new URL(value);
            if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password) return null;
        } catch (error) {
            return null;
        }
        const element = text('a', label);
        element.href = url.href;
        element.target = '_blank';
        element.rel = 'noopener noreferrer';
        return element;
    }

    // Keep the score and denominator in logical order inside an RTL page.
    function ratingParagraph(value) {
        const paragraph = document.createElement('p');
        const score = text('bdi', value);
        score.dir = 'ltr';
        paragraph.appendChild(score);
        return paragraph;
    }

    function number(value, locale, options) {
        try {
            return new Intl.NumberFormat(locale, options).format(value);
        } catch (error) {
            return new Intl.NumberFormat(undefined, options).format(value);
        }
    }

    function render(result, place, config) {
        result.replaceChildren();
        if (place.displayName) result.appendChild(text('h3', place.displayName));
        const hasRating = Number.isFinite(place.rating) && place.rating > 0 && place.rating <= 5;
        const count = Number.isFinite(place.userRatingCount) && place.userRatingCount >= 0;
        if (hasRating && count) {
            result.appendChild(ratingParagraph(config.i18n.rating
                .replace('%rating%', number(place.rating, config.locale, { maximumFractionDigits: 1 }))
                .replace('%count%', number(place.userRatingCount, config.locale, { maximumFractionDigits: 0 }))));
        } else {
            result.appendChild(text('p', config.i18n.no_rating));
        }
        const source = link(config.i18n.source, place.googleMapsURI);
        if (source) result.appendChild(source);
        (Array.isArray(place.attributions) ? place.attributions : []).forEach(function (provider) {
            if (!provider.provider) return;
            result.appendChild(link(provider.provider, provider.providerURI) || text('span', provider.provider));
        });
    }

    function bind(root) {
        root.querySelectorAll('.arnsmesu-commerce-google[data-google-config]').forEach(function (box) {
            if (bound.has(box)) return;
            let config;
            try {
                config = JSON.parse(box.getAttribute('data-google-config'));
            } catch (error) {
                return;
            }
            if (!config || !config.key || !config.place || !config.i18n) return;
            bound.add(box);
            const button = box.querySelector('[data-google-load]');
            const state = box.querySelector('[data-google-state]');
            const result = box.querySelector('[data-google-result]');
            button.addEventListener('click', async function () {
                button.disabled = true;
                state.textContent = config.i18n.loading;
                try {
                    const { Place } = await library(config);
                    const place = new Place({ id: config.place });
                    await place.fetchFields({ fields: ['displayName', 'rating', 'userRatingCount', 'googleMapsURI', 'attributions'] });
                    if (!box.isConnected) return;
                    render(result, place, config);
                    box.querySelector('[data-google-brand]').hidden = false;
                    box.querySelector('[data-google-prompt]').hidden = true;
                    button.hidden = true;
                    state.textContent = '';
                } catch (error) {
                    state.textContent = config.i18n.failed;
                    button.textContent = config.i18n.retry;
                } finally {
                    button.disabled = false;
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => bind(document), { once: true });
    } else {
        bind(document);
    }
    document.addEventListener('arnsmesu:content', event => {
        if (event.detail && event.detail.root) bind(event.detail.root);
    });
}());
