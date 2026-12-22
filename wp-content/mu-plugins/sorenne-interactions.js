(() => {
  const page = document.querySelector('.sorenne-page');
  const searchLink = document.querySelector('.sorenne-search a');
  const bagLink = document.querySelector('.sorenne-bag a');
  if (!page || !page.querySelector('.sorenne-product')) {
    for (const [link, action] of [[searchLink, 'search'], [bagLink, 'bag']]) {
      if (link && link.hash === '#shop') link.addEventListener('click', event => {
        event.preventDefault();
        window.location.assign('/?sorenne=' + action + '#shop');
      });
    }
    return;
  }
  const products = Array.from(page.querySelectorAll('.sorenne-product')).map(card => ({
    card,
    id: card.id,
    name: card.querySelector('.sorenne-product-name .elementor-heading-title').textContent.trim(),
    price: Number(card.querySelector('.sorenne-product-price').textContent.replace(/[^0-9.]/g, '')),
    image: card.querySelector('img'),
    categories: Array.from(card.classList).filter(name => name.startsWith('sorenne-category-')).map(name => name.slice('sorenne-category-'.length))
  }));
  const shop = page.querySelector('#shop');
  const shopTitle = shop.querySelector('.sorenne-shop-title .elementor-heading-title');
  const story = page.querySelector('#story');
  const cash = price => '€' + price.toLocaleString('en-US');
  let bag = {};
  try { bag = JSON.parse(sessionStorage.getItem('sorenne-bag') || '{}') || {}; } catch (_) { bag = {}; }
  const node = (tag, className, value) => {
    const item = document.createElement(tag);
    if (className) item.className = className;
    if (value !== undefined) item.textContent = value;
    return item;
  };
  const button = (label, className, click) => {
    const item = node('button', className, label);
    item.type = 'button';
    item.addEventListener('click', click);
    return item;
  };
  let activeDialog = null;
  let previousFocus = null;
  function dialog(title, build) {
    if (activeDialog) {
      activeDialog.remove();
      activeDialog = null;
    } else {
      previousFocus = document.activeElement;
    }
    const d = node('dialog', 'sorenne-dialog');
    const head = node('div', 'sorenne-dialog-head');
    const heading = node('h2', '', title);
    heading.id = 'sorenne-dialog-title';
    d.setAttribute('aria-labelledby', heading.id);
    const close = button('×', 'sorenne-close', () => d.close());
    close.setAttribute('aria-label', 'Close');
    head.append(heading, close);
    d.append(head);
    build(d);
    d.addEventListener('close', () => {
      d.remove();
      activeDialog = null;
      if (previousFocus instanceof HTMLElement) previousFocus.focus();
    });
    d.addEventListener('click', event => {
      const rect = d.getBoundingClientRect();
      if (event.target === d && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) d.close();
    });
    document.body.append(d);
    activeDialog = d;
    d.showModal();
    return d;
  }
  function imageCopy(product, className='') {
    const img = node('img', className);
    img.src = product.image.currentSrc || product.image.src;
    img.alt = product.image.alt;
    return img;
  }
  function filter(category, scroll=true) {
    for (const product of products) product.card.hidden = category !== 'all' && !product.categories.includes(category);
    shopTitle.textContent = category === 'all' ? 'The new essentials' : category.charAt(0).toUpperCase() + category.slice(1);
    if (scroll) shop.scrollIntoView({behavior:'smooth'});
  }
  function updateBagCount() {
    const count = products.reduce((sum, product) => sum + (Number(bag[product.id]) || 0), 0);
    const text = bagLink && bagLink.querySelector('.elementor-button-text');
    if (bagLink && bagLink.hash === '#shop') {
      if (text) text.textContent = `Bag (${count})`;
      bagLink.setAttribute('aria-label', `Bag, ${count} items`);
    }
    try { sessionStorage.setItem('sorenne-bag', JSON.stringify(bag)); } catch (_) {}
  }
  function showProduct(product) {
    dialog(product.name, d => {
      d.append(imageCopy(product,'sorenne-dialog-detail-image'), node('p','',cash(product.price)), button('Add to bag','sorenne-dialog-action', () => {
        bag[product.id] = (Number(bag[product.id]) || 0) + 1;
        updateBagCount();
        showBag();
      }));
    });
  }
  function showBag() {
    dialog('Your bag', d => {
      const list = node('div');
      const total = node('p','sorenne-bag-total');
      const note = node('p','','This collection is a preview. Online checkout is not connected.');
      const render = () => {
        list.replaceChildren();
        let sum = 0;
        for (const product of products) {
          const qty = Number(bag[product.id]) || 0;
          if (qty <= 0) continue;
          sum += qty * product.price;
          const row = node('div','sorenne-dialog-row');
          row.append(imageCopy(product),node('span','',`${product.name} × ${qty}`),button('Remove','',() => {
            bag[product.id] = Math.max(0, qty - 1);
            updateBagCount();
            render();
          }));
          list.append(row);
        }
        if (!sum) list.append(node('p','','Your bag is empty.'));
        total.textContent = sum ? `Total: ${cash(sum)}` : '';
        note.hidden = !sum;
      };
      d.append(list,total,note);
      render();
    });
  }
  function showSearch() {
    const d = dialog('Search', d => {
      const input = node('input');
      input.type = 'search';
      input.placeholder = 'Search the collection';
      input.setAttribute('aria-label', 'Search the collection');
      const list = node('div');
      const render = () => {
        const query = input.value.toLowerCase().trim();
        list.replaceChildren();
        const matches = products.filter(product => [product.name,...product.categories].join(' ').toLowerCase().includes(query));
        if (!matches.length) list.append(node('p','','No matching pieces.'));
        for (const product of matches) {
          const row = node('div','sorenne-dialog-row');
          row.append(imageCopy(product), node('span','',`${product.name} · ${cash(product.price)}`), button('View','',() => showProduct(product)));
          list.append(row);
        }
      };
      input.addEventListener('input',render);
      d.append(input,list);
      render();
    });
    d.querySelector('input').focus();
  }
  function intercept(link, callback) {
    if (link) link.addEventListener('click', event => { event.preventDefault(); callback(); });
  }
  for (const product of products) for (const link of product.card.querySelectorAll('a')) intercept(link, () => showProduct(product));
  for (const category of page.querySelectorAll('.sorenne-category-card')) {
    for (const link of category.querySelectorAll('a')) intercept(link, () => filter(category.id));
  }
  for (const link of document.querySelectorAll('.sorenne-footer a[href$="#tailoring"],.sorenne-footer a[href$="#accessories"]')) {
    intercept(link, () => filter(link.hash.slice(1)));
  }
  for (const link of document.querySelectorAll('.sorenne-main-nav a[href$="#shop"], .sorenne-footer a[href$="#shop"]')) {
    link.addEventListener('click', () => filter('all',false));
  }
  const viewAll = page.querySelector('.sorenne-view-all a');
  if (viewAll && viewAll.hash === '#shop') intercept(viewAll, () => filter('all', false));
  if (searchLink && searchLink.hash === '#shop') intercept(searchLink, showSearch);
  if (bagLink && bagLink.hash === '#shop') intercept(bagLink, showBag);
  if (story) {
    story.classList.add('is-enhanced');
    intercept(page.querySelector('.sorenne-story-open a'), () => dialog('Form follows feeling.', d => {
      const content = story.querySelector('.sorenne-story-copy').textContent.trim();
      d.append(node('p','',content));
    }));
  }
  const formSubmit = page.querySelector('.sorenne-newsletter-form button[type="submit"]');
  if (formSubmit) formSubmit.setAttribute('aria-label','Join newsletter');
  updateBagCount();
  const action = new URLSearchParams(location.search).get('sorenne');
  if (action === 'search') showSearch();
  if (action === 'bag') showBag();
})();
