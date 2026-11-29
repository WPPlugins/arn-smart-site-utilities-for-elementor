(function () {
    'use strict';

    function mount(root) {
        root.querySelectorAll('template[data-arnsmesu-badge-gallery], template[data-arnsmesu-badge-loop]').forEach(function (template) {
            const product = template.closest('.product');
            if (!product) {
                return;
            }
            const isLoop = template.hasAttribute('data-arnsmesu-badge-loop');
            let target = product.querySelector(isLoop ? '.arnsmesu-commerce-badge-image' : '.woocommerce-product-gallery');
            if (isLoop && !target) {
                const image = product.querySelector('a.woocommerce-LoopProduct-link > img, a.woocommerce-loop-product__link > img');
                if (image) {
                    target = document.createElement('span');
                    target.className = 'arnsmesu-commerce-badge-image';
                    image.parentNode.insertBefore(target, image);
                    target.appendChild(image);
                }
            }
            if (!target) {
                return;
            }
            const content = template.content.cloneNode(true);
            if (content.querySelector('[data-kind="sale"], [data-kind="discount_percent"], [data-kind="discount_amount"]')) {
                const selector = isLoop ? '.onsale' : ':scope > .onsale, .woocommerce-product-gallery > .onsale';
                product.querySelectorAll(selector).forEach(node => node.remove());
            }
            if (!isLoop) target.classList.add('arnsmesu-commerce-badge-gallery');
            target.appendChild(content);
            template.remove();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => mount(document), { once: true });
    } else {
        mount(document);
    }
    document.addEventListener('arnsmesu:commerce-content', event => mount(event.target));
}());
