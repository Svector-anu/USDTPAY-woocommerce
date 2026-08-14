/**
 * DSPay payment method for WooCommerce Blocks checkout.
 */
(function () {
    const settings = window.wc.wcSettings.getSetting('dspay_data', {});
    const label = window.wp.htmlEntities.decodeEntities(settings.title || 'DSPay');
    const description = window.wp.htmlEntities.decodeEntities(settings.description || '');
    const icon = settings.icon || '';

    const el = window.wp.element.createElement;

    const Content = function () {
        return el('div', {}, description);
    };

    let labelElement;
    if (icon) {
        labelElement = el(
            'span',
            { style: { display: 'flex', alignItems: 'center', gap: '10px' } },
            el('img', { src: icon, alt: label, style: { maxHeight: '28px', width: 'auto' } }),
            label
        );
    } else {
        labelElement = label;
    }

    const Block_Gateway = {
        name: 'dspay',
        label: labelElement,
        content: Object(window.wp.element.createElement)(Content, null),
        edit: Object(window.wp.element.createElement)(Content, null),
        canMakePayment: function () {
            return true;
        },
        ariaLabel: label,
        supports: {
            features: settings.supports || ['products'],
        },
    };

    window.wc.wcBlocksRegistry.registerPaymentMethod(Block_Gateway);
})();
