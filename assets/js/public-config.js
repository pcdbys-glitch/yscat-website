// Public text settings only; never render configuration as HTML.
try {
  const response = await fetch('api/index.php?route=config', {headers:{Accept:'application/json'}});
  if (response.ok) {
    const {config={}} = await response.json();
    const path = location.pathname;
    const isHomePage = path.endsWith("/") || path.endsWith("/index.html");
    // Global SEO fields describe the homepage; keep search/detail metadata page-specific.
    if (isHomePage) {
      if (config.title) document.title=config.title;
      for (const key of ['description','keywords']) {
        const node=document.querySelector('meta[name="'+key+'"]');
        if(node && config[key]) node.content=config[key];
      }
    }
    if(config.siteName) {
      for(const brand of document.querySelectorAll('.brand')) {
        const node=[...brand.childNodes].find(n=>n.nodeType===Node.TEXT_NODE);
        if(node) node.textContent=' '+config.siteName;
      }
    }
    if(config.footer) {
      const footer=document.querySelector('.site-footer .container');
      if(footer) footer.textContent=config.footer;
    }
  }
} catch (_) {
  // Keep static defaults if the API is unavailable.
}
