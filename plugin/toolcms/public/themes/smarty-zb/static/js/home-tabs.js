/* 首页最新板块选项卡切换（自 template/index.php 内联脚本抽取） */
(function () {
  var root = document.getElementById('latest-tabs');
  if (!root) return;
  var btns = root.querySelectorAll('.tab-btn');
  var panes = root.querySelectorAll('.tab-pane');
  function open(name) {
    for (var i = 0; i < btns.length; i++) {
      btns[i].className = btns[i].getAttribute('data-tab') === name ? 'tab-btn is-on' : 'tab-btn';
    }
    for (var j = 0; j < panes.length; j++) {
      panes[j].className = panes[j].getAttribute('data-pane') === name ? 'tab-pane is-on' : 'tab-pane';
    }
  }
  for (var n = 0; n < btns.length; n++) {
    btns[n].onclick = function () { open(this.getAttribute('data-tab')); };
  }
})();
