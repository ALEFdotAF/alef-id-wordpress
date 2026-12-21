(function (blocks, blockEditor, components, element, i18n) {
    blocks.registerBlockType('alef/id-login', {
        edit: function (props) {
            var blockProps = blockEditor.useBlockProps();
            return element.createElement(
                'div',
                blockProps,
                element.createElement(components.TextControl, {
                    label: i18n.__('Button label', 'alef-id-login'),
                    value: props.attributes.label,
                    onChange: function (label) { props.setAttributes({ label: label }); }
                }),
                element.createElement(components.TextControl, {
                    label: i18n.__('Optional local login redirect', 'alef-id-login'),
                    help: i18n.__('External URLs are rejected.', 'alef-id-login'),
                    value: props.attributes.redirect,
                    onChange: function (redirect) { props.setAttributes({ redirect: redirect }); }
                }),
                element.createElement(
                    'button',
                    { type: 'button', className: 'alef-id-login-button', disabled: true },
                    element.createElement('span', { className: 'alef-id-login-mark', 'aria-hidden': 'true' }, 'A'),
                    element.createElement('span', null, props.attributes.label || i18n.__('Continue with ALEF', 'alef-id-login'))
                )
            );
        },
        save: function () { return null; }
    });
})(window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.element, window.wp.i18n);
