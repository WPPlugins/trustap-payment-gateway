const { registerPaymentMethod } = window.wc.wcBlocksRegistry;
const { getSetting } = window.wc.wcSettings;
const { decodeEntities } = window.wp.htmlEntities;
const { createElement, useState, useEffect } = window.wp.element;

const settings = getSetting('trustap_data', {});
const title = decodeEntities(settings.title || 'Credit/Debit Card with Buyer Protection');
const description = decodeEntities(
    settings.description ||
    'Trustap is a trusted third party that securely holds your money until your purchase is received.'
);
const tosUrl = settings.tos_url || 'https://www.trustap.com/terms';
const icon = settings.icon || '';

const TrustapLabel = function () {
    return createElement(
        'span',
        { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
        icon
            ? createElement('img', {
                src: icon,
                alt: title,
                style: { maxHeight: '24px' }
            })
            : null,
        title
    );
};

const TrustapContent = function (props) {
    var tosAccepted = useState(false);
    var checked = tosAccepted[0];
    var setChecked = tosAccepted[1];
    var eventRegistration = props.eventRegistration;
    var emitResponse = props.emitResponse;
    var onPaymentSetup = eventRegistration.onPaymentSetup;

    useEffect(function () {
        var unsubscribe = onPaymentSetup(function () {
            if (!checked) {
                return {
                    type: emitResponse.responseTypes.ERROR,
                    message: 'Please accept Trustap Terms of Use.'
                };
            }
            return {
                type: emitResponse.responseTypes.SUCCESS,
                meta: {
                    paymentMethodData: {
                        tos_checkbox: '1'
                    }
                }
            };
        });
        return unsubscribe;
    }, [checked, onPaymentSetup, emitResponse.responseTypes]);

    return createElement(
        'div',
        null,
        createElement('p', null, description),
        createElement(
            'label',
            { style: { display: 'flex', alignItems: 'center', gap: '6px', cursor: 'pointer' } },
            createElement('input', {
                type: 'checkbox',
                checked: checked,
                onChange: function (e) { setChecked(e.target.checked); }
            }),
            createElement(
                'span',
                null,
                'I accept the ',
                createElement(
                    'a',
                    { href: tosUrl, target: '_blank', rel: 'noopener noreferrer' },
                    'Trustap Terms of Use'
                )
            )
        )
    );
};

registerPaymentMethod({
    name: 'trustap',
    label: createElement(TrustapLabel, null),
    content: createElement(TrustapContent, null),
    edit: createElement(TrustapContent, null),
    canMakePayment: function () { return true; },
    ariaLabel: title,
    supports: {
        features: settings.supports || ['products']
    }
});
