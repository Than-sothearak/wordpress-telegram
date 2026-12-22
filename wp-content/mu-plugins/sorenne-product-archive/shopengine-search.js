(() => {
    // ShopEngine offers live suggestions. Submitting the editable search widget
    // opens the matching WooCommerce product archive for complete results.
    const formSelector = '.sorenne-shopengine-archive .shopengine-search-form';
    function openResults(event, form) {
        const input = form.querySelector('input[name="s"]');
        const search = input?.value.trim();
        if (!search) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const url = new URL(window.sorenneProductSearchUrl);
        url.searchParams.set('s', search);
        url.searchParams.set('post_type', 'product');
        const category = form.querySelector('select[name="product_cat"]');
        if (category?.value && category.getClientRects().length) {
            url.searchParams.set('product_cat', category.value);
        }
        window.location.assign(url.href);
    }
    document.addEventListener('submit', event => {
        const form = event.target.closest(formSelector);
        if (form) openResults(event, form);
    }, true);
    document.addEventListener('click', event => {
        const button = event.target.closest(formSelector + ' button[type="submit"]');
        if (button) openResults(event, button.form);
    }, true);
    document.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        const input = event.target.closest(formSelector + ' input[name="s"]');
        if (input) openResults(event, input.form);
    }, true);
})();
