/**
 * template_x 前端脚本（干净版 v2）
 * 已移除原主题 x.js 的版权检测 / 清空 body 逻辑。
 * 保留：配色切换、复制链接（含 toast 反馈）、分享、回到顶部、开屏移除、移动端菜单/搜索。
 */
(function () {
  'use strict';

  var html = document.documentElement;
  var STORE = 'x-scheme';

  /* ---------- 配色 ---------- */
  function resolveScheme(v) {
    if (v === 'system') {
      try { return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; }
      catch (e) { return 'dark'; }
    }
    return (v === 'dim' || v === 'light') ? v : 'dark';
  }
  function applyScheme(v) {
    html.setAttribute('data-preference', v);
    html.setAttribute('data-theme', resolveScheme(v));
    try { localStorage.setItem(STORE, v); } catch (e) {}
  }
  (function () {
    var pref = html.getAttribute('data-preference') || 'dark';
    try {
      var saved = localStorage.getItem(STORE);
      if (saved) pref = saved;
    } catch (e) {}
    html.setAttribute('data-theme', resolveScheme(pref));
  })();

  /* ---------- toast（用 .is-show 类，匹配 x.css） ---------- */
  function toast(msg) {
    var box = document.querySelector('[data-x-toast]');
    if (!box) { return; }
    box.textContent = msg;
    box.hidden = false;
    box.classList.add('is-show');
    clearTimeout(box._t);
    box._t = setTimeout(function () {
      box.classList.remove('is-show');
      setTimeout(function () { box.hidden = true; }, 250);
    }, 1800);
  }

  /* ---------- 复制 ---------- */
  function fallbackCopy(text, onSuccess) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    ta.setAttribute('readonly', '');
    document.body.appendChild(ta);
    ta.select();
    ta.setSelectionRange(0, ta.value.length);
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    document.body.removeChild(ta);
    if (ok) { onSuccess(); } else { toast('复制失败，请手动复制'); }
  }
  function copyText(text, btn) {
    function onSuccess() {
      toast('链接已复制');
      if (btn) {
        btn.classList.add('is-copied');
        setTimeout(function () { btn.classList.remove('is-copied'); }, 1200);
      }
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(onSuccess).catch(function () {
        fallbackCopy(text, onSuccess);
      });
    } else {
      fallbackCopy(text, onSuccess);
    }
  }

  /* ---------- 回到顶部 ---------- */
  function bindTopBtn() {
    var btn = document.querySelector('[data-x-top]');
    if (!btn) return;
    function update() {
      var show = window.pageYOffset > 400;
      btn.style.display = show ? 'grid' : 'none';
    }
    window.addEventListener('scroll', update, { passive: true });
    update();
    btn.addEventListener('click', function () {
      try { window.scrollTo({ top: 0, behavior: 'smooth' }); }
      catch (e) { window.scrollTo(0, 0); }
    });
  }

  /* ---------- 主题切换 ---------- */
  function bindThemeBtn() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('[data-x-theme]') : null;
      if (!btn) return;
      var cur = html.getAttribute('data-preference') || 'dark';
      var next = cur === 'dark' ? 'light' : (cur === 'light' ? 'dim' : 'dark');
      applyScheme(next);
    });
  }

  /* ---------- 复制链接按钮 ---------- */
  function bindCopyBtn() {
    document.addEventListener('click', function (e) {
      var el = e.target.closest ? e.target.closest('[data-x-copy]') : null;
      if (!el) return;
      var text = el.getAttribute('data-x-copy');
      if (!text) return;
      copyText(text, el);
    });
  }

  /* ---------- 分享 ---------- */
  function bindShareBtn() {
    document.addEventListener('click', function (e) {
      var el = e.target.closest ? e.target.closest('[data-x-share]') : null;
      if (!el) return;
      var text = el.getAttribute('data-x-copy') || window.location.href;
      var title = el.getAttribute('data-x-title') || document.title;
      if (navigator.share) {
        navigator.share({ title: title, url: text }).catch(function () {});
      } else {
        copyText(text, el);
      }
    });
  }

  /* ---------- 开屏移除 ---------- */
  function removeSplash() {
    var sp = document.querySelector('.x-splash');
    if (sp) sp.style.display = 'none';
  }
  try {
    if (sessionStorage.getItem('x-splash-seen')) {
      removeSplash();
    } else {
      sessionStorage.setItem('x-splash-seen', '1');
      window.setTimeout(removeSplash, 600);
    }
  } catch (e) {
    window.setTimeout(removeSplash, 600);
  }
  window.addEventListener('load', function () { window.setTimeout(removeSplash, 300); });

  /* ---------- 移动端菜单/搜索 ---------- */
  function bindSheet() {
    var backdrop = document.querySelector('[data-x-backdrop]');
    var sheetPanel = document.querySelector('[data-x-sheet-panel="search"]');
    var leftNav = document.querySelector('.x-left');
    var menuBtn = document.querySelector('[data-x-menu]');
    var searchBtn = document.querySelector('[data-x-sheet="search"]');
    var closeBtn = document.querySelector('[data-x-sheet-close]');

    function openSearch() {
      if (!sheetPanel) return;
      sheetPanel.hidden = false;
      if (backdrop) backdrop.hidden = false;
    }
    function closeSearch() {
      if (!sheetPanel) return;
      sheetPanel.hidden = true;
      if (backdrop) backdrop.hidden = true;
    }
    function openMenu() {
      if (!leftNav) return;
      leftNav.classList.add('is-open');
      if (backdrop) backdrop.hidden = false;
    }
    function closeMenu() {
      if (!leftNav) return;
      leftNav.classList.remove('is-open');
      if (backdrop) backdrop.hidden = true;
    }
    if (menuBtn) menuBtn.addEventListener('click', function () {
      if (leftNav && leftNav.classList.contains('is-open')) closeMenu(); else openMenu();
    });
    if (searchBtn) searchBtn.addEventListener('click', openSearch);
    if (closeBtn) closeBtn.addEventListener('click', closeSearch);
    if (backdrop) backdrop.addEventListener('click', function () { closeSearch(); closeMenu(); });
  }

  /* ---------- 启动 ---------- */
  function boot() {
    bindThemeBtn();
    bindCopyBtn();
    bindShareBtn();
    bindTopBtn();
    bindSheet();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();