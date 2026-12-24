/**
 * 极致·X 时间线主题 —— 首屏脚本
 * 必须同步加载在 <head> 里：配色与开屏是否显示要在第一次绘制前定下来，否则会闪白/闪内容。
 */
(function () {
  var html = document.documentElement;
  var STORE = 'x-scheme';

  var pref = html.getAttribute('data-preference') || 'dark';
  var allow = html.getAttribute('data-switch') === '1' || html.getAttribute('data-switch') === 'true';
  var scheme = pref;

  function resolve(value) {
    if (value === 'system') {
      try {
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
      } catch (e) {
        return 'dark';
      }
    }
    return value === 'dim' || value === 'light' ? value : 'dark';
  }

  if (allow) {
    try {
      var saved = window.localStorage.getItem(STORE);
      if (saved) scheme = saved;
    } catch (e) {}
  } else {
    try {
      window.localStorage.removeItem(STORE);
    } catch (e) {}
  }

  html.setAttribute('data-theme', resolve(scheme));
  html.setAttribute('data-preference', scheme);

  /* 开屏：仅首次访问模式下，本会话看过就直接不渲染 */
  if (html.getAttribute('data-splash') === 'session') {
    try {
      if (window.sessionStorage.getItem('x-splash-seen')) {
        html.className += ' x-splash-skip';
      } else {
        window.sessionStorage.setItem('x-splash-seen', '1');
      }
    } catch (e) {}
  }

  /* 跟随系统时，系统配色变化要实时同步 */
  try {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
      if (html.getAttribute('data-preference') === 'system') {
        html.setAttribute('data-theme', resolve('system'));
      }
    });
  } catch (e) {}
})();
