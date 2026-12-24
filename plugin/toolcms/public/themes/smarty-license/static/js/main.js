// ============================================================
// main.js
// ============================================================
document.addEventListener('DOMContentLoaded', function() {
// ============================================================
// 0. 搜索表单：直接跳到 /search/{关键词}/（不经过 ?keyword= 中转）
// ============================================================
    function searchUrl(keyword) {
        return '/search/' + encodeURIComponent(keyword.trim()) + '/';
    }
    function bindSearchForm(form) {
        if (!form || form.getAttribute('data-search-bound') === '1') return;
        form.setAttribute('data-search-bound', '1');
        form.addEventListener('submit', function(e) {
            var input = form.querySelector('input[name="keyword"]');
            var kw = input ? input.value.trim() : '';
            if (!kw) {
                e.preventDefault();
                return;
            }
            e.preventDefault();
            window.location.href = searchUrl(kw);
        });
    }
    var searchForms = document.querySelectorAll('form[data-search], form[action="/search"], form[action="/search/"]');
    for (var i = 0; i < searchForms.length; i++) {
        bindSearchForm(searchForms[i]);
    }
// ============================================================
// 1. 搜索切换
// ============================================================
    var searchToggle = document.querySelector('.search-toggle');
    var searchBox = document.querySelector('.search-box');
    var searchInput = searchBox && searchBox.querySelector('input[name="keyword"]');
    var isOpen = false;
    if (searchToggle && searchBox && searchInput) {
        function doSearch(keyword) {
            var kw = keyword.trim();
            if (!kw) return;
            // 搜索走干净地址 /search/{关键词}/（根域名模式）
            window.location.href = searchUrl(kw);
        }
        searchToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            isOpen = !isOpen;
            searchBox.style.display = isOpen ? 'block' : '';
            searchBox.classList.toggle('scale-y-100', isOpen);
            searchBox.classList.toggle('opacity-100', isOpen);
            searchBox.classList.toggle('scale-y-0', !isOpen);
            searchBox.classList.toggle('opacity-0', !isOpen);
            if (isOpen) setTimeout(function() { searchInput.focus(); }, 150);
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && isOpen) {
                isOpen = false;
                searchBox.style.display = '';
                searchBox.classList.remove('scale-y-100', 'opacity-100');
                searchBox.classList.add('scale-y-0', 'opacity-0');
                searchInput.blur();
            }
        });
        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                doSearch(this.value);
            }
        });
    }
// ============================================================
// 2. 主题切换
// ============================================================
    var themeToggle = document.querySelector('.theme-toggle');
    var lightIcon = document.querySelector('.theme-toggle-light-icon');
    var darkIcon = document.querySelector('.theme-toggle-dark-icon');
    if (themeToggle) {
        function getTheme() {
            var stored = localStorage.getItem('color-theme');
            if (stored) return stored;
            return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }
        function setTheme(theme) {
            var isDark = theme === 'dark';
            document.documentElement.classList.toggle('dark', isDark);
            localStorage.setItem('color-theme', theme);
            if (lightIcon && darkIcon) {
                lightIcon.style.display = isDark ? 'none' : 'block';
                darkIcon.style.display = isDark ? 'block' : 'none';
            }
        }
        setTheme(getTheme());
        themeToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            setTheme(getTheme() === 'dark' ? 'light' : 'dark');
        });
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function(e) {
            if (!localStorage.getItem('color-theme')) {
                setTheme(e.matches ? 'dark' : 'light');
            }
        });
    }
// ============================================================
// 3. 回到顶部
// ============================================================
    var backBtn = document.getElementById('backToTop');
    if (backBtn) {
        var visible = false;
        backBtn.style.display = 'none';
        window.addEventListener('scroll', function() {
            var shouldShow = window.scrollY > 300;
            if (shouldShow !== visible) {
                visible = shouldShow;
                backBtn.style.display = shouldShow ? 'flex' : 'none';
                backBtn.classList.toggle('hidden', !shouldShow);
            }
        }, { passive: true });
        backBtn.addEventListener('click', function(e) {
            e.preventDefault();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }
// ============================================================
// 4. 移动端菜单
// ============================================================
    var menuBtn = document.querySelector('.mobile-menu-toggle');
    var closeBtn = document.querySelector('.mobile-menu-close');
    var nav = document.querySelector('.top-nav');
    var body = document.body;
    var menuOpen = false;
    if (menuBtn && nav && closeBtn) {
        function toggleMenu(open) {
            menuOpen = (open !== undefined) ? open : !menuOpen;
            nav.classList.toggle('-translate-x-full', !menuOpen);
            nav.classList.toggle('translate-x-0', menuOpen);
            menuBtn.classList.toggle('hidden', menuOpen);
            closeBtn.classList.toggle('hidden', !menuOpen);
            body.classList.toggle('overflow-hidden', menuOpen);
        }
        menuBtn.addEventListener('click', function(e) { e.stopPropagation(); toggleMenu(true); });
        closeBtn.addEventListener('click', function(e) { e.stopPropagation(); toggleMenu(false); });
        nav.querySelectorAll('a').forEach(function(link) {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 768) setTimeout(function() { toggleMenu(false); }, 300);
            });
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && menuOpen) toggleMenu(false);
        });
        var resizeTimer;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function() {
                if (window.innerWidth > 768 && menuOpen) toggleMenu(false);
            }, 200);
        });
    }
// ============================================================
// 5. 子菜单切换（移动端）
// ============================================================
    document.querySelectorAll('.submenu-trigger').forEach(function(trigger) {
        trigger.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var sub = this.closest('li').querySelector('.submenu');
            if (sub) {
                var isHidden = sub.classList.contains('hidden');
                document.querySelectorAll('.submenu:not(.hidden)').forEach(function(m) {
                    if (m !== sub) m.classList.add('hidden');
                });
                sub.classList.toggle('hidden', !isHidden);
                var arrow = this.querySelector('svg');
                if (arrow) arrow.style.transform = isHidden ? 'rotate(180deg)' : 'rotate(0deg)';
            }
        });
    });
// ============================================================
// 6. 键盘快捷键
// ============================================================
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.shiftKey && e.key === 'F') {
            e.preventDefault();
            var st = document.querySelector('.search-toggle');
            if (st) st.click();
        }
        if (e.altKey && e.key === 't') {
            e.preventDefault();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });
});

// ============================================================
// 轮播图初始化（延迟到页面完全加载后执行，避免强制重排）
// ============================================================
window.addEventListener('load', function() {
    var carouselEl = document.querySelector('.hero-carousel');
    if (!carouselEl) return;

    function initSplide() {
        var splide = new Splide('.hero-carousel', {
            type: 'fade',
            autoplay: true,
            interval: 5000,
            pauseOnHover: true,
            pauseOnFocus: true,
            arrows: true,
            pagination: true,
            speed: 800,
            easing: 'cubic-bezier(0.25, 1, 0.5, 1)',
            rewind: true,
            rewindSpeed: 400,
            breakpoints: {
                768: { arrows: true, pagination: true },
                480: { arrows: true, interval: 4000 }
            }
        });
        splide.mount();

        var prevArrow = document.querySelector('.splide__arrow--prev');
        var nextArrow = document.querySelector('.splide__arrow--next');
        var arrowSVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40" width="40" height="40" focusable="false"><path d="m15.5 0.932-4.3 4.38 14.5 14.6-14.5 14.5 4.3 4.4 14.6-14.6 4.4-4.3-4.4-4.4-14.6-14.6z"></path></svg>';
        if (prevArrow) { prevArrow.innerHTML = arrowSVG; prevArrow.setAttribute('aria-label', '上一张'); }
        if (nextArrow) { nextArrow.innerHTML = arrowSVG; nextArrow.setAttribute('aria-label', '下一张'); }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'ArrowLeft') splide.go('<');
            else if (e.key === 'ArrowRight') splide.go('>');
        });

        var touchStartX = 0;
        carouselEl.addEventListener('touchstart', function(e) {
            touchStartX = e.changedTouches[0].screenX;
        }, { passive: true });
        carouselEl.addEventListener('touchend', function(e) {
            var diff = touchStartX - e.changedTouches[0].screenX;
            if (Math.abs(diff) > 50) splide.go(diff > 0 ? '>' : '<');
        }, { passive: true });

        carouselEl.addEventListener('mouseenter', function() { splide.options.autoplay = false; });
        carouselEl.addEventListener('mouseleave', function() { splide.options.autoplay = true; });

        document.addEventListener('visibilitychange', function() {
            splide.options.autoplay = !document.hidden;
        });
    }

    if (typeof Splide !== 'undefined') {
        initSplide();
    } else {
        var checkSplide = setInterval(function() {
            if (typeof Splide !== 'undefined') {
                clearInterval(checkSplide);
                initSplide();
            }
        }, 100);
        setTimeout(function() { clearInterval(checkSplide); }, 5000);
    }
});

// ============================================================
// 导出
// ============================================================
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        initBackToTop: initBackToTop,
        initThemeToggle: initThemeToggle,
        initSearchToggle: initSearchToggle,
        initMobileMenu: initMobileMenu,
        initSubmenuToggle: initSubmenuToggle,
        initHeroCarousel: initHeroCarousel,
        initLazyLoad: initLazyLoad,
        initReadingProgress: initReadingProgress
    };
}