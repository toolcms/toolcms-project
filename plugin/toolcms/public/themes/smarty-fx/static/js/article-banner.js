(function() {
    var col9 = document.querySelector('.news.row .col-9');
    if (!col9) return;

    var wrap = document.createElement('div');
    wrap.className = 'article-top-partner';

    var link = document.createElement('a');
    link.href = '';
    link.target = '_blank';
    link.rel = 'noopener noreferrer';

    var isMobile = window.innerWidth <= 992;
    var img = document.createElement('img');
    img.src = isMobile ? '/app/template_fx/static/images/ebc-mobile.webp' : '/app/template_fx/static/images/ebc.webp';
    img.alt = 'EBC';
    img.style.cssText = 'width:100%;display:block;border-radius:.5rem;';

    link.appendChild(img);
    wrap.appendChild(link);

    col9.insertBefore(wrap, col9.firstChild);

    window.addEventListener('resize', function() {
        img.src = window.innerWidth <= 992 ? '/app/template_fx/static/images/ebc-mobile.webp' : '/app/template_fx/static/images/ebc.webp';
    });
})();
